<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Process\RouteLevel;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Core\Content\Station\StatusMark;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stationen mit Zählern für den Arbeitsplatz (admin-station.schema.json). Zählt nur Jobs, die nicht abgebrochen sind.
 *
 * - waiting: wartend und dran (alle früheren Schritte erledigt oder übersprungen)
 * - upcoming: wartend, aber noch nicht dran
 * - inProgress, blocked: nach Status
 * - doneToday: heute fertig gemeldet (Zeitzone des Betriebs)
 * - overdue: wartend-und-dran oder in Arbeit mit überschrittenem Termin
 * - offRoute (0.8.1): wartend-und-dran, in Arbeit oder angehalten, Job umgeleitet
 */
class StationReader
{
    public const COLORS = ['c1', 'c2', 'c3', 'c4'];
    private const COLUMNS = 'LOWER(HEX(s.id)) AS id, s.name, s.short_name, s.code, s.position, s.color, s.icon, s.active, s.in_default_route, s.gangs, s.capacity, s.status_on_start, s.status_on_finish,
        LOWER(HEX(s.process_id)) AS process_id, s.capabilities, s.defaults, s.presets, s.route_level, p.route_level AS process_route_level, p.mode AS process_mode, LOWER(HEX(p.default_station_id)) AS process_default';
    private const FROM = ' FROM ld_opus_station s LEFT JOIN ld_opus_process p ON p.id = s.process_id';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationAccess $stationAccess,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * 0.5: nur die Stationen, die der Benutzer sieht (Zuordnung Mitarbeiter ↔ Station), dazu visibility.
     *
     * @return array{stations: list<array<string, mixed>>, visibility: array<string, mixed>}
     */
    public function withCounts(Context $context, bool $includeInactive = false, bool $all = false): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . self::FROM . ($includeInactive ? '' : ' WHERE s.active = 1') . ' ORDER BY s.position, s.name',
        );
        // $all: Einrichtung ansehen (ld_opus.setup_view) zeigt alle Maschinen, unabhängig von der Zuordnung
        $visible = $all ? null : $this->stationAccess->visibleStationIds($context);
        if ($visible !== null) {
            $rows = array_values(array_filter($rows, static fn (array $row) => \in_array($row['id'], $visible, true)));
        }
        $ids = array_column($rows, 'id');
        $counts = $this->counts($ids);
        $usage = $this->usageMany($ids);

        return [
            'stations' => array_map(fn (array $row) => $this->formatStation($row, $counts[$row['id']] ?? null, $usage[$row['id']]), $rows),
            'visibility' => $this->stationAccess->visibility($context, $this->actorResolver->resolve($context)->german),
        ];
    }

    /**
     * 0.8.1: Ziele für das Umleiten (GET stations/targets) – alle aktiven Stationen, unabhängig von der Zuordnung,
     * ohne Zähler; nach Prozess, dann Station sortiert.
     *
     * @return array{targets: list<array<string, mixed>>}
     */
    public function rerouteTargets(Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.id)) AS id, s.name, s.short_name, s.code, s.color, s.icon, LOWER(HEX(s.process_id)) AS process_id, p.name AS process_name, p.name_en AS process_name_en
             FROM ld_opus_station s LEFT JOIN ld_opus_process p ON p.id = s.process_id
             WHERE s.active = 1 ORDER BY p.position IS NULL, p.position, p.name, s.position, s.name',
        );

        return ['targets' => array_map(static fn (array $r) => [
            'id' => $r['id'],
            'name' => (string) $r['name'],
            'shortName' => (string) $r['short_name'],
            'color' => self::color($r['color']),
            'icon' => self::icon($r['icon']),
            'processId' => $r['process_id'] ?: null,
            'processLabel' => $r['process_name'] !== null ? (!$german && $r['process_name_en'] !== null && $r['process_name_en'] !== '' ? (string) $r['process_name_en'] : (string) $r['process_name']) : null,
            'active' => true,
            'dataCheck' => $r['code'] === StationCode::DATA_CHECK,
        ], $rows)];
    }

    /**
     * Wofür eine Station gebraucht wird (Löschen nur ohne Schritte und ohne Regel, Admin-API 0.2 Punkt 7).
     *
     * @return array{stepCount: int, rules: list<array{id: string, name: string}>}
     */
    public function usage(string $stationId): array
    {
        return $this->usageMany([strtolower($stationId)])[strtolower($stationId)];
    }

    /**
     * @param list<string> $stationIds
     *
     * @return array<string, array{stepCount: int, rules: list<array{id: string, name: string}>}>
     */
    private function usageMany(array $stationIds): array
    {
        $result = array_fill_keys($stationIds, ['stepCount' => 0, 'rules' => []]);
        if ($stationIds === []) {
            return $result;
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(station_id)) AS station_id, COUNT(*) AS n FROM ld_opus_job_step WHERE station_id IN (:ids) GROUP BY station_id',
            ['ids' => array_map(Uuid::fromHexToBytes(...), $stationIds)],
            ['ids' => ArrayParameterType::BINARY],
        ) as $row) {
            $result[$row['station_id']]['stepCount'] = (int) $row['n'];
        }
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, actions FROM ld_opus_routing_rule ORDER BY name') as $rule) {
            $actions = \is_string($rule['actions']) ? (json_decode($rule['actions'], true) ?: []) : [];
            $named = [];
            foreach ($actions as $action) {
                foreach (['stationId', 'withStationId'] as $key) {
                    if (\is_array($action) && \is_string($action[$key] ?? null)) {
                        $named[strtolower($action[$key])] = true;
                    }
                }
            }
            foreach (array_keys($named) as $stationId) {
                if (isset($result[$stationId])) {
                    $result[$stationId]['rules'][] = ['id' => $rule['id'], 'name' => (string) $rule['name']];
                }
            }
        }

        return $result;
    }

    /**
     * Eine Station mit Zählern; null, wenn es sie nicht gibt.
     *
     * @return array<string, mixed>|null
     */
    public function station(string $stationId, Context $context): ?array
    {
        if (!Uuid::isValid($stationId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . self::FROM . ' WHERE s.id = :id',
            ['id' => Uuid::fromHexToBytes($stationId)],
        );

        return $row === false ? null : $this->formatStation($row, $this->counts([$row['id']])[$row['id']] ?? null, $this->usage($row['id']));
    }

    /**
     * Farbe und Icon nur, wenn sie zum Admin-Design passen (Vertrag: c1–c4, Meteor-Icon regular-*).
     */
    public static function color(?string $color): ?string
    {
        return \in_array($color, self::COLORS, true) ? $color : null;
    }

    public static function icon(?string $icon): ?string
    {
        return \is_string($icon) && preg_match('/^regular-[a-z0-9-]+$/', $icon) ? $icon : null;
    }

    /**
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $counts
     *
     * @return array<string, mixed>
     */
    private function formatStation(array $row, ?array $counts, array $usage): array
    {
        $capacity = $row['capacity'] !== null ? (int) $row['capacity'] : null;

        return [
            'id' => $row['id'],
            'name' => (string) $row['name'],
            'shortName' => (string) $row['short_name'],
            'position' => max(0, (int) $row['position']),
            'color' => self::color($row['color']),
            'icon' => self::icon($row['icon']),
            'active' => (bool) $row['active'],
            'capacity' => $capacity !== null && $capacity >= 1 ? $capacity : null,
            // 0.7: abgeleitet = Prozess Pflicht und die Station seine Standardstation (ohne Prozess wie vor 0.7)
            'inDefaultRoute' => $row['process_id'] ? ($row['process_mode'] === 'required' && $row['process_default'] === $row['id']) : (bool) $row['in_default_route'],
            'inUse' => $usage['stepCount'] > 0 || $usage['rules'] !== [],
            'dataCheck' => $row['code'] === StationCode::DATA_CHECK,
            'shipping' => $row['code'] === StationCode::SHIPPING, // 0.12
            'gangs' => (bool) ($row['gangs'] ?? false), // 0.26
            // 0.31: eigene Stufe (null = wie der Prozess) und geltende
            'routeLevel' => \in_array($row['route_level'] ?? null, RouteLevel::ALL, true) ? $row['route_level'] : null,
            'effectiveRouteLevel' => RouteLevel::effective($row['route_level'] ?? null, $row['process_route_level'] ?? null),
            'statusOnStart' => StatusMark::normalize($row['status_on_start'] ?? null),
            'statusOnFinish' => StatusMark::normalize($row['status_on_finish'] ?? null),
            'processId' => $row['process_id'] ?: null,
            'capabilities' => (object) self::jsonMap($row['capabilities'] ?? null),
            'defaults' => (object) self::jsonMap($row['defaults'] ?? null),
            'presets' => array_map(static fn (array $p) => ['id' => (string) $p['id'], 'name' => (string) $p['name'], 'settings' => (object) (\is_array($p['settings'] ?? null) ? $p['settings'] : [])],
                array_values(array_filter(self::jsonList($row['presets'] ?? null), static fn ($p) => \is_array($p) && isset($p['id'], $p['name'])))),
            'counts' => [
                'waiting' => (int) ($counts['waiting'] ?? 0),
                'inProgress' => (int) ($counts['in_progress'] ?? 0),
                'blocked' => (int) ($counts['blocked'] ?? 0),
                'doneToday' => (int) ($counts['done_today'] ?? 0),
                'upcoming' => (int) ($counts['upcoming'] ?? 0),
                'overdue' => (int) ($counts['overdue'] ?? 0),
                // 0.8.1: davon mit Job offRoute (Kachel „x umgeleitet“)
                'offRoute' => (int) ($counts['off_route'] ?? 0),
            ],
        ];
    }

    /**
     * Zähler der aktiven unter diesen Maschinen (Zählvertrag Ordo 5.27, StationCountSubscriber); dieselbe Abfrage wie die Liste.
     *
     * @param list<string> $stationIds
     *
     * @return array<string, array<string, mixed>> Station-ID → Zähler
     */
    public function activeCounts(array $stationIds): array
    {
        if ($stationIds === []) {
            return [];
        }

        return $this->counts($this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE active = 1 AND id IN (:ids)',
            ['ids' => array_map(Uuid::fromHexToBytes(...), $stationIds)],
            ['ids' => ArrayParameterType::BINARY],
        ));
    }

    /**
     * 0.31: offene Schritte an einer Station (admin-route.schema.json#/$defs/openWork), auch an einer inaktiven.
     *
     * @return array{waiting: int, upcoming: int, inProgress: int, blocked: int}
     */
    public function openWork(string $stationId): array
    {
        $row = $this->counts([strtolower($stationId)])[strtolower($stationId)] ?? [];

        return [
            'waiting' => (int) ($row['waiting'] ?? 0),
            'upcoming' => (int) ($row['upcoming'] ?? 0),
            'inProgress' => (int) ($row['in_progress'] ?? 0),
            'blocked' => (int) ($row['blocked'] ?? 0),
        ];
    }

    /**
     * @param list<string> $stationIds
     *
     * @return array<string, array<string, mixed>> Station-ID → Zähler
     */
    public function counts(array $stationIds): array
    {
        if ($stationIds === []) {
            return [];
        }
        $todayStart = (new \DateTimeImmutable('today', OpusTime::zone()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        // dran = kein früherer Schritt desselben Jobs, der noch offen ist
        $ready = 'NOT EXISTS (SELECT 1 FROM ld_opus_job_step p WHERE p.job_id = s.job_id AND p.position < s.position AND p.status NOT IN (:completed))';

        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(s.station_id)) AS station_id,
                    SUM(s.status = :waiting AND $ready) AS waiting,
                    SUM(s.status = :waiting AND NOT $ready) AS upcoming,
                    SUM(s.status = :inProgress) AS in_progress,
                    SUM(s.status = :blocked) AS blocked,
                    SUM(s.status = :done AND s.finished_at >= :todayStart) AS done_today,
                    SUM(j.due_at IS NOT NULL AND j.due_at < :todayStart AND (s.status = :inProgress OR (s.status = :waiting AND $ready))) AS overdue,
                    SUM(j.off_route IS NOT NULL AND (s.status IN (:inProgress, :blocked) OR (s.status = :waiting AND $ready))) AS off_route
             FROM ld_opus_job_step s
             JOIN ld_opus_job j ON j.id = s.job_id
             WHERE s.station_id IN (:stations) AND j.status <> :cancelled
             GROUP BY s.station_id",
            [
                'stations' => array_map(Uuid::fromHexToBytes(...), $stationIds),
                'completed' => StepStatus::COMPLETED,
                'waiting' => StepStatus::WAITING,
                'inProgress' => StepStatus::IN_PROGRESS,
                'blocked' => StepStatus::BLOCKED,
                'done' => StepStatus::DONE,
                'cancelled' => JobStatus::CANCELLED,
                'todayStart' => $todayStart,
            ],
            ['stations' => ArrayParameterType::BINARY, 'completed' => ArrayParameterType::STRING],
        );

        $result = [];
        foreach ($rows as $row) {
            $result[$row['station_id']] = $row;
        }

        return $result;
    }

    /**
     * JSON-Objekt (Schlüssel → Wert) aus der Datenbank; leer bzw. ungültig → [].
     *
     * @return array<string, mixed>
     */
    public static function jsonMap(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : $json;

        return \is_array($value) && !array_is_list($value) ? $value : [];
    }

    /**
     * @return list<mixed>
     */
    public static function jsonList(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : $json;

        return \is_array($value) && array_is_list($value) ? $value : [];
    }
}
