<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepFlow;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.31 (README 0.31 §7): mehrere Arbeitsgänge einer Station auf andere Maschinen desselben Prozesses legen, z. B. wegen
 * Auslastung oder vor dem Abschalten. Je Job bzw. Sammelform eine eigene Transaktion; was nicht geht, steht mit Satz im Ergebnis.
 *
 * Wartende Schritte behalten ihre ID (RouteService), laufende und angehaltene werden umgeleitet (StepService, 0.8).
 */
class RelocateService
{
    public const MAX_MOVES = 200;
    private const LOCKED_REASONS = [BlockReason::EXCHANGE, BlockReason::ORDO_HOLD, BlockReason::JOB_CANCELLED];

    public function __construct(
        private readonly Connection $connection,
        private readonly RoutePlanner $planner,
        private readonly RouteService $routeService,
        private readonly RouteAccess $routeAccess,
        private readonly StepService $stepService,
        private readonly StepEventBuilder $eventBuilder,
        private readonly JobReader $jobReader,
        private readonly StationReader $stationReader,
        private readonly GangReader $gangReader,
        private readonly GangService $gangService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array<string, mixed> admin-route.schema.json#/$defs/relocatePreview
     */
    public function preview(string $stationId, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $data = $this->planner->load();
        $stationId = $this->station($stationId, $data, $context, $german);
        $counts = $this->stationReader->counts(array_keys($data['stations']));

        $rows = [];
        $suggestions = [];
        $jobs = $this->jobsAt($stationId, $context);
        $gangs = $this->gangReader->activeForJobs(array_keys($jobs));
        foreach ($jobs as $job) {
            $gangId = $gangs[$job->getId()]['gangId'] ?? null;
            $items = $this->planner->items($job, $data, $gangId !== null ? $this->others($job, $gangId, $context) : []);
            foreach ($items as $item) {
                $step = $job->getSteps()?->get($item['id']);
                if ($item['stationId'] !== $stationId || !RoutePlanner::open($item) || $step === null || $this->lockedMessage($job, $step, $item, $german) !== null) {
                    continue;
                }
                $suggestion = $suggestions[$job->getId()] ??= $this->planner->suggestion($job, $data, $german);
                $machines = array_values(array_filter($this->routeService->machines($item, $suggestion, $data, $counts, $german), static fn (array $m) => $m['station']['id'] !== $stationId));
                $rows[] = [
                    'stepId' => $item['id'],
                    'job' => RouteService::jobRef($job),
                    'revision' => $job->getRevision(),
                    'status' => $item['status'],
                    'ready' => $item['ready'],
                    'gangId' => $item['shared'] ? $gangId : null,
                    'suggestedStationId' => null,
                    'machines' => $machines,
                    'prefer' => $suggestion['entries'][$item['processId'] ?? '']['prefer'] ?? [],
                    'due' => [$item['ready'] ? 0 : 1, $job->getDueAt()?->format('U') ?? '9999999999', $job->getJobNumber()],
                ];
            }
        }
        usort($rows, static fn (array $a, array $b) => $a['due'] <=> $b['due']);

        // Mitglieder einer Sammelform bekommen denselben Vorschlag
        $groups = [];
        foreach ($rows as $i => $row) {
            $groups[$row['gangId'] ?? 'step:' . $row['stepId']][] = $i;
        }
        foreach ($groups as $indexes) {
            $target = self::suggest(array_map(static fn (int $i) => $rows[$i], $indexes));
            foreach ($indexes as $i) {
                $rows[$i]['suggestedStationId'] = $target;
                foreach ($rows[$i]['machines'] as &$machine) {
                    $machine['suggested'] = $machine['station']['id'] === $target;
                }
                unset($machine, $rows[$i]['prefer'], $rows[$i]['due']);
            }
        }

        return ['station' => $this->routeService->brief($stationId), 'openWork' => $this->stationReader->openWork($stationId), 'steps' => $rows];
    }

    /**
     * @param array<string, mixed> $body relocateRequest
     *
     * @return array<string, mixed> admin-route.schema.json#/$defs/relocateResponse
     */
    public function relocate(string $stationId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $data = $this->planner->load();
        $stationId = $this->station($stationId, $data, $context, $actor->german);
        [$moves, $reason] = $this->input($body, $actor->german);
        $results = $this->run($stationId, $moves, $data, $reason, $actor, $context);

        return [
            'results' => array_map(static fn (string $id) => ['stepId' => $id, 'result' => $results[$id][0], 'message' => $results[$id][1]], array_map('strval', array_keys($moves))),
            'openWork' => $this->stationReader->openWork($stationId),
        ];
    }

    /**
     * Alle offenen Arbeitsgänge einiger Stationen auf andere legen (Ordo, 5.34.11). Rechte prüft Ordo; jeder Arbeitsgang bekommt die
     * erste Maschine seines Prozesses, die ihn kann.
     *
     * @param list<string> $fromIds
     * @param list<string> $toIds
     *
     * @return array{moved: int, failed: list<array{lineItemId: ?string, error: string}>} moved = Aufträge
     */
    public function relocateAll(array $fromIds, array $toIds, ?string $reason, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $data = $this->planner->load();
        $toIds = OrdoMoveService::active(['config' => ['opusStationIds' => $toIds]], $data);
        $moved = [];
        $failed = [];
        foreach (array_diff(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : '', $fromIds)), $toIds) as $stationId) {
            if (!isset($data['stations'][$stationId])) {
                continue;
            }
            $moves = [];
            $jobOf = [];
            foreach ($this->jobsAt($stationId, $context) as $job) {
                foreach ($this->planner->items($job, $data) as $item) {
                    if ($item['stationId'] !== $stationId || !RoutePlanner::open($item)) {
                        continue;
                    }
                    $jobOf[$item['id']] = $job;
                    $same = array_values(array_filter($toIds, static fn (string $id) => $item['processId'] !== null && $data['stations'][$id]['process_id'] === $item['processId']));
                    if ($same === []) {
                        $failed[] = ['lineItemId' => $job->getOrderLineItemId(), 'error' => $german
                            ? \sprintf('%s: Am Ziel gibt es keine Maschine für „%s“.', $job->getJobNumber(), $job->getSteps()?->get($item['id'])?->getProcess()?->label(true) ?? '')
                            : \sprintf('%s: the target has no machine for “%s”.', $job->getJobNumber(), $job->getSteps()?->get($item['id'])?->getProcess()?->label(false) ?? '')];
                        continue;
                    }
                    $able = array_values(array_filter($same, fn (string $id) => array_filter($this->planner->issues($item, $id, [], $data, $german), static fn (array $i) => $i['code'] === 'capability') === []));
                    $moves[$item['id']] = ['toStationId' => $able[0] ?? $same[0], 'expectedRevision' => $job->getRevision(), 'confirmUnsuitable' => false];
                }
            }
            foreach ($moves !== [] ? $this->run($stationId, $moves, $data, $reason, $actor, $context) : [] as $stepId => [$result, $message]) {
                $job = $jobOf[$stepId];
                if ($result === 'moved') {
                    $moved[$job->getId()] = true;
                } else {
                    $failed[] = ['lineItemId' => $job->getOrderLineItemId(), 'error' => $message ?? $job->getJobNumber()];
                }
            }
        }

