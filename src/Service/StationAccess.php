<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Service\Home\HomeTileRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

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
 * 0.23 (S-OP-2 a, Ordo-Vertrag 1.35): Die Zuordnung kommt aus Ordos Lesedienst `ordo.station_access` (Ordo-Arbeitsplätze,
 * Maschinen = `config.opusStationIds` der Stationen `opus.station`); sehen = alle gelieferten Stationen, arbeiten = nur die mit
 * `edit`. 0.30: einzige Quelle. Fehlt der Dienst, ist er nicht eingerichtet oder wirft er, ist die Zuordnung leer (nie „alle“).
 */
class StationAccess implements ResetInterface
{
    public const SEES_ALL_PRIVILEGES = ['ld_opus.planner', 'ld_opus.admin'];
    public const VIEWER_PRIVILEGE = 'ld_opus.viewer';
    public const WORKER_PRIVILEGE = 'ld_opus.worker';

    /** @var array<string, array{all: list<string>, edit: list<string>}> je Benutzer, für die Dauer der Anfrage */
    private array $cache = [];

    private ?bool $ordoConfigured = null;

    /**
     * @param object|null $ordoStationAccess Ordos Dienst `ordo.station_access` (on-invalid null), nur über seine Methoden genutzt
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?object $ordoStationAccess = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function reset(): void
    {
        $this->cache = [];
        $this->ordoConfigured = null;
    }

    /** 0.23: Ist Ordos Dienst da und eingerichtet? Sonst ist jede Zuordnung leer. */
    public function usesOrdo(): bool
    {
        if ($this->ordoConfigured === null) {
            $this->ordoConfigured = false;
            if ($this->ordoStationAccess !== null && method_exists($this->ordoStationAccess, 'isConfigured') && method_exists($this->ordoStationAccess, 'stationsOfUser')) {
                try {
                    $this->ordoConfigured = (bool) $this->ordoStationAccess->isConfigured();
                } catch (\Throwable $e) {
                    $this->logger?->error('Opus: ordo.station_access nicht lesbar, keine Maschine zugeordnet', ['exception' => $e->getMessage()]);
                }
            }
        }

        return $this->ordoConfigured;
    }

    /**
     * 0.23: Zuordnung eines Benutzers: `all` = sehen, `edit` = arbeiten (je nach Position der Station sortiert).
     *
     * @return array{all: list<string>, edit: list<string>}
     */
    public function assignmentOf(string $userId): array
    {
        $userId = strtolower($userId);
        if (isset($this->cache[$userId])) {
            return $this->cache[$userId];
        }
        if ($this->usesOrdo()) {
            try {
                $all = [];
                $edit = [];
                foreach ((array) $this->ordoStationAccess->stationsOfUser($userId) as $station) {
                    if (!\is_array($station) || ($station['typeKey'] ?? null) !== HomeTileRules::STATION_TYPE) {
                        continue;
                    }
                    foreach (HomeTileRules::machineIds($station) as $id) {
                        $all[$id] = true;
                        if (($station['edit'] ?? false) === true) {
                            $edit[$id] = true;
                        }
                    }
                }
                $sorted = $this->activeSorted(array_keys($all));

                return $this->cache[$userId] = [
                    'all' => $sorted,
                    'edit' => array_values(array_filter($sorted, static fn (string $id): bool => isset($edit[$id]))),
                ];
            } catch (\Throwable $e) {
                $this->logger?->error('Opus: Stationen aus Ordo nicht lesbar, keine Maschine zugeordnet', ['exception' => $e->getMessage()]);
            }
        }

        return $this->cache[$userId] = ['all' => [], 'edit' => []];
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
     * 0.23: Maschinen, an denen der Aufrufer arbeiten darf (mit Ordo nur Stationen mit `edit`); null = alle.
     *
     * @return list<string>|null
     */
    public function workStationIds(Context $context): ?array
    {
        if (self::seesAll($context)) {
            return null;
        }
        $userId = self::userIdOf($context);

        return $userId === null ? [] : $this->assignmentOf($userId)['edit'];
    }

    /**
     * 0.31: Maschinen, die in mindestens einem aktiven Ordo-Arbeitsplatz liegen (Ordo-Vertrag 1.52,
     * `stationsWithWorkspace`); null = Ordo kann es nicht sagen, dann entfällt die Warnung.
     *
     * @return array<string, true>|null
     */
    public function stationsWithWorkspace(): ?array
    {
        if ($this->ordoStationAccess === null || !method_exists($this->ordoStationAccess, 'stationsWithWorkspace') || !$this->usesOrdo()) {
            return null;
        }
        try {
            $ids = [];
            foreach ((array) $this->ordoStationAccess->stationsWithWorkspace('opus') as $station) {
                if (\is_array($station) && ($station['typeKey'] ?? null) === HomeTileRules::STATION_TYPE) {
                    foreach (HomeTileRules::machineIds($station) as $id) {
                        $ids[$id] = true;
                    }
                }
            }

            return $ids;
        } catch (\Throwable $e) {
            $this->logger?->error('Opus: Arbeitsplätze zu Maschinen nicht aus Ordo lesbar', ['exception' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{mode: string, assignedStationIds: list<string>, hint: ?string} admin-station.schema.json#/$defs/visibility
     */
    public function visibility(Context $context, bool $german): array
    {
        $assigned = $this->assignedStationIds($context);
        $all = self::seesAll($context);

        return [
            'mode' => $all ? 'all' : 'assigned',
            'assignedStationIds' => $assigned,
            'hint' => !$all && $assigned === []
                ? ($german
                    ? 'Noch keine Maschine zugeordnet. Die Zuordnung kommt aus den Arbeitsplätzen in Ordo – bitte an die Einrichtung wenden.'
                    : 'No machine assigned yet. The assignment comes from the workspaces in Ordo – please contact the setup team.')
                : null,
        ];
    }

    /**
     * 403 OPUS__STATION_NOT_ASSIGNED, wenn der Aufrufer an dieser Station nicht arbeiten darf.
     */
    public function assertStation(string $stationId, Context $context, bool $german, bool $work = false): void
    {
        // 0.23: arbeiten (start/finish/…, Sammelform bilden) nur an Maschinen aus Stationen mit `edit`
        $visible = $work ? $this->workStationIds($context) : $this->visibleStationIds($context);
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
            $this->assertStation($stationId, $context, $german, true);
        }
    }

    /**
     * @return list<string> eigene Zuordnung nach position der Station
     */
    public function assignedStationIds(Context $context): array
    {
        $userId = self::userIdOf($context);

        return $userId === null ? [] : $this->assignmentOf($userId)['all'];
    }

    private static function userIdOf(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && $source->getUserId() !== null ? strtolower($source->getUserId()) : null;
    }

    /**
     * Nur aktive Opus-Stationen, nach Position und Name.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function activeSorted(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values(array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE id IN (:ids) AND active = 1 ORDER BY position, name',
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        )));
    }
}
