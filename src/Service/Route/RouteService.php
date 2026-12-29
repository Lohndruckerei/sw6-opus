<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Process\RouteLevel;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\SettingCatalog;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepFlow;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.31 (README 0.31 §4): Produktionsweg eines Jobs lesen, als Vorschau rechnen und in einem Vorgang speichern.
 *
 * Speichern: eine Transaktion, alles oder nichts, je Job ein Protokolleintrag route.changed, danach opus.route.changed (und bei
 * Bedarf opus.order.deviation_changed und opus.step.ready). Gerechnet wird in RoutePlanner.
 */
class RouteService
{
    private const MAX_STEPS = 50;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $briefs = null;

    /**
     * @param EntityRepository<OpusJobCollection>     $ldOpusJobRepository
     * @param EntityRepository<OpusJobStepCollection> $ldOpusJobStepRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly EntityRepository $ldOpusJobStepRepository,
        private readonly Connection $connection,
        private readonly RoutePlanner $planner,
        private readonly RouteAccess $routeAccess,
        private readonly StepService $stepService,
        private readonly JobReader $jobReader,
        private readonly StationReader $stationReader,
        private readonly GangReader $gangReader,
        private readonly GangService $gangService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array<string, mixed> admin-route.schema.json
     */
    public function read(string $jobId, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $job = $this->load($jobId, $context, $actor->german);
        $data = $this->planner->load();
        $access = $this->routeAccess->access($job, $context, $actor->german);
        [$gang, $others] = $this->gang($job, $context);
        $plan = $this->plan($job, $data, $others, null, null, false, $access, $actor, new \DateTimeImmutable());

        return $this->format($plan, $access, $gang, $others, $data, $actor->german);
    }

    /**
     * Weg, wie er nach dem Speichern wäre; ändert nichts und verlangt keine Bestätigung.
     *
     * @param array<string, mixed> $body routeWrite
     *
     * @return array<string, mixed>
     */
    public function preview(string $jobId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $input = $this->input($body, $actor->german);
        $job = $this->load($jobId, $context, $actor->german);
        $this->assertWritable($job, $input['expectedRevision'], $actor, $context);
        $access = $this->writeAccess($job, $context, $actor->german);
        $data = $this->planner->load();
        [$gang, $others] = $this->gang($job, $context);
        $plan = $this->plan($job, $data, $others, $input['steps'], $input['instruction'], $input['hasInstruction'], $access, $actor, new \DateTimeImmutable());

        return $this->format($plan, $access, $gang, $others, $data, $actor->german);
    }

    /**
     * @param array<string, mixed> $body routeWrite
     *
     * @return array<string, mixed> gespeicherter Weg
     */
    public function save(string $jobId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $input = $this->input($body, $german);
        $jobId = strtolower($jobId);
        // vor der Transaktion: die Sammelform wird vor ihren Jobs gesperrt (gleiche Reihenfolge wie GangService)
        $gangId = $this->gangReader->activeForJobs([$jobId])[$jobId]['gangId'] ?? null;

        $events = $this->connection->transactional(function () use ($jobId, $gangId, $input, $actor, $german, $context): array {
            if ($gangId !== null) {
                $this->gangReader->row($gangId, true);
            }
            if (Uuid::isValid($jobId)) {
                $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
            }
            $job = $this->load($jobId, $context, $german);
            $this->assertWritable($job, $input['expectedRevision'], $actor, $context);
            $access = $this->writeAccess($job, $context, $german);
            $active = $this->gangReader->activeForJobs([$jobId])[$jobId] ?? null;
            if ($active !== null && $active['gangId'] !== $gangId) {
                throw OpusException::gangChanged($german ? 'Der Auftrag ist gerade in eine Sammelform gekommen. Bitte neu laden.' : 'The work order has just joined a gang form. Please reload.',
                    $this->gangReader->format($active['gangId'], $context) ?? [], $german);
            }
            $scope = $input['scope'];
            if ($active === null && $scope === 'gang') {
                throw OpusException::validationFailed([['path' => 'gang/scope', 'message' => $german
                    ? 'Der Auftrag ist in keiner Sammelform mehr. Bitte neu laden.' : 'The work order is no longer in a gang form. Please reload.']], $german);
            }

            $data = $this->planner->load();
            $locked = null;
            if ($active !== null && $scope !== null) {
                $locked = $this->gangService->lockForRoute($active['gangId'], (int) $input['gangRevision'], $context, $german);
            }
            [, $others] = $this->gang($job, $context);
            $now = $this->stepService->jobNow($job);
            $plan = $this->plan($job, $data, $others, $input['steps'], $input['instruction'], $input['hasInstruction'], $access, $actor, $now);
            if (!self::changes($plan)) {
                return [];
            }

            $sharedStep = self::sharedChange($plan);
            if ($sharedStep !== null && $locked === null) {
                throw OpusException::gangDecisionRequired($jobId, $sharedStep, $active['number'] ?? '', $this->gangReader->format($active['gangId'] ?? '', $context) ?? [], $german);
            }

            $plans = [$plan];
            if ($locked !== null && $scope === 'gang') {
                foreach ($others as $other) {
                    $member = $this->memberPlan($plan, $other, [...array_filter($others, static fn (OpusJobEntity $o) => $o !== $other), $job], $data, $input, $actor, $context);
                    if (self::changes($member)) {
                        $plans[] = $member;
                    }
                }
            }
            $this->assertConfirmed($plans, $input['confirmed'], $german);
            if ($locked !== null && $scope === 'leave' && $sharedStep !== null) {
                $this->gangService->leaveForRoute($locked['gang'], $jobId, $actor, $context);
            }

            $events = [];
            foreach ($plans as $p) {
                $events = [...$events, ...$this->persist($p, $data, $input['reason'], $actor, $context)];
            }
            if ($locked !== null && $scope === 'gang') {
                $this->gangService->touch($locked['gang']['id']);
                // 0.32: Kopf der Sammelform zeigt danach das neue Material und Laminat
                $this->gangService->refreshMaterial($locked['gang']['id'], $context);
            }

            return $events;
        });
        $this->stepService->dispatch($events);

        return $this->read($jobId, $context);
    }

