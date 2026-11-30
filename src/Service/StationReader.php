<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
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
 */
class StationReader
{
    private const COLORS = ['c1', 'c2', 'c3', 'c4'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{stations: list<array<string, mixed>>}
     */
    public function withCounts(Context $context, bool $includeInactive = false): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, position, color, icon, active, capacity
             FROM ld_opus_station' . ($includeInactive ? '' : ' WHERE active = 1') . '
             ORDER BY position, name',
        );
        $counts = $this->counts(array_column($rows, 'id'));

        return ['stations' => array_map(fn (array $row) => $this->formatStation($row, $counts[$row['id']] ?? null), $rows)];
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
            'SELECT LOWER(HEX(id)) AS id, name, short_name, position, color, icon, active, capacity FROM ld_opus_station WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($stationId)],
        );

        return $row === false ? null : $this->formatStation($row, $this->counts([$row['id']])[$row['id']] ?? null);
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
    private function formatStation(array $row, ?array $counts): array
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
            'counts' => [
                'waiting' => (int) ($counts['waiting'] ?? 0),
                'inProgress' => (int) ($counts['in_progress'] ?? 0),
                'blocked' => (int) ($counts['blocked'] ?? 0),
                'doneToday' => (int) ($counts['done_today'] ?? 0),
                'upcoming' => (int) ($counts['upcoming'] ?? 0),
                'overdue' => (int) ($counts['overdue'] ?? 0),
            ],
        ];
    }

    /**
     * @param list<string> $stationIds
     *
     * @return array<string, array<string, mixed>> Station-ID → Zähler
     */
    private function counts(array $stationIds): array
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
                    SUM(j.due_at IS NOT NULL AND j.due_at < :todayStart AND (s.status = :inProgress OR (s.status = :waiting AND $ready))) AS overdue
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
}
