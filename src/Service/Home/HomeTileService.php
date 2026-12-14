<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Home;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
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
    ) {
    }

    public function collect(object $event): void
    {
        if (!method_exists($event, 'getStations') || !method_exists($event, 'addTile') || !method_exists($event, 'getContext')) {
            return;
        }
        $own = HomeTileRules::ownStations((array) $event->getStations());
        if ($own === []) {
            return;
        }
        $context = $event->getContext();
        if (!$context instanceof Context || !$context->isAllowed(HomeTileRules::PRIVILEGE)) {
            return;
        }
        $ids = HomeTileRules::machinesOf($own, $this->stationAccess->visibleStationIds($context));
        if ($ids === []) {
            return;
        }
        $zone = method_exists($event, 'getTimeZone') && $event->getTimeZone() instanceof \DateTimeZone
            ? $event->getTimeZone() : new \DateTimeZone('Europe/Berlin');

        $machines = HomeTileRules::machines($this->rows($ids, $zone));
        foreach (HomeTileRules::tiles($machines) as ['tile' => $tile, 'section' => $section]) {
            $event->addTile($tile, null, $section);
        }
        foreach (HomeTileRules::stationTiles($own, $machines) as ['stationId' => $stationId, 'tile' => $tile]) {
            $event->addTile($tile, $stationId);
        }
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
        // dran = kein früherer Schritt desselben Jobs, der noch offen ist
        $ready = 'NOT EXISTS (SELECT 1 FROM ld_opus_job_step p WHERE p.job_id = s.job_id AND p.position < s.position AND p.status NOT IN (:completed))';

        return $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(st.id)) AS id, st.name, st.short_name AS shortName, st.capacity,
                    COALESCE(SUM(s.status = :waiting AND $ready), 0) AS waiting,
                    COALESCE(SUM(s.status = :inProgress), 0) AS inProgress,
                    COALESCE(SUM(s.status = :blocked), 0) AS blocked,
                    COALESCE(SUM(s.status = :done AND s.finished_at >= :todayStart), 0) AS doneToday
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
            ],
            ['ids' => ArrayParameterType::BINARY, 'completed' => ArrayParameterType::STRING, 'open' => ArrayParameterType::STRING],
        );
    }
}