    /**
     * Schritte eines Jobs in der Transaktion des Aufrufers ändern (RelocateService): Job und Sammelform sind gesperrt, Rechte
     * und Bestätigung hat der Aufrufer geprüft. Alle anderen wartenden Schritte bleiben, wie sie sind.
     *
     * @param array<string, string> $stations Schritt-ID → Station bzw. 'none'
     * @param array<string, mixed>  $data     RoutePlanner::load()
     *
     * @return list<OpusStepEvent> nach dem Commit zu verschicken
     */
    public function assignStations(OpusJobEntity $job, array $stations, array $data, ?string $reason, Actor $actor, Context $context): array
    {
        $steps = [];
        foreach (StepFlow::sorted($job->getSteps() ?? []) as $step) {
            if ($step->getStatus() === StepStatus::WAITING) {
                $steps[] = ['id' => $step->getId(), 'settings' => [], 'drop' => false] + (isset($stations[$step->getId()]) ? ['station' => $stations[$step->getId()]] : []);
            }
        }
        $access = ['level' => RouteLevel::OPEN_STEPS, 'stationName' => null, 'reason' => null];
        $plan = $this->plan($job, $data, [], $steps, null, false, $access, $actor, $this->stepService->jobNow($job));

        return self::changes($plan) ? $this->persist($plan, $data, $reason, $actor, $context) : [];
    }