        return ['moved' => \count($moved), 'failed' => $failed];
    }

    /**
     * @param array<string, array{toStationId: ?string, expectedRevision: int, confirmUnsuitable: bool}> $moves
     * @param array<string, mixed> $data
     *
     * @return array<string, array{0: string, 1: ?string}> Schritt-ID → Ergebnis, Satz
     */
    private function run(string $stationId, array $moves, array $data, ?string $reason, Actor $actor, Context $context): array
    {
        $jobOf = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(id)), LOWER(HEX(job_id)) FROM ld_opus_job_step WHERE id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList(array_keys($moves))],
            ['ids' => ArrayParameterType::BINARY],
        );
        $gangs = $this->gangReader->activeForJobs(array_values(array_unique($jobOf)));
        $results = [];
        $groups = [];
        foreach ($moves as $stepId => $move) {
            if (!isset($jobOf[$stepId])) {
                $results[$stepId] = ['changed', $actor->german ? 'Diesen Schritt gibt es nicht mehr, bitte neu laden.' : 'This step no longer exists, please reload.'];
                continue;
            }
            $gangId = $gangs[$jobOf[$stepId]]['gangId'] ?? null;
            $key = $gangId ?? $jobOf[$stepId];
            $groups[$key]['gangId'] = $gangId;
            $groups[$key]['jobs'][$jobOf[$stepId]][$stepId] = $move;
        }
        foreach ($groups as $group) {
            foreach ($this->split($group, $stationId, $data, $context) as $part) {
                $results += $this->moveGroup($part, $stationId, $data, $reason, $actor, $context);
            }
        }

        return $results;
    }

    /**
     * Mitglieder einer Sammelform gehören nur zusammen, solange der Schritt gemeinsam ist (nach dem Trennen einzeln).
     *
     * @param array{gangId: ?string, jobs: array<string, array<string, array<string, mixed>>>} $group
     * @param array<string, mixed> $data
     *
     * @return list<array{gangId: ?string, jobs: array<string, array<string, array<string, mixed>>>}>
     */
    private function split(array $group, string $stationId, array $data, Context $context): array
    {
        if ($group['gangId'] === null) {
            return [$group];
        }
        $shared = [];
        $parts = [];
        foreach ($group['jobs'] as $jobId => $moves) {
            $job = $this->jobReader->load((string) $jobId, $context);
            $items = $job !== null ? $this->planner->items($job, $data, $this->others($job, $group['gangId'], $context)) : [];
            if (array_filter($items, static fn (array $i) => $i['shared'] && $i['stationId'] === $stationId && isset($moves[$i['id']])) !== []) {
                $shared[$jobId] = $moves;
            } else {
                $parts[] = ['gangId' => null, 'jobs' => [$jobId => $moves]];
            }
        }

        return $shared === [] ? $parts : [['gangId' => $group['gangId'], 'jobs' => $shared], ...$parts];
    }

    /**
     * Ein Job bzw. eine Sammelform: alles oder nichts.
     *
     * @param array{gangId: ?string, jobs: array<string, array<string, array<string, mixed>>>} $group
     * @param array<string, mixed> $data
     *
     * @return array<string, array{0: string, 1: ?string}> Schritt-ID → Ergebnis, Satz
     */
    private function moveGroup(array $group, string $stationId, array $data, ?string $reason, Actor $actor, Context $context): array
    {
        $german = $actor->german;
        $stepIds = array_map('strval', array_merge(...array_map('array_keys', array_values($group['jobs']))));
        try {
            $events = $this->connection->transactional(function () use ($group, $stationId, $data, $reason, $actor, $context, $german): array {
                if ($group['gangId'] !== null) {
                    $this->gangReader->row($group['gangId'], true);
                }
                $jobIds = array_map('strval', array_keys($group['jobs']));
                $this->connection->fetchFirstColumn('SELECT id FROM ld_opus_job WHERE id IN (:ids) ORDER BY id FOR UPDATE',
                    ['ids' => Uuid::fromHexToBytesList($jobIds)], ['ids' => ArrayParameterType::BINARY]);

                $jobs = [];
                foreach ($group['jobs'] as $jobId => $moves) {
                    $job = $this->jobReader->load((string) $jobId, $context);
                    if ($job === null) {
                        throw new RelocateRefused('changed', $german ? 'Diesen Auftrag gibt es nicht mehr.' : 'This work order no longer exists.');
                    }
                    $jobs[$jobId] = $job;
                    $this->check($job, $moves, $stationId, $data, $german);
                }
                if ($group['gangId'] !== null) {
                    $this->checkGang($group, $jobs, $stationId, $context, $german);
                }

                $this->eventBuilder->jointGang($group['gangId']);
                try {
                    $events = [];
                    foreach ($group['jobs'] as $jobId => $moves) {
                        $events = [...$events, ...$this->move($jobs[$jobId], $moves, $data, $reason, $actor, $context)];
                    }
                } finally {
                    $this->eventBuilder->jointGang(null);
                }
                if ($group['gangId'] !== null) {
                    $this->gangService->touch($group['gangId']);
                }

                return $events;
            });
        } catch (RelocateRefused $e) {
            return array_fill_keys($stepIds, [$e->result, $e->getMessage()]);
        } catch (OpusException $e) {
            return array_fill_keys($stepIds, ['locked', $e->getMessage()]);
        }
        $this->stepService->dispatch($events);

        return array_fill_keys($stepIds, ['moved', null]);
    }

    /**
     * @param array<string, array<string, mixed>> $moves
     * @param array<string, mixed>                $data
     */
    private function check(OpusJobEntity $job, array $moves, string $stationId, array $data, bool $german): void
    {
        $number = $job->getJobNumber();
        $items = array_column($this->planner->items($job, $data), null, 'id');
        $suggestion = null;
        foreach ($moves as $stepId => $move) {
            $item = $items[$stepId];
            $step = $job->getSteps()?->get((string) $stepId);
            if ($job->getStatus() === JobStatus::CANCELLED || !RoutePlanner::open($item)) {
                throw new RelocateRefused('locked', $german ? \sprintf('%s: Der Schritt ist schon abgeschlossen.', $number) : \sprintf('%s: The step is already completed.', $number));
            }
            if ($job->getRevision() !== $move['expectedRevision'] || $item['stationId'] !== $stationId || $step === null) {
                throw new RelocateRefused('changed', $german
                    ? \sprintf('%s wurde gerade geändert, bitte noch einmal versuchen.', $number) : \sprintf('%s has just been changed, please try again.', $number));
            }
            $locked = $this->lockedMessage($job, $step, $item, $german);
            if ($locked !== null) {
                throw new RelocateRefused('locked', $number . ': ' . $locked);
            }
            $target = $move['toStationId'];
            if ($target === null) {
                if ($item['ready'] || $item['status'] !== StepStatus::WAITING) {
                    throw new RelocateRefused('invalid_target', $german
                        ? \sprintf('%s ist hier schon dran, bitte eine Maschine wählen.', $number) : \sprintf('%s is already due here, please choose a machine.', $number));
                }
                continue;
            }
            $station = $data['stations'][$target] ?? null;
            if ($station === null || !$station['active'] || $target === $stationId || $item['processId'] === null || $station['process_id'] !== $item['processId']) {
                throw new RelocateRefused('invalid_target', $german
                    ? 'Bitte eine andere aktive Station desselben Arbeitsgangs wählen.' : 'Please choose another active station of the same operation.');
            }
            if (!$move['confirmUnsuitable']) {
                $suggestion ??= $this->planner->suggestion($job, $data, $german);
                $issues = $this->planner->issues($item, $target, $suggestion, $data, $german);
                if ($issues !== []) {
                    throw new RelocateRefused('unsuitable', $number . ': ' . implode(' ', array_column($issues, 'message')));
                }
            }
        }
    }

    /**
     * Gemeinsamer Schritt: alle aktiven Mitglieder, alle an dieselbe Station.
     *
     * @param array{gangId: ?string, jobs: array<string, array<string, array<string, mixed>>>} $group
     * @param array<string, OpusJobEntity> $jobs
     */
    private function checkGang(array $group, array $jobs, string $stationId, Context $context, bool $german): void
    {
        $gangId = (string) $group['gangId'];
        $number = (string) ($this->gangReader->row($gangId)['number'] ?? '');
        $split = new RelocateRefused('gang_split', $german
            ? \sprintf('Sammelform %s geht nur zusammen an dieselbe Maschine.', $number) : \sprintf('Gang form %s can only move together to the same machine.', $number));
        $members = [];
        foreach ($this->gangReader->memberRows($gangId) as $row) {
            if ($row['left_at'] === null) {
                $members[] = $row['job_id'];
            }
        }
        $targets = [];
        foreach ($members as $jobId) {
            $job = $jobs[$jobId] ?? null;
            if ($job === null) {
                $other = $this->jobReader->load($jobId, $context);
                if ($other === null || $other->getStatus() === JobStatus::CANCELLED) {
                    continue;
                }
                throw $split;
            }
            foreach ($group['jobs'][$jobId] as $stepId => $move) {
                $targets[$job->getSteps()?->get((string) $stepId)?->getProcessId() ?? ''][$jobId] = $move['toStationId'] ?? 'none';
            }
        }
        foreach ($targets as $byJob) {
            if (\count($byJob) !== \count($jobs) || \count(array_unique($byJob)) !== 1) {
                throw $split;
            }
        }
    }

    /**
     * @param array<string, array<string, mixed>> $moves
     * @param array<string, mixed>                $data
     *
     * @return list<\Lohndruckerei\Opus\Event\OpusStepEvent>
     */
    private function move(OpusJobEntity $job, array $moves, array $data, ?string $reason, Actor $actor, Context $context): array
    {
        $waiting = [];
        $running = [];
        foreach ($moves as $stepId => $move) {
            $step = $job->getSteps()?->get((string) $stepId);
            if ($step?->getStatus() === StepStatus::WAITING) {
                $waiting[(string) $stepId] = $move['toStationId'] ?? 'none';
            } elseif ($step !== null) {
                $running[(string) $stepId] = [$step->getStatus(), (string) $move['toStationId']];
            }
        }
        $events = $waiting !== [] ? $this->routeService->assignStations($job, $waiting, $data, $reason, $actor, $context) : [];
        foreach ($running as $stepId => [$status, $target]) {
            $revision = (int) $this->connection->fetchOne('SELECT revision FROM ld_opus_job WHERE id = :id', ['id' => Uuid::fromHexToBytes($job->getId())]);
            [, $more] = $this->stepService->rerouteEvents((string) $stepId, $status, $revision, $target, 'other_machine', $reason, 'none', $actor, $context);
            $events = [...$events, ...$more];
        }

        return $events;
    }

    /**
     * Warum sich ein offener Schritt nicht verlegen lässt; null = geht.
     *
     * @param array<string, mixed> $item
     */
    private function lockedMessage(OpusJobEntity $job, OpusJobStepEntity $step, array $item, bool $german): ?string
    {
        if ($item['shipping'] || $item['dataCheck']) {
            return $german ? 'Dieser Schritt lässt sich nicht auf eine andere Maschine legen.' : 'This step cannot be moved to another machine.';
        }
        if ($step->getStatus() === StepStatus::BLOCKED && \in_array($step->getBlockReasonCode(), self::LOCKED_REASONS, true)) {
            return ($german ? 'Gerade gesperrt: ' : 'Currently locked: ') . ($step->getBlockReason() ?? BlockReason::label((string) $step->getBlockReasonCode(), $german));
        }
        if ($step->getStatus() !== StepStatus::WAITING && StepFlow::current(StepFlow::sorted($job->getSteps() ?? []))?->getId() !== $step->getId()) {
            return $german ? 'Davor ist noch ein Schritt offen.' : 'An earlier step is still open.';
        }

        return null;
    }

    /**
     * Nächste passende Station für alle Zeilen: von den Regeln bevorzugte zuerst, dann die mit den wenigsten Wartenden.
     *
     * @param list<array<string, mixed>> $rows
     */
    private static function suggest(array $rows): ?string
    {
        $best = null;
        foreach ($rows[0]['machines'] as $index => $machine) {
            $sid = $machine['station']['id'];
            foreach ($rows as $row) {
                $same = array_filter($row['machines'], static fn (array $m) => $m['station']['id'] === $sid && $m['suitable']);
                if ($same === []) {
                    continue 2;
                }
            }
            $rank = [isset($rows[0]['prefer'][$sid]) ? 0 : 1, $machine['waiting'], $index];
            if ($best === null || $rank < $best[0]) {
                $best = [$rank, $sid];
            }
        }

        return $best[1] ?? null;
    }

    /**
     * @return array<string, OpusJobEntity>
     */
    private function jobsAt(string $stationId, Context $context): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(s.job_id)) FROM ld_opus_job_step s JOIN ld_opus_job j ON j.id = s.job_id
             WHERE s.station_id = :station AND s.status NOT IN (:completed) AND j.status <> :cancelled',
            ['station' => Uuid::fromHexToBytes($stationId), 'completed' => StepStatus::COMPLETED, 'cancelled' => JobStatus::CANCELLED],
            ['completed' => ArrayParameterType::STRING],
        );
        $jobs = [];
        foreach ($this->jobReader->loadMany($ids, $context) as $job) {
            $jobs[$job->getId()] = $job;
        }

        return $jobs;
    }

    /**
     * @return list<OpusJobEntity>
     */
    private function others(OpusJobEntity $job, string $gangId, Context $context): array
    {
        $ids = [];
        foreach ($this->gangReader->memberRows($gangId) as $row) {
            if ($row['left_at'] === null && $row['job_id'] !== $job->getId()) {
                $ids[] = $row['job_id'];
            }
        }

        return array_values(array_filter($this->jobReader->loadMany($ids, $context)->getElements(), static fn (OpusJobEntity $j) => $j->getStatus() !== JobStatus::CANCELLED));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function station(string $stationId, array $data, Context $context, bool $german): string
    {
        $stationId = strtolower($stationId);
        if (!isset($data['stations'][$stationId])) {
            throw OpusException::stationNotFound($stationId, $german);
        }
        $this->routeAccess->assertRelocate($stationId, (string) $data['stations'][$stationId]['name'], $context, $german);

        return $stationId;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{0: array<string, array{toStationId: ?string, expectedRevision: int, confirmUnsuitable: bool}>, 1: ?string}
     */
    private function input(array $body, bool $german): array
    {
        $errors = [];
        $moves = [];
        $raw = $body['moves'] ?? null;
        if (!\is_array($raw) || !array_is_list($raw) || $raw === [] || \count($raw) > self::MAX_MOVES) {
            $errors[] = ['path' => 'moves', 'message' => $german ? \sprintf('Bitte 1 bis %d Arbeitsgänge wählen.', self::MAX_MOVES) : \sprintf('Please choose 1 to %d steps.', self::MAX_MOVES)];
            $raw = [];
        }
        foreach ($raw as $i => $move) {
            $stepId = \is_array($move) && \is_string($move['stepId'] ?? null) ? strtolower($move['stepId']) : '';
            $target = \is_array($move) ? ($move['toStationId'] ?? null) : null;
            $revision = \is_array($move) ? ($move['expectedRevision'] ?? null) : null;
            $confirm = \is_array($move) ? ($move['confirmUnsuitable'] ?? false) : false;
            if (!Uuid::isValid($stepId) || isset($moves[$stepId])) {
                $errors[] = ['path' => 'moves/' . $i . '/stepId', 'message' => $german ? 'Schritt fehlt oder steht doppelt in der Liste.' : 'Step is missing or listed twice.'];
            } elseif (!\array_key_exists('toStationId', $move) || ($target !== null && (!\is_string($target) || !Uuid::isValid(strtolower($target))))) {
                $errors[] = ['path' => 'moves/' . $i . '/toStationId', 'message' => $german ? 'Bitte eine Maschine wählen.' : 'Please choose a machine.'];
            } elseif (!\is_int($revision) || $revision < 0) {
                $errors[] = ['path' => 'moves/' . $i . '/expectedRevision', 'message' => $german ? 'Stand fehlt. Bitte die Seite neu laden.' : 'Revision is missing. Please reload the page.'];
            } elseif (!\is_bool($confirm)) {
                $errors[] = ['path' => 'moves/' . $i . '/confirmUnsuitable', 'message' => $german ? 'Bitte ja oder nein.' : 'Please give yes or no.'];
            } else {
                $moves[$stepId] = ['toStationId' => $target !== null ? strtolower($target) : null, 'expectedRevision' => $revision, 'confirmUnsuitable' => $confirm];
            }
        }
        $reason = $body['reason'] ?? null;
        if ($reason !== null && (!\is_string($reason) || mb_strlen(trim($reason)) > RoutePlanner::TEXT_LENGTH)) {
            $errors[] = ['path' => 'reason', 'message' => $german ? 'Grund: höchstens 1000 Zeichen.' : 'Reason: at most 1000 characters.'];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        return [$moves, \is_string($reason) && trim($reason) !== '' ? trim($reason) : null];
    }
}
