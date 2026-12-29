<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\RerouteReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepFlow;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.31 (README 0.31 §11, Ordo-Vertrag 1.52, 5.34): was Opus zu Ordos „Verschieben“ beiträgt.
 *
 * - describe(): gleiche Arbeit (`alternatives`), Warnungen (`warnTarget`) und Abschnitt je Station (`setStationSection`)
 * - move(): den Job an eine Ordo-Station legen (gleiche Arbeit: derselbe Schritt, sonst umleiten)
 * - remember()/undo(): je Job der Weg vor der letzten Verschiebung, damit „Rückgängig“ ihn genau wiederherstellt
 *
 * Ordo-Stationen kommen als Arrays (`id`, `config.opusStationIds`); eine Ordo-Station kann mehrere Opus-Maschinen haben.
 */
class OrdoMoveService
{
    /** Spalten, die beim Rückgängig nicht zählen bzw. nicht zurückgesetzt werden */
    private const KEEP = ['id', 'job_id', 'created_at', 'updated_at'];
    /** Daran erkennt Opus, ob seit der Verschiebung etwas geändert wurde */
    private const COMPARE = ['id', 'status', 'station_id', 'process_id', 'position', 'settings', 'instruction', 'manual', 'machine'];

    public function __construct(
        private readonly Connection $connection,
        private readonly RoutePlanner $planner,
        private readonly RouteService $routeService,
        private readonly StepService $stepService,
        private readonly StepEventBuilder $eventBuilder,
        private readonly JobReader $jobReader,
        private readonly GangReader $gangReader,
        private readonly GangService $gangService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * Ordo-Stationen einordnen und Ziele bewerten.
     *
     * @param array<string, OpusJobEntity>  $jobs     Ordo-Position → Job
     * @param list<array<string, mixed>>    $stations Ordo-Stationen vom Typ opus.station
     *
     * @return array{sections: array<string, string>, alternatives: array<string, list<string>>, warnings: list<array{0: string, 1: string, 2: string, 3: string}>}
     *                                      alternatives: Schritt → Ordo-Stationen; warnings: Position, Ordo-Station, Code, Text
     */
    public function describe(array $jobs, array $stations, bool $german): array
    {
        $result = ['sections' => [], 'alternatives' => [], 'warnings' => []];
        if ($stations === []) {
            return $result;
        }
        $data = $this->planner->load();
        $machines = [];
        foreach ($stations as $station) {
            $id = strtolower((string) ($station['id'] ?? ''));
            $machines[$id] = self::active($station, $data);
            $sections = array_unique(array_map(static fn (string $sid) => OrdoPathService::section($data['stations'][$sid]['code'] ?? null), $machines[$id]));
            $result['sections'][$id] = $sections === ['shipping'] ? 'shipping' : 'production';
        }
        $machines = array_filter($machines);
        foreach ($jobs as $positionId => $job) {
            $items = array_column($this->planner->items($job, $data), null, 'id');
            foreach ($items as $stepId => $item) {
                foreach ($machines as $ordoId => $ids) {
                    if ($item['processId'] !== null && !\in_array($item['stationId'], $ids, true)
                        && array_filter($ids, static fn (string $sid) => $data['stations'][$sid]['process_id'] === $item['processId']) !== []) {
                        $result['alternatives'][$stepId][] = $ordoId;
                    }
                }
            }
            $sorted = StepFlow::sorted($job->getSteps() ?? []);
            $current = $job->getStatus() === JobStatus::DONE ? null : StepFlow::current($sorted);
            if ($current === null) {
                continue;
            }
            foreach ($machines as $ordoId => $ids) {
                if (\in_array($current->getStationId(), $ids, true)) {
                    continue;
                }
                $target = $this->pick($ids, $current, $sorted, $items, $data, $german);
                $step = $target['step'] ?? null;
                if ($step !== null) {
                    $issues = $this->unsuitable($items[$step->getId()], $target['stationId'], $data, $german);
                    if ($issues !== []) {
                        $result['warnings'][] = [(string) $positionId, (string) $ordoId, 'unsuitable', implode(' ', $issues)];
                    }
                }
                if ($target['forward']) {
                    $names = array_map(static fn (OpusJobStepEntity $s) => $s->getProcess()?->label($german) ?? $s->getStation()?->getName() ?? '', self::between($sorted, $current, $step));
                    $result['warnings'][] = [(string) $positionId, (string) $ordoId, 'skips', ($german ? 'Wird übersprungen: ' : 'Will be skipped: ') . implode(', ', $names)];
                }
            }
        }

        return $result;
    }

    /**
     * Den Job an eine der Maschinen einer Ordo-Station legen.
     *
     * @param list<string> $stationIds Opus-Stationen der Ordo-Station
     *
     * @throws \DomainException mit Satz für Ordos fail()
     */
    public function move(OpusJobEntity $job, array $stationIds, string $reason, ?string $eventId, bool $german, Context $context): void
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $current = StepFlow::current($sorted);
        if ($job->getStatus() === JobStatus::DONE || $current === null) {
            throw new \DomainException($german ? 'Die Produktion ist abgeschlossen. Bitte „Ersatz produzieren“ nutzen.' : 'Production is completed. Please use “Produce replacement”.');
        }
        $data = $this->planner->load();
        $ids = self::active(['config' => ['opusStationIds' => $stationIds]], $data);
        if ($ids === []) {
            throw new \DomainException($german ? 'Zu dieser Station gibt es in Opus keine aktive Maschine.' : 'There is no active Opus machine for this station.');
        }
        if (\in_array($current->getStationId(), $ids, true)) {
            return; // liegt schon dort, z. B. zurück aus der Datenprüfung
        }
        $target = $this->pick($ids, $current, $sorted, array_column($this->planner->items($job, $data), null, 'id'), $data, $german);
        if ($target['forward']) {
            foreach (self::between($sorted, $current, $target['step']) as $step) {
                if ($step->getStation()?->getCode() === StationCode::SHIPPING) {
                    throw new \DomainException($german ? 'Die Verpackung lässt sich nicht überspringen.' : 'Packing cannot be skipped.');
                }
            }
        }
        if ($target['same'] && $current->getStatus() === StepStatus::WAITING) {
            $this->assign($job, $current, $target['stationId'], $data, $reason, $eventId, $context);

            return;
        }
        $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::STEP_REROUTED]);
        $this->stepService->reroute($current->getId(), $current->getStatus(), $job->getRevision(), $target['stationId'], RerouteReason::OTHER, $reason,
            $target['forward'] ? 'none' : 'recommended', $context);
    }

    /**
     * Gleiche Arbeit, wartet noch: derselbe Schritt bekommt die andere Maschine, kein „Weg verlassen“. Eine Sammelform
     * verlässt der Job wie beim Umleiten (0.21 §5).
     *
     * @param array<string, mixed> $data
     */
    private function assign(OpusJobEntity $job, OpusJobStepEntity $step, string $stationId, array $data, string $reason, ?string $eventId, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $this->gangService->leaveAutomatically($job->getId(), RerouteReason::append($actor->german ? 'Verschoben' : 'Moved', $reason), $actor, $context);
        $events = $this->connection->transactional(function () use ($job, $step, $stationId, $data, $reason, $eventId, $actor, $context): array {
            $this->lock($job->getId());
            $fresh = $this->jobReader->load($job->getId(), $context);
            $now = $fresh?->getSteps()?->get($step->getId());
            if ($fresh === null || $now === null || $now->getStatus() !== StepStatus::WAITING || $now->getStationId() !== $step->getStationId()) {
                throw new \DomainException(self::changed($actor->german));
            }
            $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::ROUTE_CHANGED]);

            return $this->routeService->assignStations($fresh, [$step->getId() => $stationId], $data, $reason, $actor, $context);
        });
        $this->stepService->dispatch($events);
    }

    /**
     * Stand eines Jobs, um ihn nach der Verschiebung mit remember() zu merken.
     *
     * @return array<string, mixed>
     */
    public function snapshot(string $jobId): array
    {
        $row = $this->connection->fetchAssociative('SELECT off_route, revision FROM ld_opus_job WHERE id = :id', ['id' => Uuid::fromHexToBytes($jobId)]);
        $steps = [];
        foreach ($this->connection->fetchAllAssociative('SELECT * FROM ld_opus_job_step WHERE job_id = :id ORDER BY position, id', ['id' => Uuid::fromHexToBytes($jobId)]) as $step) {
            foreach ($step as $column => $value) {
                $step[$column] = $value !== null && self::binary($column) ? bin2hex((string) $value) : $value;
            }
            $steps[] = $step;
        }

        return ['offRoute' => $row['off_route'] ?? null, 'revision' => (int) ($row['revision'] ?? 0), 'gang' => $this->gangReader->activeForJobs([$jobId])[$jobId]['number'] ?? null, 'steps' => $steps];
    }

    /**
     * Den Weg vor einer Verschiebung merken; je Job nur die letzte (ältere sind in Ordo schon geschlossen).
     *
     * @param array<string, mixed> $before aus snapshot(), vor der Verschiebung
     */
    public function remember(string $moveId, string $jobId, array $before): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ld_opus_ordo_move (job_id, move_id, state_before, fingerprint, created_at) VALUES (:job, :move, :before, :print, NOW(3))
             ON DUPLICATE KEY UPDATE move_id = VALUES(move_id), state_before = VALUES(state_before), fingerprint = VALUES(fingerprint), created_at = VALUES(created_at)',
            ['job' => Uuid::fromHexToBytes($jobId), 'move' => Uuid::fromHexToBytes($moveId), 'before' => json_encode($before, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), 'print' => self::fingerprint($this->snapshot($jobId))],
            ['job' => ParameterType::BINARY, 'move' => ParameterType::BINARY],
        );
    }

    /**
     * Verschiebung zurücknehmen: Schritte, Reihenfolge und „Weg verlassen“ wie davor. Begonnen oder inzwischen geändert: Satz.
     *
     * @throws \DomainException mit Satz für Ordos fail()
     */
    public function undo(string $moveId, string $jobId, ?string $eventId, bool $german, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $events = $this->connection->transactional(function () use ($moveId, $jobId, $eventId, $german, $actor, $context): array {
            $this->lock($jobId);
            $job = $this->jobReader->load($jobId, $context);
            $row = $this->connection->fetchAssociative('SELECT state_before, fingerprint FROM ld_opus_ordo_move WHERE job_id = :job AND move_id = :move',
                ['job' => Uuid::fromHexToBytes($jobId), 'move' => Uuid::fromHexToBytes($moveId)]);
            $now = $this->snapshot($jobId);
            if ($job === null || $row === false || self::fingerprint($now) !== $row['fingerprint']) {
                throw new \DomainException($german ? 'Rückgängig geht nicht mehr: In Opus wurde daran schon gearbeitet oder der Weg geändert.' : 'Undo is no longer possible: work has started in Opus or the route was changed.');
            }
            $before = json_decode((string) $row['state_before'], true, 512, \JSON_THROW_ON_ERROR);
            if ($before['gang'] !== $now['gang']) {
                throw new \DomainException($german
                    ? \sprintf('Rückgängig geht nicht: Der Auftrag lag in der Sammelform %s. Bitte zurück verschieben und dort wieder aufnehmen.', $before['gang'] ?? $now['gang'])
                    : \sprintf('Undo is not possible: the work order was part of gang form %s. Please move it back and add it there again.', $before['gang'] ?? $now['gang']));
            }

            return $context->scope(Context::SYSTEM_SCOPE, fn () => $this->restore($job, $before, $now, $eventId, $actor, $context));
        });
        $this->stepService->dispatch($events);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $now
     *
     * @return list<OpusStepEvent>
     */
    private function restore(OpusJobEntity $job, array $before, array $now, ?string $eventId, \Lohndruckerei\Opus\Service\Actor $actor, Context $context): array
    {
        $at = $this->stepService->jobNow($job);
        $jobId = Uuid::fromHexToBytes($job->getId());
        $old = array_column($now['steps'], null, 'id');
        $changed = [];
        $restored = [];
        $flags = ['station' => false, 'order' => false];
        foreach ($before['steps'] as $step) {
            $id = $step['id'];
            $was = $old[$id] ?? null;
            if ($was === null) {
                throw new \DomainException(self::changed($actor->german));
            }
            unset($old[$id]);
            $set = [];
            foreach ($step as $column => $value) {
                if (!\in_array($column, self::KEEP, true) && $value !== $was[$column]) {
                    $set[$column] = $value !== null && self::binary($column) ? hex2bin($value) : $value;
                }
            }
            if ($set === []) {
                continue;
            }
            $this->connection->update('ld_opus_job_step', $set, ['id' => Uuid::fromHexToBytes($id)]);
            if (array_diff(array_keys($set), ['position']) !== []) {
                $was['status'] === StepStatus::SKIPPED && $step['status'] !== StepStatus::SKIPPED ? $restored[] = $id : $changed[] = $id;
            }
            $flags['station'] = $flags['station'] || \array_key_exists('station_id', $set);
        }
        $dropped = array_map('strval', array_keys($old)); // beim Verschieben eingefügte Schritte
        foreach ($dropped as $id) {
            $this->connection->delete('ld_opus_job_step', ['id' => Uuid::fromHexToBytes($id)]);
        }
        $this->connection->executeStatement('UPDATE ld_opus_job SET off_route = :off WHERE id = :id', ['off' => $before['offRoute'], 'id' => $jobId]);
        $this->connection->executeStatement('DELETE FROM ld_opus_ordo_move WHERE job_id = :id', ['id' => $jobId]);
        $this->stepService->bump($job);

        $fresh = $this->jobReader->load($job->getId(), $context) ?? $job;
        $sorted = StepFlow::sorted($fresh->getSteps() ?? []);
        $current = StepFlow::current($sorted);
        $names = static fn (?OpusJobStepEntity $s): array => ['process' => $s?->getProcess()?->label(true), 'station' => $s?->getStation()?->getName()];
        $this->stepService->logStation($fresh, null, null, null, 'route.changed', ['steps' => [$names(StepFlow::current(StepFlow::sorted($job->getSteps() ?? [])))]], ['steps' => [$names($current)]],
            $actor->german ? 'Verschieben rückgängig gemacht' : 'Move undone', $actor, $at, $context);
        $this->stepService->updateJobStatus($fresh, $sorted, $actor, $at->modify('+1 millisecond'), $context);

        $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::ROUTE_CHANGED]);
        $events = [$this->stepService->event(OpusStepEvent::ROUTE_CHANGED, $fresh, null, $context, $actor, $at, ['route' => [
            'changedStepIds' => $changed, 'addedStepIds' => $restored, 'droppedStepIds' => $dropped,
            'stationChanged' => $flags['station'], 'settingsChanged' => false, 'orderChanged' => $restored !== [] || $dropped !== [], 'instructionChanged' => false,
            'orderDeviation' => $fresh->getOrderDeviations() !== [], 'revision' => $fresh->getRevision(),
        ]])];

        return $current !== null && $current->getStatus() === StepStatus::WAITING ? [...$events, ...$this->stepService->readyEvents([$current], $fresh, $actor, $at, $context)] : $events;
    }

    /**
     * Welche Maschine der Ordo-Station gemeint ist: zuerst dieselbe Arbeit, dann ein kommender Schritt, dann ein früherer,
     * sonst die erste. Innerhalb davon geht die, die den Schritt kann, vor.
     *
     * @param list<string>                         $ids
     * @param list<OpusJobStepEntity>              $sorted
     * @param array<string, array<string, mixed>>  $items
     * @param array<string, mixed>                 $data
     *
     * @return array{stationId: string, step: ?OpusJobStepEntity, same: bool, forward: bool} step = Schritt, der dort gemacht würde
     */
    private function pick(array $ids, OpusJobStepEntity $current, array $sorted, array $items, array $data, bool $german): array
    {
        $index = (int) array_search($current, $sorted, true);
        $best = null;
        foreach ($ids as $order => $sid) {
            $process = $data['stations'][$sid]['process_id'] ?? null;
            $found = null;
            $kind = 3;
            foreach ($sorted as $i => $step) {
                if ($process === null || $items[$step->getId()]['processId'] !== $process) {
                    continue;
                }
                $k = match (true) {
                    $i === $index => 0,
                    $i > $index && $step->getStatus() === StepStatus::WAITING => 1,
                    $i < $index => 2,
                    default => 3,
                };
                // früher: der letzte zählt; später: der erste
                if ($k < $kind || ($k === 2 && $kind === 2)) {
                    [$kind, $found] = [$k, $k === 3 ? null : $step];
                }
            }
            $rank = [$kind, $found !== null && $this->unsuitable($items[$found->getId()], $sid, $data, $german) !== [] ? 1 : 0, $order];
            if ($best === null || $rank < $best[0]) {
                $best = [$rank, ['stationId' => $sid, 'step' => $found, 'same' => $kind === 0, 'forward' => $kind === 1]];
            }
        }

        return $best[1] ?? throw new \DomainException(self::changed($german));
    }

    /**
     * Was die Maschine nicht kann (nur Fähigkeiten; Regeln und Arbeitsplätze zählen hier nicht).
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function unsuitable(array $item, string $stationId, array $data, bool $german): array
    {
        return array_column(array_filter($this->planner->issues($item, $stationId, [], $data, $german), static fn (array $i) => $i['code'] === 'capability'), 'message');
    }

    /**
     * Offene Schritte vom aktuellen bis vor das Ziel (die fallen beim Sprung nach vorn weg).
     *
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return list<OpusJobStepEntity>
     */
    private static function between(array $sorted, OpusJobStepEntity $current, ?OpusJobStepEntity $target): array
    {
        $list = [];
        $on = false;
        foreach ($sorted as $step) {
            if ($target !== null && $step->getId() === $target->getId()) {
                break;
            }
            $on = $on || $step->getId() === $current->getId();
            if ($on && !\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                $list[] = $step;
            }
        }

        return $list;
    }

    /**
     * Aktive Opus-Maschinen einer Ordo-Station.
     *
     * @param array<string, mixed> $station
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    public static function active(array $station, array $data): array
    {
        $ids = array_map(static fn ($id) => \is_string($id) ? strtolower($id) : '', array_values((array) ($station['config']['opusStationIds'] ?? [])));

        return array_values(array_filter($ids, static fn (string $id) => (bool) ($data['stations'][$id]['active'] ?? false)));
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private static function fingerprint(array $snapshot): string
    {
        return hash('sha256', (string) json_encode(array_map(static fn (array $s) => array_map(static fn (string $c) => $s[$c] ?? null, self::COMPARE), $snapshot['steps'])));
    }

    private static function binary(string $column): bool
    {
        return $column === 'id' || str_ends_with($column, '_id');
    }

    private static function changed(bool $german): string
    {
        return $german ? 'Der Arbeitsauftrag wurde gerade geändert. Bitte die Seite neu laden.' : 'The work order has just been changed. Please reload.';
    }

    private function lock(string $jobId): void
    {
        $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
    }
}