    /**
     * Wählbare Stationen eines Schritts (admin-route.schema.json#/$defs/machine), nach position.
     *
     * @param array<string, mixed>                $item
     * @param array<string, mixed>                $suggestion
     * @param array<string, mixed>                $data
     * @param array<string, array<string, mixed>> $counts      StationReader::counts()
     *
     * @return list<array<string, mixed>>
     */
    public function machines(array $item, array $suggestion, array $data, array $counts, bool $german): array
    {
        $pid = $item['processId'];
        $ids = array_filter($data['processes'][$pid ?? '']['stationIds'] ?? [], static fn (string $sid) => $data['stations'][$sid]['active']);
        if ($pid === null || $ids === []) {
            return [];
        }
        $suggested = $this->planner->choose($pid, array_column($item['settings'], null, 'key'), $suggestion, $data, $german)['stationId'];
        $result = [];
        foreach ($ids as $sid) {
            $issues = $this->planner->issues($item, $sid, $suggestion, $data, $german);
            $result[] = [
                'station' => $this->brief($sid),
                'waiting' => (int) ($counts[$sid]['waiting'] ?? 0),
                'upcoming' => (int) ($counts[$sid]['upcoming'] ?? 0),
                'inProgress' => (int) ($counts[$sid]['in_progress'] ?? 0),
                'suitable' => $issues === [],
                'suggested' => $sid === $suggested,
                'selected' => $sid === $item['stationId'],
                'issues' => $issues,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null stationBrief
     */
    public function brief(?string $stationId): ?array
    {
        $this->briefs ??= $this->jobReader->stationBriefs();

        return $stationId === null ? null : ($this->briefs[$stationId] ?? ['id' => $stationId, 'name' => '', 'shortName' => '', 'color' => null, 'icon' => null]);
    }

    // ---- Rechnen ----------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed>            $data
     * @param list<OpusJobEntity>             $others
     * @param list<array<string, mixed>>|null $steps
     * @param array{level: string, stationName: ?string, reason: ?string} $access
     *
     * @return array<string, mixed>
     */
    private function plan(OpusJobEntity $job, array $data, array $others, ?array $steps, ?string $instruction, bool $hasInstruction, array $access, Actor $actor, \DateTimeImmutable $now): array
    {
        $german = $actor->german;
        $before = $this->planner->items($job, $data, $others);
        $suggestion = $this->planner->suggestion($job, $data, $german);
        $applied = $this->planner->apply($job, $before, $steps, $suggestion, $data, $access, $actor, $now);

        $current = $job->getInstruction();
        $instructionChanged = $hasInstruction && $instruction !== ($current['text'] ?? null);
        if ($instructionChanged && !RouteLevel::atLeast($access['level'], RouteLevel::OPEN_STEPS)) {
            throw OpusException::routeNotAllowed($job->getId(), null, $access, (string) $access['reason'], $german);
        }
        $deviations = OrderDeviations::of($applied['items'], $suggestion, $data);

        return [
            'job' => $job,
            'before' => $before,
            'suggestion' => $suggestion,
            'deviations' => $deviations,
            'warnings' => $this->planner->warnings($applied['items'], $suggestion, $data, $deviations, $german),
            'warningsBefore' => $steps === null ? null : $this->planner->warnings($before, $suggestion, $data, OrderDeviations::of($before, $suggestion, $data), $german),
            'instruction' => $instructionChanged ? ($instruction !== null ? ['text' => $instruction] + RoutePlanner::mark($actor, $now) : null) : $current,
            'instructionChanged' => $instructionChanged,
            'now' => $now,
        ] + $applied;
    }

    /**
     * @param array<string, mixed> $plan
     */
    private static function changes(array $plan): bool
    {
        return $plan['changes'] !== [] || $plan['orderChanged'] || $plan['instructionChanged'];
    }

    /**
     * Erster gemeinsamer Schritt, dessen Maschine, Einstellungen, Platz im Weg oder Bestand sich ändert.
     *
     * @param array<string, mixed> $plan
     */
    private static function sharedChange(array $plan): ?string
    {
        foreach ($plan['before'] as $item) {
            if (!$item['shared']) {
                continue;
            }
            $change = $plan['changes'][$item['id']] ?? null;
            if (($change !== null && ($change['station'] || $change['settings'] !== [] || $change['dropped'])) || \in_array($item['id'], $plan['movedIds'], true)) {
                return $item['id'];
            }
        }

        return null;
    }

    /**
     * Dieselbe Änderung an den gemeinsamen Schritten für ein anderes Mitglied der Sammelform.
     *
     * @param array<string, mixed> $plan   geplante Änderung am eigenen Job
     * @param list<OpusJobEntity>  $others die übrigen Mitglieder, aus Sicht von $member
     * @param array<string, mixed> $data
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function memberPlan(array $plan, OpusJobEntity $member, array $others, array $data, array $input, Actor $actor, Context $context): array
    {
        $german = $actor->german;
        $after = array_column(array_filter($plan['items'], static fn (array $i) => $i['id'] !== null), null, 'id');
        $writes = [];
        $counterparts = []; // eigener Schritt → Schritt des Mitglieds
        foreach ($plan['before'] as $item) {
            if (!$item['shared']) {
                continue;
            }
            $target = RoutePlanner::counterpart($member, $item['processId'], $item['stationId']);
            if ($target === null) {
                continue;
            }
            $counterparts[$item['id']] = $target;
            $change = $plan['changes'][$item['id']] ?? null;
            if ($change === null) {
                continue;
            }
            $write = ['id' => $target, 'settings' => [], 'drop' => $change['dropped']];
            if ($change['station']) {
                $write['station'] = $after[$item['id']]['stationId'] ?? 'none';
            }
            $values = array_column($after[$item['id']]['settings'], 'value', 'key');
            foreach ($change['settings'] as $key) {
                $write['settings'][$key] = $values[$key] ?? null;
            }
            if ($change['instruction']) {
                $write['instruction'] = $after[$item['id']]['instruction']['text'] ?? null;
            }
            $writes[$target] = $write;
        }

        $steps = [];
        foreach (StepFlow::sorted($member->getSteps() ?? []) as $step) {
            $write = $writes[$step->getId()] ?? null;
            if ($step->getStatus() === StepStatus::WAITING) {
                $steps[$step->getId()] = $write ?? ['id' => $step->getId(), 'settings' => [], 'drop' => false];
            } elseif ($write !== null) {
                if ($write['settings'] !== [] || isset($write['station']) || $write['drop']) {
                    throw OpusException::validationFailed([['path' => 'gang/scope', 'message' => $german
                        ? \sprintf('Bei %s läuft dieser Schritt schon oder ist angehalten, für alle ändern geht nicht.', $member->getJobNumber())
                        : \sprintf('This step has already started or is on hold for %s, so it cannot be changed for all.', $member->getJobNumber())]], $german);
                }
                $steps[$step->getId()] = $write;
            }
        }
        if ($plan['orderChanged']) {
            // die gemeinsamen Schritte tauschen untereinander die Plätze, alles andere bleibt
            $wanted = [];
            foreach ($plan['items'] as $item) {
                $target = $counterparts[$item['id'] ?? ''] ?? null;
                if ($target !== null && isset($steps[$target])) {
                    $wanted[] = $target;
                }
            }
            $slots = $wanted;
            $wanted = array_values($wanted);
            $i = 0;
            $ordered = [];
            foreach ($steps as $id => $write) {
                $ordered[] = \in_array($id, $slots, true) ? $steps[$wanted[$i++]] : $write;
            }
            $steps = $ordered;
        }
        $now = $this->stepService->jobNow($member);

        return $this->plan($member, $data, $others, $steps === [] ? null : array_values($steps), $input['instruction'], $input['hasInstruction'] && $plan['instructionChanged'],
            $this->writeAccess($member, $context, $german), $actor, $now);
    }

    /**
     * @param list<array<string, mixed>> $plans
     * @param list<string>               $confirmed
     */
    private function assertConfirmed(array $plans, array $confirmed, bool $german): void
    {
        $missing = false;
        $all = [];
        foreach ($plans as $n => $plan) {
            $known = array_column($plan['warningsBefore'] ?? $plan['warnings'], 'key');
            foreach ($plan['warnings'] as $warning) {
                $missing = $missing || ($warning['confirm'] && !\in_array($warning['key'], $known, true) && !\in_array($warning['key'], $confirmed, true));
                $all[] = $n === 0 ? $warning : ['message' => $plan['job']->getJobNumber() . ': ' . $warning['message']] + $warning;
            }
        }
        if ($missing) {
            throw OpusException::routeConfirmationRequired($plans[0]['job']->getId(), $all, $german);
        }
    }

    // ---- Schreiben --------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $plan
     * @param array<string, mixed> $data
     *
     * @return list<OpusStepEvent>
     */
    private function persist(array $plan, array $data, ?string $reason, Actor $actor, Context $context): array
    {
        return $context->scope(Context::SYSTEM_SCOPE, function () use ($plan, $data, $reason, $actor, $context): array {
            /** @var OpusJobEntity $job */
            $job = $plan['job'];
            $now = $plan['now'];
            $german = $actor->german;
            $sorted = StepFlow::sorted($job->getSteps() ?? []);
            $ready = StepFlow::readiness($sorted);
            $positions = array_map(static fn ($s) => $s->getPosition(), $job->getSteps()?->getElements() ?? []);
            $before = array_column($plan['before'], null, 'id');

            $create = [];
            $update = [];
            $old = [];
            $new = [];
            $ids = ['changed' => [], 'added' => [], 'dropped' => []];
            $flags = ['station' => false, 'settings' => false, 'instruction' => $plan['instructionChanged']];
            $moved = [];
            foreach ($plan['items'] as $index => $item) {
                $change = $plan['changes'][$item['id'] ?? $item['ref']] ?? null;
                foreach ($item['settings'] as &$setting) {
                    unset($setting['deviation']);
                    if (isset($plan['deviations']['marks'][$index][$setting['key']])) {
                        $setting['deviation'] = $plan['deviations']['marks'][$index][$setting['key']];
                    }
                }
                unset($setting);
                $manual = $item['manual'] === [] ? null : $item['manual'];
                $was = $item['id'] !== null ? $before[$item['id']] : null;
                if ($was === null) {
                    $id = Uuid::randomHex();
                    $create[] = [
                        'id' => $id, 'jobId' => $job->getId(), 'stationId' => $item['stationId'], 'processId' => $item['processId'], 'settings' => $item['settings'],
                        'machine' => $item['machine'], 'position' => $index + 1, 'status' => StepStatus::WAITING, 'originType' => StepOrigin::MANUAL,
                        'instruction' => $item['instruction'], 'manual' => $manual,
                    ];
                    $ids['added'][] = $id;
                } else {
                    $id = $item['id'];
                    $fields = [];
                    if (($positions[$id] ?? null) !== $index + 1) {
                        $fields['position'] = $index + 1;
                    }
                    if ($item['settings'] !== $was['settings']) {
                        $fields['settings'] = $item['settings'];
                    }
                    if ($change !== null) {
                        $fields += ['stationId' => $item['stationId'], 'machine' => $item['machine'], 'instruction' => $item['instruction'], 'manual' => $manual];
                        if ($change['dropped']) {
                            $fields += ['status' => StepStatus::SKIPPED, 'readyAt' => null, 'skipReason' => $reason ?? ($german ? 'Im Produktionsweg weggelassen' : 'Omitted in the production route')];
                            $ids['dropped'][] = $id;
                        } elseif ($change['restored']) {
                            $fields += ['status' => StepStatus::WAITING, 'readyAt' => null, 'skipReason' => null];
                            $ids['added'][] = $id;
                        } else {
                            $ids['changed'][] = $id;
                        }
                    }
                    if ($fields !== []) {
                        $update[] = ['id' => $id] + $fields;
                    }
                }
                $isMoved = $item['id'] !== null && \in_array($item['id'], $plan['movedIds'], true);
                if ($change !== null || $isMoved) {
                    $flags['station'] = $flags['station'] || ($change['station'] ?? false);
                    $flags['settings'] = $flags['settings'] || ($change['settings'] ?? []) !== [];
                    $flags['instruction'] = $flags['instruction'] || ($change['instruction'] ?? false);
                    if ($isMoved) {
                        $moved[] = $item['id'];
                    }
                    [$o, $n] = $this->logStep($id, $item, $was, $change, $isMoved, $index + 1, $positions[$id] ?? null, $data);
                    $old[] = $o;
                    $new[] = $n;
                }
            }
            if ($update !== []) {
                $this->ldOpusJobStepRepository->update($update, $context);
            }
            if ($create !== []) {
                $this->ldOpusJobStepRepository->create($create, $context);
            }

            // Abweichungen: Name und Zeit einer unveränderten Meldung bleiben
            $known = array_column($job->getOrderDeviations(), null, 'key');
            $items = array_map(static function (array $d) use ($known): array {
                $k = $known[$d['key']] ?? null;

                return $k !== null && $k['ordered'] == $d['ordered'] && $k['changed'] == $d['changed'] ? $k : $d;
            }, $plan['deviations']['items']);
            $cleared = array_values(array_diff(array_map('strval', array_keys($known)), array_column($items, 'key')));
            $deviationChanged = $cleared !== [] || array_filter($items, static fn (array $d) => ($known[$d['key']] ?? null) !== $d) !== [];

            $fields = [];
            if ($plan['instructionChanged']) {
                $fields['instruction'] = $plan['instruction'];
            }
            if ($deviationChanged) {
                $fields['orderDeviations'] = $items === [] ? null : $items;
            }
            if ($fields !== []) {
                $this->ldOpusJobRepository->update([['id' => $job->getId()] + $fields], $context);
            }
            $this->stepService->bump($job);

            $oldValue = ['steps' => $old];
            $newValue = ['steps' => $new];
            if ($plan['instructionChanged']) {
                $oldValue = ['instruction' => $job->getInstruction()['text'] ?? null] + $oldValue;
                $newValue = ['instruction' => $plan['instruction']['text'] ?? null] + $newValue;
            }
            if ($items !== []) {
                $newValue['orderDeviations'] = $items;
            }
            $confirmed = array_values(array_filter($plan['warnings'], static fn (array $w) => $w['confirm'] && !\in_array($w['key'], array_column($plan['warningsBefore'] ?? [], 'key'), true)));
            if ($confirmed !== []) {
                $newValue['warnings'] = array_values(array_unique(array_column($confirmed, 'message'))); // gleicher Satz an mehreren Schritten: einmal
            }
            $this->stepService->logStation($job, null, null, null, 'route.changed', $oldValue, $newValue, $reason, $actor, $now, $context);

            $fresh = $this->jobReader->load($job->getId(), $context);
            if ($fresh === null) {
                return [];
            }
            $freshSorted = StepFlow::sorted($fresh->getSteps() ?? []);
            $readySteps = $this->stepService->refreshReady($ready, $freshSorted, $now, $context);
            $readyIds = array_map(static fn ($s) => $s->getId(), $readySteps);
            $readyNow = StepFlow::readiness($freshSorted);
            foreach ($freshSorted as $step) {
                // dran und an einer anderen Maschine: dort melden (wie step/{id}/station, 0.7)
                if ($step->getStatus() === StepStatus::WAITING && ($readyNow[$step->getId()] ?? false) && !\in_array($step->getId(), $readyIds, true)
                    && ($plan['changes'][$step->getId()]['station'] ?? false)) {
                    $readySteps[] = $step;
                }
            }
            $later = $now->modify('+1 millisecond');
            $finished = $this->stepService->updateJobStatus($fresh, $freshSorted, $actor, $later, $context) === JobStatus::DONE;

            $events = [$this->stepService->event(OpusStepEvent::ROUTE_CHANGED, $fresh, null, $context, $actor, $now, ['route' => [
                'changedStepIds' => array_values(array_unique([...$ids['changed'], ...array_diff($moved, $ids['added'], $ids['dropped'])])),
                'addedStepIds' => $ids['added'],
                'droppedStepIds' => $ids['dropped'],
                'stationChanged' => $flags['station'],
                'settingsChanged' => $flags['settings'],
                'orderChanged' => $plan['orderChanged'],
                'instructionChanged' => $flags['instruction'],
                'orderDeviation' => $items !== [],
                'revision' => $fresh->getRevision(),
            ]])];
            if ($deviationChanged) {
                $events[] = $this->stepService->event(OpusStepEvent::DEVIATION_CHANGED, $fresh, null, $context, $actor, $now, [
                    'deviation' => ['items' => $items, 'clearedKeys' => $cleared, 'revision' => $fresh->getRevision()],
                ]);
            }
            if ($finished) {
                $events[] = $this->stepService->event(OpusStepEvent::JOB_FINISHED, $fresh, null, $context, $actor, $later);
            }

            return [...$events, ...$this->stepService->readyEvents($readySteps, $fresh, $actor, $now, $context)];
        });
    }

    /**
     * Alt/neu eines Schritts fürs Protokoll, nur was sich geändert hat (Namen von heute als Schnappschuss).
     *
     * @param array<string, mixed>      $item
     * @param array<string, mixed>|null $was
     * @param array<string, mixed>|null $change
     * @param array<string, mixed>      $data
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function logStep(string $id, array $item, ?array $was, ?array $change, bool $moved, int $position, ?int $oldPosition, array $data): array
    {
        $base = ['stepId' => $id, 'process' => RoutePlanner::itemName($item, $data, true)];
        $old = $base;
        $new = $base;
        $station = static fn (?string $sid): ?string => $sid !== null ? (string) ($data['stations'][$sid]['name'] ?? '') : null;
        if (($change['station'] ?? false) || ($change['added'] ?? false)) {
            $old['station'] = $station($was['stationId'] ?? null);
            $new['station'] = $station($item['stationId']);
        }
        if (($change['settings'] ?? []) !== [] || (($change['added'] ?? false) && $item['settings'] !== [])) {
            $label = static function (array $settings, array $keys) use ($data): array {
                $values = array_column($settings, 'value', 'key');
                $result = [];
                foreach ($keys as $key) {
                    $type = $data['settingTypes'][$key] ?? null;
                    $result[SettingCatalog::label($type, (string) $key, true)] = \array_key_exists($key, $values) ? SettingCatalog::valueLabel($type, $values[$key], true) : null;
                }

                return $result;
            };
            $keys = $change['added'] ? array_column($item['settings'], 'key') : $change['settings'];
            $old['settings'] = $label($was['settings'] ?? [], $keys);
            $new['settings'] = $label($item['settings'], $keys);
        }
        if ($change['instruction'] ?? false) {
            $old['instruction'] = $was['instruction']['text'] ?? null;
            $new['instruction'] = $item['instruction']['text'] ?? null;
        }
        if (($change['dropped'] ?? false) || ($change['restored'] ?? false)) {
            $old['dropped'] = !$change['dropped'];
            $new['dropped'] = $change['dropped'];
        }
        if ($moved || ($change['added'] ?? false)) {
            $old['position'] = $oldPosition;
            $new['position'] = $position;
        }

        return [$old, $new];
    }

    // ---- Ausgabe ----------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed>      $plan
     * @param array{level: string, stationName: ?string, reason: ?string} $access
     * @param array<string, mixed>|null $gang
     * @param list<OpusJobEntity>       $others
     * @param array<string, mixed>      $data
     *
     * @return array<string, mixed>
     */
    private function format(array $plan, array $access, ?array $gang, array $others, array $data, bool $german): array
    {
        $this->briefs = null;
        /** @var OpusJobEntity $job */
        $job = $plan['job'];
        $counts = $access['level'] !== RouteLevel::VIEW
            ? $this->stationReader->counts(array_keys(array_filter($data['stations'], static fn (array $s) => $s['active']))) : [];

        $steps = [];
        foreach ($plan['items'] as $index => $item) {
            $allowed = RoutePlanner::allowedChanges($item, $access['level']);
            $process = $data['processes'][$item['processId'] ?? ''] ?? null;
            $steps[] = [
                'id' => $item['id'],
                'ref' => $item['ref'],
                'state' => $item['state'],
                'status' => $item['status'],
                'process' => $process !== null ? ['id' => $process['id'], 'label' => RoutingEngine::processLabel($process, $german)] : null,
                'station' => $this->brief($item['stationId']),
                'origin' => $item['origin']['type'],
                'fields' => $this->fields($item, $plan['suggestion'], $plan['deviations']['marks'][$index] ?? [], $data, $german),
                'instruction' => $item['instruction'],
                'note' => $item['note'],
                'machines' => \in_array('station', $allowed, true) ? $this->machines($item, $plan['suggestion'], $data, $counts, $german) : [],
                'allowedChanges' => $allowed,
                'lockedReason' => $access['level'] === RouteLevel::VIEW ? null : RoutePlanner::lockedReason($item, $german),
                'shared' => $item['shared'],
            ];
        }

        $addable = [];
        if ($access['level'] === RouteLevel::FULL) {
            $openShipping = array_filter($plan['items'], static fn (array $i) => $i['shipping'] && RoutePlanner::open($i)) !== [];
            foreach ($data['processes'] as $pid => $process) {
                if (!$process['active'] || isset($data['dataCheckProcesses'][$pid]) || ($pid === $data['shippingProcess'] && $openShipping)) {
                    continue; // lässt sich nicht hinzufügen (RoutePlanner::apply)
                }
                $stub = ['processId' => $pid, 'stationId' => null, 'settings' => []];
                $addable[] = [
                    'process' => ['id' => $pid, 'label' => RoutingEngine::processLabel($process, $german)],
                    'fields' => $this->fields($stub, $plan['suggestion'], [], $data, $german),
                    'machines' => $this->machines($stub, $plan['suggestion'], $data, $counts, $german),
                ];
            }
        }
        $suggestion = $this->planner->suggestionWrite($plan['items'], $plan['suggestion'], $data);
        $enough = $access['level'] === RouteLevel::FULL || ($access['level'] === RouteLevel::OPEN_STEPS && !$suggestion['structural']);

        return [
            'job' => ['id' => $job->getId(), 'jobNumber' => $job->getJobNumber(), 'status' => $job->getStatus(), 'revision' => $job->getRevision()],
            'access' => $access,
            'instruction' => $plan['instruction'],
            'steps' => $steps,
            'addable' => $addable,
            'suggestion' => ['matches' => $suggestion['matches'], 'steps' => $enough ? array_map(
                // leere Einstellungen als Objekt, nicht als Liste
                static fn (array $s) => isset($s['settings']) ? ['settings' => (object) $s['settings']] + $s : $s, $suggestion['steps']) : []],
            'gang' => $gang === null ? null : [
                'id' => $gang['gangId'], 'number' => $gang['number'], 'revision' => $gang['revision'],
                'jobs' => array_map(self::jobRef(...), $others),
            ],
            'warnings' => $plan['warnings'],
        ];
    }

    /**
     * @return array{id: string, jobNumber: string, label: ?string}
     */
    public static function jobRef(OpusJobEntity $job): array
    {
        return ['id' => $job->getId(), 'jobNumber' => $job->getJobNumber(), 'label' => $job->getLabel()];
    }

    /**
     * Felder des Schritts: die am Prozess gewählten Einstellungsarten in ihrer Reihenfolge, dazu gesetzte Werte außerhalb.
     *
     * @param array<string, mixed>                                                    $item
     * @param array<string, mixed>                                                    $suggestion
     * @param array<string, array{ordered: mixed, orderedLabel: array<string, string>}> $marks
     * @param array<string, mixed>                                                    $data
     *
     * @return list<array<string, mixed>>
     */
    private function fields(array $item, array $suggestion, array $marks, array $data, bool $german): array
    {
        $set = array_column($item['settings'], null, 'key');
        $suggested = array_column($suggestion['byProcess'][$item['processId'] ?? '']['settings'] ?? [], 'value', 'key');
        $formatted = array_column($this->jobReader->stepSettings($item['settings'], $german), null, 'key');
        $keys = array_values(array_unique([
            ...array_filter($data['fields'][$item['processId'] ?? ''] ?? [], static fn (string $k) => isset($set[$k]) || ($data['settingTypes'][$k]['active'] ?? false)),
            ...array_map('strval', array_keys($set)),
        ]));
        $result = [];
        foreach ($keys as $key) {
            $type = $data['settingTypes'][$key] ?? null;
            $value = $set[$key]['value'] ?? null;
            $result[] = [
                'key' => $key,
                'label' => SettingCatalog::label($type, $key, $german),
                'kind' => $type['kind'] ?? 'text',
                'options' => ($type['kind'] ?? null) === 'select' ? array_values(array_map(static fn (array $o) => [
                    'key' => $o['key'],
                    'name' => ['de-DE' => $o['name'], 'en-GB' => $o['nameEn']],
                    'label' => !$german && $o['nameEn'] !== null ? $o['nameEn'] : $o['name'],
                    'active' => $o['active'],
                ], array_filter($type['options'], static fn (array $o) => $o['active'] || $o['key'] === $value))) : [],
                'unit' => ($type['kind'] ?? null) === 'number' ? $type['unit'] : null,
                'helpText' => $type === null ? null : (!$german && $type['helpEn'] !== null ? $type['helpEn'] : $type['help']),
                'value' => $value,
                'valueLabel' => $formatted[$key]['valueLabel'] ?? null,
                'origin' => $formatted[$key]['origin'] ?? null,
                'suggestion' => $suggested[$key] ?? null,
                'deviation' => isset($marks[$key]) ? ['ordered' => $marks[$key]['ordered'], 'orderedLabel' => $marks[$key]['orderedLabel'][$german ? 'de-DE' : 'en-GB']] : null,
            ];
        }

        return $result;
    }

    // ---- Laden und Prüfen -------------------------------------------------------------------------------------------

    private function load(string $jobId, Context $context, bool $german): OpusJobEntity
    {
        $job = Uuid::isValid($jobId) ? $this->jobReader->load(strtolower($jobId), $context) : null;
        if ($job === null) {
            throw OpusException::jobNotFound($jobId, $german);
        }

        return $job;
    }

    /**
     * Offene Sammelform des Jobs und ihre anderen aktiven Mitglieder.
     *
     * @return array{0: array<string, mixed>|null, 1: list<OpusJobEntity>}
     */
    private function gang(OpusJobEntity $job, Context $context): array
    {
        $gang = $this->gangReader->activeForJobs([$job->getId()])[$job->getId()] ?? null;
        if ($gang === null) {
            return [null, []];
        }
        $others = [];
        foreach ($this->gangReader->memberRows($gang['gangId']) as $row) {
            if ($row['left_at'] === null && $row['job_id'] !== $job->getId()) {
                $other = $this->jobReader->load($row['job_id'], $context);
                if ($other !== null && $other->getStatus() !== JobStatus::CANCELLED) {
                    $others[] = $other;
                }
            }
        }

        return [$gang, $others];
    }

    private function assertWritable(OpusJobEntity $job, int $expectedRevision, Actor $actor, Context $context): void
    {
        if ($job->getStatus() === JobStatus::CANCELLED) {
            throw OpusException::jobCancelled($job->getJobNumber(), '', JobStatus::CANCELLED, $this->jobReader->format($job, $context), $actor->german);
        }
        $this->stepService->assertRevision($job, $expectedRevision, $actor, $context);
    }

    /**
     * @return array{level: string, stationName: ?string, reason: ?string}
     */
    private function writeAccess(OpusJobEntity $job, Context $context, bool $german): array
    {
        $access = $this->routeAccess->access($job, $context, $german);
        if (!RouteLevel::atLeast($access['level'], RouteLevel::OPEN_STEPS)) {
            throw OpusException::routeNotAllowed($job->getId(), null, $access, (string) $access['reason'], $german);
        }

        return $access;
    }

    /**
     * Body von Speichern und Vorschau prüfen (Form; ob es zum Job passt, prüft RoutePlanner).
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function input(array $body, bool $german): array
    {
        $errors = [];
        $error = static function (string $path, string $de, string $en) use (&$errors, $german): void {
            $errors[] = ['path' => $path, 'message' => $german ? $de : $en];
        };
        $text = static function (array $from, string $key, string $path) use ($error): ?string {
            $value = $from[$key] ?? null;
            if ($value === null) {
                return null;
            }
            if (!\is_string($value) || mb_strlen(trim($value)) > RoutePlanner::TEXT_LENGTH) {
                $error($path, 'Bitte Text mit höchstens 1000 Zeichen eingeben.', 'Please enter text of at most 1000 characters.');

                return null;
            }

            return trim($value) !== '' ? trim($value) : null;
        };
        $revision = static function (mixed $value, string $path) use ($error): int {
            if (!\is_int($value) || $value < 0) {
                $error($path, 'Stand fehlt. Bitte die Seite neu laden.', 'Revision is missing. Please reload the page.');

                return 0;
            }

            return $value;
        };
        $unknown = static function (array $from, array $known, string $prefix) use ($error): void {
            foreach (array_diff(array_map('strval', array_keys($from)), $known) as $key) {
                $error($prefix . $key, 'Dieses Feld gibt es nicht.', 'This field does not exist.');
            }
        };

        $unknown($body, ['expectedRevision', 'instruction', 'steps', 'reason', 'confirmedWarnings', 'gang'], '');
        $result = [
            'expectedRevision' => $revision($body['expectedRevision'] ?? null, 'expectedRevision'),
            'hasInstruction' => \array_key_exists('instruction', $body),
            'instruction' => $text($body, 'instruction', 'instruction'),
            'reason' => $text($body, 'reason', 'reason'),
            'confirmed' => [],
            'scope' => null,
            'gangRevision' => null,
            'steps' => null,
        ];
        $confirmed = $body['confirmedWarnings'] ?? [];
        if (!\is_array($confirmed) || array_filter($confirmed, static fn ($k) => !\is_string($k)) !== []) {
            $error('confirmedWarnings', 'Bestätigungen sind ungültig.', 'Confirmations are not valid.');
        } else {
            $result['confirmed'] = array_values($confirmed);
        }
        if (isset($body['gang'])) {
            $gang = \is_array($body['gang']) ? $body['gang'] : [];
            if (!\in_array($gang['scope'] ?? null, ['gang', 'leave'], true)) {
                $error('gang/scope', 'Bitte wählen: für alle ändern oder den Auftrag vorher lösen.', 'Please choose: change for all or take the work order out first.');
            }
            $result['scope'] = $gang['scope'] ?? null;
            $result['gangRevision'] = $revision($gang['expectedRevision'] ?? null, 'gang/expectedRevision');
        }

        if (\array_key_exists('steps', $body)) {
            $steps = $body['steps'];
            if (!\is_array($steps) || !array_is_list($steps) || $steps === [] || \count($steps) > self::MAX_STEPS) {
                $error('steps', \sprintf('Bitte 1 bis %d Schritte angeben.', self::MAX_STEPS), \sprintf('Please give 1 to %d steps.', self::MAX_STEPS));
                $steps = [];
            }
            $refs = [];
            $result['steps'] = [];
            foreach ($steps as $i => $step) {
                $path = 'steps/' . $i;
                if (!\is_array($step) || isset($step['id']) === isset($step['ref'])) {
                    $error($path, 'Schritt braucht entweder id oder ref mit processId.', 'A step needs either id or ref with processId.');
                    continue;
                }
                $unknown($step, ['id', 'ref', 'processId', 'stationId', 'settings', 'instruction', 'drop'], $path . '/');
                $write = ['settings' => [], 'drop' => false];
                if (isset($step['id'])) {
                    if (!\is_string($step['id']) || !Uuid::isValid(strtolower($step['id'])) || isset($step['processId'])) {
                        $error($path . '/id', 'Diesen Schritt gibt es nicht.', 'This step does not exist.');
                        continue;
                    }
                    $write['id'] = strtolower($step['id']);
                } else {
                    if (!\is_string($step['ref']) || $step['ref'] === '' || mb_strlen($step['ref']) > 32 || isset($refs[$step['ref']]) || Uuid::isValid($step['ref'])) {
                        $error($path . '/ref', 'Kennung fehlt, ist zu lang oder doppelt.', 'Reference is missing, too long or used twice.');
                        continue;
                    }
                    if (!\is_string($step['processId'] ?? null) || !Uuid::isValid(strtolower($step['processId']))) {
                        $error($path . '/processId', 'Bitte einen Arbeitsgang wählen.', 'Please choose an operation.');
                        continue;
                    }
                    $refs[$step['ref']] = true;
                    $write += ['ref' => $step['ref'], 'processId' => strtolower($step['processId'])];
                }
                if (\array_key_exists('stationId', $step)) {
                    if ($step['stationId'] !== null && (!\is_string($step['stationId']) || !Uuid::isValid(strtolower($step['stationId'])))) {
                        $error($path . '/stationId', 'Diese Station gibt es nicht.', 'This station does not exist.');
                    } else {
                        $write['station'] = $step['stationId'] === null ? 'auto' : strtolower($step['stationId']);
                    }
                }
                $settings = $step['settings'] ?? [];
                if (!\is_array($settings) || \count($settings) > 50 || ($settings !== [] && array_is_list($settings)) || array_filter($settings, static fn ($v) => $v !== null && !\is_scalar($v)) !== []) {
                    $error($path . '/settings', 'Einstellungen sind ungültig.', 'Settings are not valid.');
                } else {
                    $write['settings'] = $settings;
                }
                if (\array_key_exists('instruction', $step)) {
                    $write['instruction'] = $text($step, 'instruction', $path . '/instruction');
                }
                if (isset($step['drop']) && !\is_bool($step['drop'])) {
                    $error($path . '/drop', 'Bitte ja oder nein.', 'Please give yes or no.');
                } else {
                    $write['drop'] = $step['drop'] ?? false;
                }
                $result['steps'][] = $write;
            }
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        return $result;
    }
}
