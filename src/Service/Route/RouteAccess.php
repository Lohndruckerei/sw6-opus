<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Process\RouteLevel;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationAccess;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.31 (README 0.31 §3): Was darf der Aufrufer am Produktionsweg eines Jobs? Die Stufe kommt aus den eigenen Stationen, an
 * denen der Job einen Schritt hat; ld_opus.route_all, ld_opus.planner und Administratoren dürfen alles.
 */
class RouteAccess
{
    public const ROUTE = 'ld_opus.route';
    public const ROUTE_ALL = 'ld_opus.route_all';
    private const FULL_PRIVILEGES = [self::ROUTE_ALL, 'ld_opus.planner'];

    public function __construct(
        private readonly Connection $connection,
        private readonly StationAccess $stationAccess,
    ) {
    }

    /**
     * @return array{level: string, stationName: ?string, reason: ?string} admin-route.schema.json#/$defs/access
     */
    public function access(OpusJobEntity $job, Context $context, bool $german): array
    {
        $view = static fn (string $de, string $en): array => ['level' => RouteLevel::VIEW, 'stationName' => null, 'reason' => $german ? $de : $en];
        if ($job->getStatus() === JobStatus::DONE) {
            return $view('Hier nur ansehen: Der Arbeitsauftrag ist fertig.', 'View only: the work order is finished.');
        }
        if ($job->getStatus() === JobStatus::CANCELLED) {
            return $view('Hier nur ansehen: Der Arbeitsauftrag ist abgebrochen.', 'View only: the work order is cancelled.');
        }
        if (self::everything($context)) {
            return ['level' => RouteLevel::FULL, 'stationName' => null, 'reason' => null];
        }
        $stations = $this->ownStations($context);
        if ($stations === null) {
            return $view('Hier nur ansehen: Für Änderungen fehlt das Recht „Produktionsweg anpassen“.', 'View only: the permission “Adjust production route” is missing.');
        }

        $best = null;
        foreach ($job->getSteps() ?? [] as $step) {
            $station = $stations[$step->getStationId() ?? ''] ?? null;
            if ($station !== null && $step->getStatus() !== StepStatus::SKIPPED
                && ($best === null || RouteLevel::rank($station['level']) > RouteLevel::rank($best['level']))) {
                $best = $station;
            }
        }
        if ($best === null) {
            return $view('Hier nur ansehen: Der Auftrag kommt an keiner deiner Stationen vorbei.', 'View only: the work order does not pass any of your stations.');
        }

        return match ($best['level']) {
            RouteLevel::FULL => ['level' => RouteLevel::FULL, 'stationName' => $best['name'], 'reason' => null],
            RouteLevel::OPEN_STEPS => ['level' => RouteLevel::OPEN_STEPS, 'stationName' => $best['name'], 'reason' => $german
                ? 'Schritte hinzufügen, weglassen oder umordnen geht hier nicht.' : 'Steps cannot be added, omitted or reordered here.'],
            default => $view(
                \sprintf('Hier nur ansehen: An „%s“ lässt sich der Weg nicht ändern.', $best['name']),
                \sprintf('View only: the route cannot be changed at “%s”.', $best['name']),
            ),
        };
    }

    /**
     * Arbeitsgänge einer Station verlegen (§7): eigene Station ab Stufe open_steps, sonst route_all, planner oder admin.
     */
    public function assertRelocate(string $stationId, string $stationName, Context $context, bool $german): void
    {
        $source = $context->getSource();
        if (self::everything($context) || ($source instanceof AdminApiSource && $source->isAllowed('ld_opus.admin'))) {
            return;
        }
        $own = ($this->ownStations($context) ?? [])[strtolower($stationId)] ?? null;
        if ($own === null || !RouteLevel::atLeast($own['level'], RouteLevel::OPEN_STEPS)) {
            throw OpusException::stationNotAssigned(strtolower($stationId), $stationName, $german);
        }
    }

    private static function everything(Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource) {
            return true; // Automatik und Befehle
        }
        if ($source->isAdmin()) {
            return true;
        }
        foreach (self::FULL_PRIVILEGES as $privilege) {
            if ($source->isAllowed($privilege)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stationen, an denen der Aufrufer arbeiten darf, mit ihrer Stufe; null = das Recht ld_opus.route fehlt.
     *
     * @return array<string, array{name: string, level: string}>|null
     */
    private function ownStations(Context $context): ?array
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || !$source->isAllowed(self::ROUTE)) {
            return null;
        }
        // nicht workStationIds(): dort heißt null „alle“ auch für reine Leserechte
        $ids = $source->getUserId() !== null ? $this->stationAccess->assignmentOf($source->getUserId())['edit'] : [];
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.id)) AS id, s.name, s.route_level, p.route_level AS process_level
             FROM ld_opus_station s LEFT JOIN ld_opus_process p ON p.id = s.process_id WHERE s.id IN (:ids) ORDER BY s.position, s.name',
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::BINARY],
        ) as $row) {
            $result[$row['id']] = ['name' => (string) $row['name'], 'level' => RouteLevel::effective($row['route_level'], $row['process_level'])];
        }

        return $result;
    }
}
