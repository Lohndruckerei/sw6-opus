<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Welche Stationen ein Benutzer sieht und wo er Schritte bearbeiten darf (Vertrag 0.5, Zuordnung Mitarbeiter ↔ Station).
 *
 * Vom Benutzer am 03.12.2026 bestätigt (Fragenkatalog Opus-Entwicklung Nr. 3, Option c):
 * - Planer (ld_opus.planner), Admins (ld_opus.admin), Shopware-Administratoren und Aufrufe ohne Admin-Benutzer
 *   (Integration, Automatik) sehen alle Stationen.
 * - Alle anderen sehen nur ihre zugeordneten Stationen; ohne Zuordnung keine, dafür ein Hinweis.
 * 0.22 (U1, Korrekturen vor Neuaufbau 15.12.2026): Wer Opus nur ansehen darf (ld_opus.viewer ohne ld_opus.worker, z. B. Chefin,
 * Kundenservice), sieht ebenfalls alle Stationen, nur lesend. Die Zuordnung regelt, wo jemand arbeitet; ohne Arbeitsrecht lief der
 * Hinweis „Noch keiner Station zugeordnet“ in eine Sackgasse. Schreiben bleibt am Recht ld_opus.worker.
 */
class StationAccess
{
    public const SEES_ALL_PRIVILEGES = ['ld_opus.planner', 'ld_opus.admin'];
    public const VIEWER_PRIVILEGE = 'ld_opus.viewer';
    public const WORKER_PRIVILEGE = 'ld_opus.worker';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Sieht der Aufrufer alle Stationen?
     */
    public static function seesAll(Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->getUserId() === null) {
            return true;
        }
        if ($source->isAdmin()) {
            return true;
        }
        foreach (self::SEES_ALL_PRIVILEGES as $privilege) {
            if ($source->isAllowed($privilege)) {
                return true;
            }
        }

        // 0.22: nur ansehen → alle Stationen lesend
        return $source->isAllowed(self::VIEWER_PRIVILEGE) && !$source->isAllowed(self::WORKER_PRIVILEGE);
    }

    /**
     * @return list<string>|null null = alle Stationen, sonst die zugeordneten IDs
     */
    public function visibleStationIds(Context $context): ?array
    {
        return self::seesAll($context) ? null : $this->assignedStationIds($context);
    }

    /**
     * @return array{mode: string, assignedStationIds: list<string>, hint: ?string} admin-assignment.schema.json#/$defs/visibility
     */
    public function visibility(Context $context, bool $german): array
    {
        $assigned = $this->assignedStationIds($context);
        $all = self::seesAll($context);

        return [
            'mode' => $all ? 'all' : 'assigned',
            'assignedStationIds' => $assigned,
            'hint' => !$all && $assigned === []
                ? ($german ? 'Noch keiner Station zugeordnet – bitte an den Planer wenden.' : 'Not assigned to any station yet – please contact the planner.')
                : null,
        ];
    }

    /**
     * 403 OPUS__STATION_NOT_ASSIGNED, wenn der Aufrufer an dieser Station nicht arbeiten darf.
     */
    public function assertStation(string $stationId, Context $context, bool $german): void
    {
        $visible = $this->visibleStationIds($context);
        if ($visible === null || \in_array(strtolower($stationId), $visible, true)) {
            return;
        }
        $name = $this->connection->fetchOne('SELECT name FROM ld_opus_station WHERE id = :id', ['id' => Uuid::fromHexToBytes($stationId)]);

        throw OpusException::stationNotAssigned(strtolower($stationId), \is_string($name) ? $name : '', $german);
    }

    /**
     * Wie assertStation, aber über den Schritt; unbekannter Schritt → nichts (den 404 meldet der Dienst selbst).
     */
    public function assertStep(string $stepId, Context $context, bool $german): void
    {
        if (!Uuid::isValid($stepId) || self::seesAll($context)) {
            return;
        }
        $stationId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(station_id)) FROM ld_opus_job_step WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($stepId)],
        );
        if (\is_string($stationId)) {
            $this->assertStation($stationId, $context, $german);
        }
    }

    /**
     * @return list<string> eigene Zuordnung nach position der Station
     */
    public function assignedStationIds(Context $context): array
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->getUserId() === null) {
            return [];
        }

        return self::stationIdsOf($this->connection, $source->getUserId());
    }

    /**
     * @return list<string>
     */
    public static function stationIdsOf(Connection $connection, string $userId): array
    {
        return array_values(array_map('strval', $connection->fetchFirstColumn(
            'SELECT LOWER(HEX(a.station_id)) FROM ld_opus_station_user a JOIN ld_opus_station s ON s.id = a.station_id
             WHERE a.user_id = :user ORDER BY s.position, s.name',
            ['user' => Uuid::fromHexToBytes($userId)],
        )));
    }
}
