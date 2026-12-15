<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Home;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\StationAccess;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, 5.16.4): Opus-Kacheln für `ordo.home_tiles.collect`. Regeln in HomeTileRules.
 * Opus hört nur auf den Namen (Typ-Hinweis `object`, keine Ordo-Klasse) und liefert nur Kacheln, wenn die Startseite eigene Stationen
 * (`opus.station`) hat und der Benutzer `ld_opus.viewer` hat. Maschinen nur, soweit der Benutzer sie in Opus sieht (Zuordnung
 * Mitarbeiter ↔ Station, wie die Leiste). **Eine** Abfrage für alle Kacheln und Stationen.
 */
class HomeTileService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly StationAccess $stationAccess,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    public function collect(object $event): void
    {
        if (!method_exists($event, 'getStations') || !method_exists($event, 'addTile') || !method_exists($event, 'getContext')) {
            return;
        }
        $context = $event->getContext();
        if (!$context instanceof Context) {
            return;
        }
        // Ordo 1.32 (5.20.6): Widgets in jedem Modus melden; in der Bibliothek keine Zahlen
        $widgets = method_exists($event, 'addWidget') && method_exists($event, 'getMode');
        $german = true;
        if ($widgets) {
            $german = $this->actorResolver->resolve($context)->german;
            foreach (HomeTileRules::widgetDefinitions($german) as $definition) {
                $event->addWidget($definition);
            }
            if ($event->getMode() === 'catalog') {
                return;
            }
        }
        $own = HomeTileRules::ownStations((array) $event->getStations());
        if ($own === [] || !$context->isAllowed(HomeTileRules::PRIVILEGE)) {
            return;
        }
        $ids = HomeTileRules::machinesOf($own, $this->stationAccess->visibleStationIds($context));
        if ($ids === []) {
            return;
        }
        // Die neuen Widgets nur im Modus `widgets` (GET /home bleibt wie in 1.25); `wants` spart Abfragen für nicht gezeigte Widgets
        $newWidgets = $widgets && $event->getMode() === 'widgets';
        $wants = fn (string $key): bool => !method_exists($event, 'wants') || $event->wants(HomeTileRules::PLUGIN, $key);
        $wantDue = $newWidgets && $wants(HomeTileRules::WIDGET_DUE);
        $wantGangs = $newWidgets && $wants(HomeTileRules::WIDGET_GANGS);
        $wantTiles = !$newWidgets || $wants(HomeTileRules::TILE_LOAD) || $wants(HomeTileRules::TILE_DONE) || $wants(HomeTileRules::TILE_OVER);
        if (!$wantDue && !$wantGangs && !$wantTiles) {
            return;
        }
        $zone = method_exists($event, 'getTimeZone') && $event->getTimeZone() instanceof \DateTimeZone
            ? $event->getTimeZone() : new \DateTimeZone('Europe/Berlin');

        $machines = HomeTileRules::machines($this->rows($ids, $zone));
        if ($wantTiles) {
            foreach (HomeTileRules::tiles($machines) as ['tile' => $tile, 'section' => $section]) {
                $event->addTile($tile, null, $section);
            }
        }
        if ($wantDue) {
            // Einstellung „Station“: nur die Maschinen dieser Ordo-Station (ist es keine Opus-Station, alle)
            $settings = method_exists($event, 'getWidgetSettings') ? (array) $event->getWidgetSettings(HomeTileRules::PLUGIN, HomeTileRules::WIDGET_DUE) : [];
            $chosen = \is_string($settings['stationId'] ?? null) ? strtolower($settings['stationId']) : null;
            $scoped = $machines;
            foreach ($own as $station) {
                if ($chosen !== null && strtolower((string) $station['id']) === $chosen) {
                    $scoped = array_intersect_key($machines, array_flip($station['machines']));
                }
            }
            $event->addTile(HomeTileRules::dueTile($scoped, $german), null, 'metrics');
        }
        if ($wantGangs) {
            $event->addTile(HomeTileRules::gangTile($this->gangs(), $machines, $german), null, 'metrics');
        }
    }

    /**
     * Offene Sammelformen (0.21) mit der Maschine, an der sie gerade stehen: erster offener Schritt eines verbliebenen Mitglieds,
     * sonst die Maschine, an der sie gebildet wurde (eine Abfrage).
     *
     * @return list<array<string, mixed>>
     */
    private function gangs(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(g.id)) AS id, g.number, g.material_label AS material,
                    LOWER(HEX(COALESCE((SELECT s.station_id FROM ld_opus_gang_job m INNER JOIN ld_opus_job_step s ON s.job_id = m.job_id
                                         WHERE m.gang_id = g.id AND m.left_at IS NULL AND s.status IN (:active) ORDER BY s.position LIMIT 1), g.station_id))) AS stationId,
                    (SELECT COUNT(*) FROM ld_opus_gang_job m WHERE m.gang_id = g.id AND m.left_at IS NULL) AS members
               FROM ld_opus_gang g
              WHERE g.status = :open
              ORDER BY g.created_at, g.number',
            ['open' => GangReader::OPEN, 'active' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED]],
            ['active' => ArrayParameterType::STRING],
        );
    }

    /**
     * Zähler je aktiver Maschine wie StationReader::counts (eine Abfrage).
     *
     * @param list<string> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function rows(array $ids, \DateTimeZone $zone): array
    {
        $todayStart = (new \DateTimeImmutable('today', $zone))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        $tomorrowStart = (new \DateTimeImmutable('tomorrow', $zone))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        // fällig = Termin heute oder früher, oder kein Termin (wie OpusTime::urgency none|today|overdue)
        $due = 'EXISTS (SELECT 1 FROM ld_opus_job d WHERE d.id = s.job_id AND (d.due_at IS NULL OR d.due_at < :tomorrowStart))';
        $overdue = 'EXISTS (SELECT 1 FROM ld_opus_job d WHERE d.id = s.job_id AND d.due_at < :todayStart)';
        // dran = kein früherer Schritt desselben Jobs, der noch offen ist
        $ready = 'NOT EXISTS (SELECT 1 FROM ld_opus_job_step p WHERE p.job_id = s.job_id AND p.position < s.position AND p.status NOT IN (:completed))';

        return $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(st.id)) AS id, st.name, st.short_name AS shortName, st.capacity,
                    COALESCE(SUM(s.status = :waiting AND $ready), 0) AS waiting,
                    COALESCE(SUM(s.status = :inProgress), 0) AS inProgress,
                    COALESCE(SUM(s.status = :blocked), 0) AS blocked,
                    COALESCE(SUM(s.status = :done AND s.finished_at >= :todayStart), 0) AS doneToday,
                    COALESCE(SUM(s.status = :waiting AND $ready AND $due), 0) AS dueToday,
                    COALESCE(SUM(s.status = :waiting AND $ready AND $overdue), 0) AS overdue
               FROM ld_opus_station st
               LEFT JOIN ld_opus_job_step s ON s.station_id = st.id
                    AND (s.status IN (:open) OR (s.status = :done AND s.finished_at >= :todayStart))
                    AND EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.id = s.job_id AND j.status <> :cancelled)
              WHERE st.id IN (:ids) AND st.active = 1
              GROUP BY st.id, st.name, st.short_name, st.capacity, st.position
              ORDER BY st.position, st.name",
            [
                'ids' => Uuid::fromHexToBytesList($ids),
                'completed' => StepStatus::COMPLETED,
                'open' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED],
                'waiting' => StepStatus::WAITING,
                'inProgress' => StepStatus::IN_PROGRESS,
                'blocked' => StepStatus::BLOCKED,
                'done' => StepStatus::DONE,
                'cancelled' => JobStatus::CANCELLED,
                'todayStart' => $todayStart,
                'tomorrowStart' => $tomorrowStart,
            ],
            ['ids' => ArrayParameterType::BINARY, 'completed' => ArrayParameterType::STRING, 'open' => ArrayParameterType::STRING],
        );
    }
}
