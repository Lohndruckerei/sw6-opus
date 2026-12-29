<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\RerouteReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Core\Content\Station\StatusMark;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\MachineChooser;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Statuswechsel der Arbeitsschritte mit Protokoll (Vertrag 0.1: Start, Fertig, Weiterschalten;
 * 0.3: Problem melden, freigeben, überspringen, hinzufügen, verschieben; 0.8: umleiten).
 *
 * - Jede Aktion läuft unter einer Sperre auf den Job. start/finish/block/unblock/skip prüfen den erwarteten Status
 *   (sonst 409 mit aktueller Akte), add/move den Stand der Route (revision, sonst 409 OPUS__JOB_CHANGED).
 * - revision steigt bei jeder Schrittänderung, auch durch Integrationen (Proba) und die Automatik.
 * - Fest sind alle Schritte, die nicht mehr warten (done, skipped, in_progress, blocked); add/move nur dahinter.
 * - „Fertig“ und „Überspringen“ schalten weiter: der nächste Schritt ist dran (readyAt). Letzter Schritt → Job done,
 *   Protokoll job.finished, Ereignis opus.job.finished.
 * - Rechte (ld_opus.worker/planner) prüft der Controller; geschrieben wird im System-Scope, protokolliert der echte Benutzer.
 */
class StepService
{
    private const NOTE_LENGTH = 1000;

    /**
     * @param EntityRepository<OpusJobStepCollection> $ldOpusJobStepRepository
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     * @param EntityRepository<OpusLogCollection> $ldOpusLogRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusJobStepRepository,
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly EntityRepository $ldOpusLogRepository,
        private readonly JobReader $jobReader,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly StationAccess $stationAccess,
        private readonly RoutingEngine $routingEngine,
        private readonly MachineChooser $machineChooser,
        private readonly ChecklistResolver $checklistResolver,
        private readonly StepEventBuilder $eventBuilder,
    ) {
    }

    /**
     * „Start“: waiting (und dran) → in_progress.
     *
     * @return array<string, mixed> neue Akte (admin-job.schema.json)
     */
    public function start(string $stepId, string $expectedStatus, Context $context, ?string $expectedConfiguration = null): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $expectedConfiguration, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING], $actor, $context);
            $this->assertReady($job, $step, $sorted, $actor, $context);
            $this->assertMachine($job, $step, $actor, $context);
            $this->assertConfiguration($job, $step, $expectedConfiguration, $actor, $context);

            $now = $this->jobNow($job);
            $this->ldOpusJobStepRepository->update([[
                'id' => $step->getId(),
                'status' => StepStatus::IN_PROGRESS,
                'startedAt' => $now,
                ...$this->actorFields('startedBy', $actor),
                ...$this->statusFields($step, $step->getStation()?->getStatusOnStart(), $now),
            ]], $context);
            $this->log($job, $step, 'step.started', ['status' => StepStatus::WAITING], ['status' => StepStatus::IN_PROGRESS], null, $actor, $now, $context);

            $productionStarted = StepFlow::productionStartedAt($sorted) !== null;
            $step->setStatus(StepStatus::IN_PROGRESS);
            $step->setStartedAt($now);
            $this->updateJobStatus($job, $sorted, $actor, $now, $context);
            $this->bump($job);

            $events = [$this->event(OpusStepEvent::STEP_STARTED, $job, $step, $context, $actor, $now)];
            if (!$productionStarted && StepFlow::productionStartedAt($sorted) !== null) {
                $events[] = $this->event(OpusStepEvent::JOB_STARTED, $job, $step, $context, $actor, $now);
            }

            return $events;
        });

        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * „Fertig“: in_progress → done, oder direkt aus waiting (dann Start und Ende mit derselben Zeit).
     * 0.11: mit Prüfliste nur, wenn alle Punkte abgehakt sind (bei Pflicht, sonst 422 OPUS__CHECKLIST_INCOMPLETE).
     *
     * @param list<mixed>|null $checklist stepFinish.checklist [{key, ok: true}]
     *
     * @return array<string, mixed> neue Akte (admin-job.schema.json)
     */
    public function finish(string $stepId, string $expectedStatus, ?string $note, Context $context, ?array $checklist = null, ?string $expectedConfiguration = null): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);
        $note = self::clean($note);

        $done = false;
        $jobId = $this->runFinish($stepId, $expectedStatus, $note, $note, $actor, $context, $done, $checklist, $expectedConfiguration);

        return $this->jobReader->job($jobId, $context);
    }

    /**
     * „Fertig“ durch eine Integration (z. B. Proba erledigt die Datenprüfung, Q32): ohne erwarteten Status und ohne
     * „dran“-Prüfung, der Grund steht nur im Protokoll (kein Hinweis an den nächsten Schritt).
     * Schon erledigte oder übersprungene Schritte bleiben unverändert. Liegt der Schritt hinter einem offenen Schritt
     * (z. B. Datenprüfung hinter RIP), wird er trotzdem erledigt; der Grund im Protokoll bekommt eine Warnung.
     *
     * @return bool true, wenn der Schritt dadurch erledigt wurde
     */
    public function finishByIntegration(string $stepId, Actor $actor, ?string $reason, Context $context): bool
    {
        $done = false;
        $this->runFinish($stepId, null, null, $reason, $actor, $context, $done);

        return $done;
    }

    /**
     * „Problem melden“ (0.3): laufender Schritt oder wartender, der dran ist → blocked mit Grund-Code.
     *
     * @return array<string, mixed> neue Akte
     */
    public function block(string $stepId, string $expectedStatus, string $reasonCode, ?string $note, Context $context, ?array $checkKeys = null, bool $holdJob = true, ?string $workspaceId = null): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);
        $note = self::clean($note);
        $errors = [];
        if (!\in_array($reasonCode, BlockReason::MANUAL, true)) {
            $errors[] = ['path' => 'reasonCode', 'message' => $actor->german ? 'Grund wählen: Datenfehler, Material fehlt, Fehldruck, Maschine defekt oder Sonstiges.' : 'Choose a reason: data error, material missing, misprint, machine defect or other.'];
        }
        if ($reasonCode === BlockReason::OTHER && $note === null) {
            $errors[] = ['path' => 'note', 'message' => $actor->german ? 'Bei „Sonstiges“ bitte kurz beschreiben, was los ist.' : 'For “other”, please describe briefly what is wrong.'];
        }
        // 0.11: checkKeys nur und Pflicht bei check_failed
        if ($reasonCode === BlockReason::CHECK_FAILED && ($checkKeys === null || $checkKeys === [])) {
            $errors[] = ['path' => 'checkKeys', 'message' => $actor->german ? 'Bitte die abweichenden Punkte der Prüfliste wählen.' : 'Please choose the checklist items that differ.'];
        } elseif ($reasonCode !== BlockReason::CHECK_FAILED && $checkKeys !== null) {
            $errors[] = ['path' => 'checkKeys', 'message' => $actor->german ? 'Nur bei „Abweichung in der Prüfung“.' : 'Only for “check failed”.'];
        } elseif ($checkKeys !== null) {
            foreach (array_values($checkKeys) as $i => $key) {
                if (!\is_string($key) || $key === '' || mb_strlen($key) > 40 || \count(array_keys($checkKeys, $key, true)) > 1) {
                    $errors[] = ['path' => 'checkKeys/' . $i, 'message' => $actor->german ? 'Punkt der Prüfliste (jeden nur einmal).' : 'Checklist item (each only once).'];
                }
            }
        }
        if ($note !== null && mb_strlen($note) > self::NOTE_LENGTH) {
            $errors[] = ['path' => 'note', 'message' => $actor->german ? 'Hinweis: höchstens 1000 Zeichen.' : 'Note: at most 1000 characters.'];
        }
        if ($workspaceId !== null && preg_match('/^[0-9a-f]{32}$/', $workspaceId) !== 1) {
            $errors[] = ['path' => 'workspaceId', 'message' => $actor->german ? 'Arbeitsplatz unbekannt.' : 'Unknown workspace.'];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        // 0.18 (S-OP-3 c): nur melden, der Schritt bleibt, wie er ist
        if (!$holdJob) {
            return $this->reportOnly($stepId, $expectedStatus, $reasonCode, $note, $checkKeys, $workspaceId, $actor, $context);
        }

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $reasonCode, $note, $checkKeys, $workspaceId, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING, StepStatus::IN_PROGRESS], $actor, $context);
            if ($step->getStatus() === StepStatus::WAITING) {
                $this->assertReady($job, $step, $sorted, $actor, $context);
            }
            $this->assertMachine($job, $step, $actor, $context);

            $text = BlockReason::text($reasonCode, $note, $actor->german);
            $failed = null;
            if ($reasonCode === BlockReason::CHECK_FAILED) {
                [$text, $failed] = $this->checkFailed($job, $step, $sorted, array_values($checkKeys ?? []), $note, $actor);
            }
            $events = $this->applyBlock($job, $step, $sorted, $reasonCode, $text, $note, $actor, $context, $failed);
            // 0.6: nur „Problem melden“ (nicht Datentausch, nicht Abbruch) – darauf hört die Flow-Vorlage für den Kundenservice
            $events[] = $this->event(OpusStepEvent::STEP_PROBLEM_REPORTED, $job, $step, $context, $actor, $events[0]->getOccurredAt(), [
                'holdJob' => true, 'text' => $step->getBlockReason(), 'workspaceId' => $workspaceId,
            ]);

            return $events;
        });
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * 0.18: „Problem melden“ ohne Anhalten (holdJob false): Protokoll step.problem_reported, nur opus.step.problem_reported.
     * Erlaubt an wartenden (dran), laufenden und angehaltenen Schritten.
     *
     * @param list<mixed>|null $checkKeys
     *
     * @return array<string, mixed> neue Akte
     */
    private function reportOnly(string $stepId, string $expectedStatus, string $reasonCode, ?string $note, ?array $checkKeys, ?string $workspaceId, Actor $actor, Context $context): array
    {
        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $reasonCode, $note, $checkKeys, $workspaceId, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED], $actor, $context);
            if ($step->getStatus() === StepStatus::WAITING) {
                $this->assertReady($job, $step, $sorted, $actor, $context);
            }
            $text = BlockReason::text($reasonCode, $note, $actor->german);
            if ($reasonCode === BlockReason::CHECK_FAILED) {
                [$text] = $this->checkFailed($job, $step, $sorted, array_values($checkKeys ?? []), $note, $actor);
            }
            $text = mb_substr($text, 0, self::NOTE_LENGTH);
            $now = $this->jobNow($job);
            $this->log($job, $step, 'step.problem_reported', null, ['reasonCode' => $reasonCode, 'holdJob' => false, 'workspaceId' => $workspaceId], $text, $actor, $now, $context);

            return [$this->event(OpusStepEvent::STEP_PROBLEM_REPORTED, $job, $step, $context, $actor, $now, [
                'blockReason' => $text, 'blockReasonCode' => $reasonCode, 'holdJob' => false, 'text' => $text, 'workspaceId' => $workspaceId,
            ])];
        });
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * Problem gelöst (0.3): blocked → Status vor dem Anhalten. Nicht bei Datentausch (409 OPUS__STEP_BLOCKED_BY_EXCHANGE).
     *
     * @return array<string, mixed> neue Akte
     */
    public function unblock(string $stepId, string $expectedStatus, ?string $note, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);
        $note = self::clean($note);

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $note, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::BLOCKED], $actor, $context);
            if ($step->getBlockReasonCode() === BlockReason::EXCHANGE) {
                throw OpusException::stepBlockedByExchange($step->getId(), $step->getStation()?->getName() ?? '', $job->getJobNumber(), $this->jobReader->format($job, $context), $actor->german);
            }
            if ($step->getBlockReasonCode() === BlockReason::ORDO_HOLD) {
                throw OpusException::stepBlockedByOrdo($step->getId(), $step->getStation()?->getName() ?? '', $job->getJobNumber(), $this->jobReader->format($job, $context), $actor->german);
            }

            return $this->applyUnblock($job, $step, $sorted, $note, $actor, $context);
        });
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * Überspringen (0.3): nur waiting; der nächste Schritt ist ggf. dran, letzter offener → Job done.
     *
     * @return array<string, mixed> neue Akte
     */
    public function skip(string $stepId, string $expectedStatus, string $reason, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $reason = self::clean($reason);
        if ($reason === null || mb_strlen($reason) > self::NOTE_LENGTH) {
            throw OpusException::validationFailed([['path' => 'reason', 'message' => $actor->german ? 'Grund angeben (bis 1000 Zeichen), z. B. „Kunde holt ungeschnitten ab“.' : 'Enter a reason (up to 1000 characters).']], $actor->german);
        }

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $reason, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING], $actor, $context);
            $before = StepFlow::readiness($sorted);
            $now = $this->jobNow($job);
            $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'status' => StepStatus::SKIPPED, 'skipReason' => $reason]], $context);
            $step->setStatus(StepStatus::SKIPPED);
            $step->setSkipReason($reason);
            $this->log($job, $step, 'step.skipped', ['status' => StepStatus::WAITING], ['status' => StepStatus::SKIPPED], $reason, $actor, $now, $context);
            $ready = $this->refreshReady($before, $sorted, $now, $context);
            $this->bump($job);

            $events = [$this->event(OpusStepEvent::STEP_SKIPPED, $job, $step, $context, $actor, $now)];
            if ($this->updateJobStatus($job, $sorted, $actor, $now->modify('+1 millisecond'), $context) === JobStatus::DONE) {
                $events[] = $this->event(OpusStepEvent::JOB_FINISHED, $job, null, $context, $actor, $now->modify('+1 millisecond'));
            }

            return [...$events, ...$this->readyEvents($ready, $job, $actor, $now, $context)];
        });
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * Schritt von Hand hinzufügen (0.3, origin manual) an Position (1 …), nur hinter dem letzten festen Schritt.
     *
     * @return array<string, mixed> neue Akte
     */
    public function add(string $jobId, string $stationId, int $position, ?string $note, int $expectedRevision, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $note = self::clean($note);
        if ($note !== null && mb_strlen($note) > self::NOTE_LENGTH) {
            throw OpusException::validationFailed([['path' => 'note', 'message' => $actor->german ? 'Hinweis: höchstens 1000 Zeichen.' : 'Note: at most 1000 characters.']], $actor->german);
        }

        $events = [];
        $this->lockedJob($jobId, $actor, $context, function (OpusJobEntity $job, array $sorted) use ($stationId, $position, $note, $expectedRevision, $actor, $context, &$events): void {
            $this->assertRevision($job, $expectedRevision, $actor, $context);
            if ($job->getStatus() === JobStatus::DONE) {
                throw OpusException::validationFailed([['path' => 'position', 'message' => $actor->german ? 'Der Arbeitsauftrag ist schon fertig, es lassen sich keine Schritte mehr hinzufügen.' : 'The work order is already finished; no more steps can be added.']], $actor->german);
            }
            $station = Uuid::isValid($stationId) ? $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(id)) AS id, name, active, LOWER(HEX(process_id)) AS process_id FROM ld_opus_station WHERE id = :id',
                ['id' => Uuid::fromHexToBytes($stationId)],
            ) : false;
            if ($station === false || !(bool) $station['active']) {
                throw OpusException::validationFailed([['path' => 'stationId', 'message' => $actor->german ? 'Diese Station gibt es nicht oder sie ist inaktiv.' : 'This station does not exist or is inactive.']], $actor->german);
            }
            [$min, $max] = [self::firstFreePosition($sorted), \count($sorted) + 1];
            if ($position < $min || $position > $max) {
                throw OpusException::validationFailed([['path' => 'position', 'message' => self::positionMessage($min, $max, $actor->german)]], $actor->german);
            }

            $before = StepFlow::readiness($sorted);
            $now = $this->jobNow($job);
            $newId = Uuid::randomHex();
            $new = new OpusJobStepEntity();
            $new->setId($newId);
            $new->setStationId($station['id']);
            $new->setStatus(StepStatus::WAITING);
            $new->setNote($note);
            $ordered = $sorted;
            array_splice($ordered, $position - 1, 0, [$new]);

            $this->ldOpusJobStepRepository->create([[
                'id' => $newId, 'jobId' => $job->getId(), 'stationId' => $station['id'], 'processId' => $station['process_id'] ?: null, 'position' => $position,
                'status' => StepStatus::WAITING, 'originType' => StepOrigin::MANUAL, 'note' => $note,
            ]], $context);
            $this->renumber($ordered, [$newId], $context);
            $this->logStation($job, $newId, $station['id'], (string) $station['name'], 'step.added', null, ['position' => $position, 'origin' => StepOrigin::MANUAL], $note, $actor, $now, $context);
            $ready = $this->refreshReady($before, $ordered, $now, $context);
            $this->bump($job);
            if ($ready !== []) {
                // der neue Schritt braucht für das Ereignis seine Station (Name)
                $job = $this->jobReader->load($job->getId(), $context) ?? $job;
                $ready = array_values(array_filter(array_map(static fn (OpusJobStepEntity $s) => $job->getSteps()?->get($s->getId()), $ready)));
            }
            $events = $this->readyEvents($ready, $job, $actor, $now, $context);
        });
        $this->dispatch($events);

        return $this->jobReader->job($jobId, $context);
    }

    /**
     * 0.7: Maschine eines wartenden Schritts wählen oder ändern (Planer, PUT step/{id}/station). Station aktiv und im
     * Prozess des Schritts (sonst 422 path stationId); Fähigkeiten werden nicht erzwungen (Entscheidung 03.12.2026).
     * Einstellungen von Regeln bleiben, Vorgaben werden durch die der neuen Station ersetzt. Protokoll step.station_assigned;
     * ist der Schritt dran, kommt opus.step.ready für die neue Station.
     *
     * @return array<string, mixed> neue Akte
     */
    public function assignStation(string $stepId, string $stationId, int $expectedRevision, ?string $reason, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $reason = self::clean($reason);
        if ($reason !== null && mb_strlen($reason) > self::NOTE_LENGTH) {
            throw OpusException::validationFailed([['path' => 'reason', 'message' => $actor->german ? 'Grund: höchstens 1000 Zeichen.' : 'Reason: at most 1000 characters.']], $actor->german);
        }

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($stationId, $expectedRevision, $reason, $actor, $context): array {
            $this->assertRevision($job, $expectedRevision, $actor, $context);
            if ($step->getStatus() !== StepStatus::WAITING) {
                throw OpusException::validationFailed([['path' => 'stationId', 'message' => $actor->german ? 'Die Maschine lässt sich nur bei wartenden Schritten wählen.' : 'The machine can only be chosen for waiting steps.']], $actor->german);
            }
            $station = Uuid::isValid($stationId) ? $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(id)) AS id, name, short_name, active, LOWER(HEX(process_id)) AS process_id, defaults FROM ld_opus_station WHERE id = :id',
                ['id' => Uuid::fromHexToBytes($stationId)],
            ) : false;
            $processId = $step->getProcessId() ?? $step->getStation()?->getProcessId();
            if ($station === false || !(bool) $station['active'] || ($processId !== null && $station['process_id'] !== $processId)) {
                throw OpusException::validationFailed([['path' => 'stationId', 'message' => $actor->german
                    ? 'Bitte eine aktive Station dieses Arbeitsgangs wählen.'
                    : 'Please choose an active station of this operation.']], $actor->german);
            }
            $old = $step->getStationId();
            if ($old === $station['id']) {
                return [];
            }
            $before = StepFlow::readiness($sorted);
            $now = $this->jobNow($job);
            $settings = array_values(array_filter($step->getSettings(), static fn ($s) => \is_array($s) && (($s['origin']['type'] ?? null) !== 'default')));
            $set = array_column($settings, null, 'key');
            foreach (StationReader::jsonMap($station['defaults']) as $key => $value) {
                if (!isset($set[$key]) && !isset(self::removed($step)[$key])) {
                    $settings[] = ['key' => (string) $key, 'value' => $value, 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]];
                }
            }
            $machine = $step->getMachine();
            if (\is_array($machine)) {
                $machine['assigned'] = ['stationId' => $station['id'], 'by' => $actor->name, 'at' => OpusTime::dateTime($now)];
            }
            $this->ldOpusJobStepRepository->update([[
                'id' => $step->getId(), 'stationId' => $station['id'], 'processId' => $processId ?? ($station['process_id'] ?: null),
                'settings' => $settings, 'machine' => $machine,
            ]], $context);
            $this->logStation($job, $step->getId(), $station['id'], (string) $station['name'], 'step.station_assigned',
                ['stationId' => $old, 'station' => $step->getStation()?->getName()],
                ['stationId' => $station['id'], 'station' => (string) $station['name']], $reason, $actor, $now, $context);
            $this->bump($job);
            if (!($before[$step->getId()] ?? false)) {
                return [];
            }
            // der Schritt ist dran: an der neuen Station melden (Station neu laden für das Ereignis)
            $fresh = $this->jobReader->load($job->getId(), $context);
            $freshStep = $fresh?->getSteps()?->get($step->getId());

            return $fresh !== null && $freshStep !== null ? [$this->event(OpusStepEvent::STEP_READY, $fresh, $freshStep, $context, $actor, $now)] : [];
        });
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * 0.7: Schritt ohne Maschine lässt sich nicht starten, fertig melden oder anhalten.
     */
    private function assertMachine(OpusJobEntity $job, OpusJobStepEntity $step, Actor $actor, Context $context): void
    {
        if ($step->getStationId() !== null) {
            return;
        }

        throw OpusException::stepStationMissing($step->getId(), $step->getStatus(), $step->getProcess()?->label($actor->german) ?? '', $job->getJobNumber(), $this->jobReader->format($job, $context), $actor->german);
    }

    /**
     * Wartenden Schritt verschieben (0.3), nur hinter den letzten festen Schritt.
     *
     * @return array<string, mixed> neue Akte
     */
    public function move(string $stepId, int $position, int $expectedRevision, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($position, $expectedRevision, $actor, $context): array {
            $this->assertRevision($job, $expectedRevision, $actor, $context);
            if ($step->getStatus() !== StepStatus::WAITING) {
                throw OpusException::validationFailed([['path' => 'position', 'message' => $actor->german ? 'Nur wartende Schritte lassen sich verschieben.' : 'Only waiting steps can be moved.']], $actor->german);
            }
            $old = array_search($step, $sorted, true) + 1;
            [$min, $max] = [self::firstFreePosition($sorted), \count($sorted)];
            if ($position < $min || $position > $max) {
                throw OpusException::validationFailed([['path' => 'position', 'message' => self::positionMessage($min, $max, $actor->german)]], $actor->german);
            }
            if ($position === $old) {
                return [];
            }
            $before = StepFlow::readiness($sorted);
            $now = $this->jobNow($job);
            $ordered = array_values(array_filter($sorted, static fn ($s) => $s !== $step));
            array_splice($ordered, $position - 1, 0, [$step]);
            $this->renumber($ordered, [], $context);
            $this->log($job, $step, 'step.moved', ['position' => $old], ['position' => $position], null, $actor, $now, $context);
            $ready = $this->refreshReady($before, $ordered, $now, $context);
            $this->bump($job);

            return $this->readyEvents($ready, $job, $actor, $now, $context);
        });
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * 0.8: Vorschau des Umleitens (POST step/{id}/reroute-preview): was reroute() täte; ändert nichts.
     * Prüft wie reroute() den Ausgangsschritt und das Ziel (409/422), ohne erwarteten Status und Stand der Route.
     *
     * @return array<string, mixed> reroutePlan (admin-job.schema.json)
     */
    public function reroutePreview(string $stepId, string $toStationId, string $followUp, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);
        $this->assertFollowUp($followUp, $actor);

        $result = [];
        $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($toStationId, $followUp, $actor, $context, &$result): array {
            $allowed = [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED];
            $this->assertStatus($job, $step, \in_array($step->getStatus(), $allowed, true) ? $step->getStatus() : StepStatus::WAITING, $allowed, $actor, $context);
            $this->assertRerouteFrom($job, $step, $sorted, $actor, $context);
            $to = $this->rerouteTarget($toStationId, $step, $actor);
            $result = $this->formatPlan($this->plan($job, $step, $sorted, $to, $followUp, $actor->german), $step, $followUp, $actor->german);

            return [];
        });

        return $result;
    }

    /**
     * 0.8: Umleiten bzw. Verschieben (POST step/{id}/reroute, README 0.8 Regeln 1–9) vom Schritt, an dem der Job gerade
     * ist, auf jede aktive Station. Der Ausgangsschritt wird skipped (mit reroute), je nach Fall entstehen neue Schritte
     * (Rücksprung mit Vorschlag, andere Maschine, Station außerhalb der Route) oder wartende Schritte werden übersprungen
     * (nach vorn). Job offRoute, Protokoll step.rerouted/step.added/step.skipped, Ereignisse opus.step.rerouted, dann
     * opus.step.skipped (nur nach vorn), dann opus.step.ready. Kein Abbruch, kein neuer Job (Ordo E28).
     *
     * @return array<string, mixed> neue Akte
     */
    public function reroute(string $stepId, string $expectedStatus, int $expectedRevision, string $toStationId, string $reasonCode, ?string $note, string $followUp, Context $context, ?Actor $as = null): array
    {
        // 0.18: $as = Integration (Ordo, Neustart ab RIP) ohne Zuordnungsprüfung
        $actor = $as ?? $this->actorResolver->resolve($context);
        if ($as === null) {
            $this->stationAccess->assertStep($stepId, $context, $actor->german);
        }
        $note = self::clean($note);
        $german = $actor->german;
        $errors = [];
        if (!\in_array($reasonCode, RerouteReason::ALL, true)) {
            $errors[] = ['path' => 'reasonCode', 'message' => $german ? 'Grund wählen: neu drucken, Daten fehlerhaft, Maschine passt nicht, Fehler beim Verpacken oder Sonstiges.' : 'Choose a reason: reprint, data error, other machine, packing error or other.'];
        }
        if ($reasonCode === RerouteReason::OTHER && $note === null) {
            $errors[] = ['path' => 'note', 'message' => $german ? 'Bei „Sonstiges“ bitte kurz beschreiben, warum verschoben wird.' : 'For “other”, please describe briefly why the work order is moved.'];
        }
        if ($note !== null && mb_strlen($note) > self::NOTE_LENGTH) {
            $errors[] = ['path' => 'note', 'message' => $german ? 'Hinweis: höchstens 1000 Zeichen.' : 'Note: at most 1000 characters.'];
        }
        if (!\in_array($followUp, ['recommended', 'none'], true)) {
            $errors[] = self::followUpError($german);
        }
        if ($errors !== []) {
            // alle Feldfehler zusammen melden, auch ein ungültiges Ziel (Prüfung unter Sperre folgt ohnehin)
            $from = Uuid::isValid($stepId) ? $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(s.station_id)) AS station_id, st.name FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id WHERE s.id = :id',
                ['id' => Uuid::fromHexToBytes($stepId)],
            ) : false;
            $target = $this->targetError($toStationId, $from !== false ? ($from['station_id'] ?: null) : null, $from !== false ? $from['name'] : null, $german);
            throw OpusException::validationFailed($target !== null ? [$target, ...$errors] : $errors, $german);
        }

        [$job, $events] = $this->rerouteEvents($stepId, $expectedStatus, $expectedRevision, $toStationId, $reasonCode, $note, $followUp, $actor, $context);
        $this->dispatch($events);

        return $this->jobReader->job($job->getId(), $context);
    }

    /**
     * Umleiten ohne Prüfung der Zuordnung und ohne Versand der Ereignisse (reroute(), 0.31 gesammeltes Verlegen); die
     * Ereignisse verschickt der Aufrufer nach dem Commit.
     *
     * @return array{0: OpusJobEntity, 1: list<OpusStepEvent>}
     */
    public function rerouteEvents(string $stepId, string $expectedStatus, int $expectedRevision, string $toStationId, string $reasonCode, ?string $note, string $followUp, Actor $actor, Context $context): array
    {
        $german = $actor->german;

        return $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $expectedRevision, $toStationId, $reasonCode, $note, $followUp, $actor, $context, $german): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED], $actor, $context);
            $this->assertRevision($job, $expectedRevision, $actor, $context);
            $this->assertRerouteFrom($job, $step, $sorted, $actor, $context);
            $to = $this->rerouteTarget($toStationId, $step, $actor);
            $plan = $this->plan($job, $step, $sorted, $to, $followUp, $german);

            $before = StepFlow::readiness($sorted);
            $now = $this->jobNow($job);
            $reason = mb_substr(RerouteReason::text($reasonCode, $note, $german), 0, self::NOTE_LENGTH);
            $toName = (string) $to['name'];
            $oldStatus = $step->getStatus();
            $fromStationName = $step->getStation()?->getName() ?? '';

            // neue Schritte (Ziel, Vorschlag) mit Position nach dem Umleiten
            $new = array_values(array_filter($plan['items'], static fn (array $i) => \in_array($i['kind'], ['new_target', 'new_follow_up'], true)));
            $newIds = array_column($new, 'id');
            if ($new !== []) {
                $this->ldOpusJobStepRepository->create(array_map(static fn (array $i) => [
                    'id' => $i['id'], 'jobId' => $job->getId(), 'stationId' => $i['stationId'], 'processId' => $i['processId'],
                    'settings' => $i['settings'], 'machine' => $i['machine'], 'position' => $i['position'], 'status' => StepStatus::WAITING,
                    'originType' => StepOrigin::REROUTE, 'originFromStepId' => $step->getId(), 'originFollowUp' => $i['kind'] === 'new_follow_up',
                    'instruction' => $i['instruction'] ?? null, 'manual' => $i['manual'] ?? null, // 0.31: der Plan bleibt
                ], $new), $context);
            }
            $this->renumber($plan['ordered'], $newIds, $context);

            // Ausgangsschritt: skipped mit reroute
            $rerouteInfo = [
                'toStepId' => $plan['targetId'], 'toStation' => $plan['briefs'][$to['id']], 'reasonCode' => $reasonCode, 'reason' => $reason,
                'at' => OpusTime::dateTime($now), 'by' => $actor->toArray(),
            ];
            $skipReason = mb_substr(RerouteReason::append(($german ? 'Verschoben an ' : 'Moved to ') . $toName, $reason), 0, self::NOTE_LENGTH);
            $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'status' => StepStatus::SKIPPED, 'skipReason' => $skipReason, 'reroute' => $rerouteInfo]], $context);
            $step->setStatus(StepStatus::SKIPPED);
            $step->setSkipReason($skipReason);
            $step->setReroute($rerouteInfo);

            // nach vorn: wartende Schritte dazwischen überspringen, der Schritt am Ziel bekommt ggf. die Zielstation
            $skipped = [];
            $assigned = null;
            $forwardReason = mb_substr(($german ? 'Übersprungen beim Verschieben an ' : 'Skipped when moving to ') . $toName, 0, self::NOTE_LENGTH);
            foreach ($plan['items'] as $item) {
                if ($item['kind'] === 'skipped') {
                    $this->ldOpusJobStepRepository->update([['id' => $item['id'], 'status' => StepStatus::SKIPPED, 'skipReason' => $forwardReason]], $context);
                    $item['step']->setStatus(StepStatus::SKIPPED);
                    $item['step']->setSkipReason($forwardReason);
                    $skipped[] = $item['step'];
                } elseif ($item['kind'] === 'reused_target' && $item['step']->getStationId() !== $to['id']) {
                    $machine = $item['step']->getMachine();
                    if (\is_array($machine)) {
                        $machine['assigned'] = ['stationId' => $to['id'], 'by' => $actor->name, 'at' => OpusTime::dateTime($now)];
                    }
                    $this->ldOpusJobStepRepository->update([[
                        'id' => $item['id'], 'stationId' => $to['id'], 'processId' => $item['processId'],
                        'settings' => $item['settings'], 'machine' => $machine,
                    ]], $context);
                    $assigned = ['step' => $item['step'], 'old' => ['stationId' => $item['step']->getStationId(), 'station' => $item['step']->getStation()?->getName()]];
                    $item['step']->setStationId($to['id']);
                }
            }
            $skippedIds = array_map(static fn (OpusJobStepEntity $s) => $s->getId(), $skipped);

            // Kennzeichen am Job: verlässt den geplanten Weg (bleibt bis zum Ende)
            $off = $job->getOffRoute();
            $this->ldOpusJobRepository->update([['id' => $job->getId(), 'offRoute' => [
                'count' => (\is_array($off) ? (int) ($off['count'] ?? 0) : 0) + 1,
                'lastAt' => OpusTime::dateTime($now), 'lastBy' => $actor->toArray(), 'lastReasonCode' => $reasonCode, 'lastReason' => $reason,
                'lastFromStationName' => $fromStationName, 'lastToStationName' => $toName,
            ]]], $context);

            // Protokoll: step.rerouted, dann je neuem Schritt step.added, je übersprungenem step.skipped (Reihenfolge per Tausendstel)
            $this->log($job, $step, 'step.rerouted', ['status' => $oldStatus], [
                'status' => StepStatus::SKIPPED, 'reasonCode' => $reasonCode, 'toStation' => $toName, 'newSteps' => $newIds, 'skipped' => $skippedIds,
            ], $reason, $actor, $now, $context);
            $at = $now;
            foreach ($new as $item) {
                $at = $at->modify('+1 millisecond');
                $name = $item['stationId'] !== null ? ($plan['briefs'][$item['stationId']]['name'] ?? null) : null;
                $this->logStation($job, $item['id'], $item['stationId'], $name, 'step.added', null, [
                    'position' => $item['position'], 'origin' => StepOrigin::REROUTE, 'followUp' => $item['kind'] === 'new_follow_up',
                ], null, $actor, $at, $context);
            }
            foreach ($skipped as $s) {
                $at = $at->modify('+1 millisecond');
                $this->log($job, $s, 'step.skipped', ['status' => StepStatus::WAITING], ['status' => StepStatus::SKIPPED], $forwardReason, $actor, $at, $context);
            }
            if ($assigned !== null) {
                $at = $at->modify('+1 millisecond');
                $this->logStation($job, $assigned['step']->getId(), $to['id'], $toName, 'step.station_assigned', $assigned['old'], ['stationId' => $to['id'], 'station' => $toName], $reason, $actor, $at, $context);
            }

            $ready = $this->refreshReady($before, $plan['ordered'], $now, $context);
            $this->updateJobStatus($job, $plan['ordered'], $actor, $at->modify('+1 millisecond'), $context);
            $this->bump($job);

            // Ereignisse mit dem neuen Stand (Stationen der neuen Schritte)
            $fresh = $this->jobReader->load($job->getId(), $context) ?? $job;
            $freshStep = static fn (OpusJobStepEntity $s): OpusJobStepEntity => $fresh->getSteps()?->get($s->getId()) ?? $s;
            $target = $fresh->getSteps()?->get($plan['targetId']);
            $reroute = [
                'fromStepId' => $step->getId(),
                'toStepId' => $plan['targetId'],
                'toStationId' => $to['id'],
                'toStationName' => $toName,
                'toProcessId' => $plan['toProcessId'],
                'toProcessName' => $plan['toProcessId'] !== null ? ($plan['processes'][$plan['toProcessId']]['name'] ?? null) : null,
                'fromStatusKey' => StatusMark::normalize($step->getStation()?->getStatusOnStart())['key'] ?? null,
                'toStatusKey' => StatusMark::normalize($target?->getStation()?->getStatusOnStart())['key'] ?? null,
                'reasonCode' => $reasonCode,
                'reason' => $reason,
                'toDataCheck' => $to['code'] === StationCode::DATA_CHECK,
                'versionId' => $this->currentVersionId($job),
                'newStepIds' => $newIds,
                'skippedStepIds' => $skippedIds,
            ];
            $events = [$this->event(OpusStepEvent::STEP_REROUTED, $fresh, $freshStep($step), $context, $actor, $now, ['reroute' => $reroute])];
            foreach ($skipped as $s) {
                $events[] = $this->event(OpusStepEvent::STEP_SKIPPED, $fresh, $freshStep($s), $context, $actor, $now);
            }

            return [...$events, ...$this->readyEvents(array_map($freshStep, $ready), $fresh, $actor, $now, $context)];
        });
    }

    private function assertFollowUp(string $followUp, Actor $actor): void
    {
        if (!\in_array($followUp, ['recommended', 'none'], true)) {
            throw OpusException::validationFailed([self::followUpError($actor->german)], $actor->german);
        }
    }

    /**
     * @return array{path: string, message: string}
     */
    private static function followUpError(bool $german): array
    {
        return ['path' => 'followUp', 'message' => $german ? 'Vorschlag: recommended oder none.' : 'Follow-up: recommended or none.'];
    }

    /**
     * 0.8: umleiten nur vom Schritt, an dem der Job gerade ist, nicht bei Datentausch und nicht ohne Maschine.
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    private function assertRerouteFrom(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, Actor $actor, Context $context): void
    {
        if ($step->getStatus() === StepStatus::BLOCKED && $step->getBlockReasonCode() === BlockReason::EXCHANGE) {
            throw OpusException::stepBlockedByExchange($step->getId(), $step->getStation()?->getName() ?? '', $job->getJobNumber(), $this->jobReader->format($job, $context), $actor->german);
        }
        if (StepFlow::current($sorted)?->getId() !== $step->getId()) {
            throw OpusException::stepNotReady(
                $step->getId(),
                $step->getStatus(),
                $step->getStation()?->getName() ?? '',
                $job->getJobNumber(),
                StepFlow::blockingPrevious($sorted, $step->getId())?->getStation()?->getName(),
                $this->jobReader->format($job, $context),
                $actor->german,
            );
        }
        $this->assertMachine($job, $step, $actor, $context);
    }

    /**
     * 0.8: Zielstation (aktiv, nicht die des Ausgangsschritts), sonst 422 path toStationId.
     *
     * @return array<string, mixed> Zeile aus ld_opus_station (id, name, short_name, code, process_id, defaults)
     */
    private function rerouteTarget(string $toStationId, OpusJobStepEntity $from, Actor $actor): array
    {
        $error = $this->targetError($toStationId, $from->getStationId(), $from->getStation()?->getName(), $actor->german, $to);
        if ($error !== null || $to === null) {
            throw OpusException::validationFailed([$error], $actor->german);
        }
        $to['process_id'] = $to['process_id'] ?: null;

        return $to;
    }

    /**
     * 0.8: Feldfehler zum Ziel (path toStationId) oder null; $to bekommt die Zeile der Station.
     *
     * @param array<string, mixed>|null $to
     *
     * @return array{path: string, message: string}|null
     */
    private function targetError(string $toStationId, ?string $fromStationId, ?string $fromStationName, bool $german, ?array &$to = null): ?array
    {
        $row = Uuid::isValid($toStationId) ? $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, code, active, LOWER(HEX(process_id)) AS process_id, defaults FROM ld_opus_station WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($toStationId)],
        ) : false;
        $to = $row !== false ? $row : null;
        if ($row === false || !(bool) $row['active']) {
            return ['path' => 'toStationId', 'message' => $german ? 'Diese Station gibt es nicht oder sie ist inaktiv.' : 'This station does not exist or is inactive.'];
        }
        if ($row['id'] === $fromStationId) {
            $name = $fromStationName ?? (string) $row['name'];

            return ['path' => 'toStationId', 'message' => $german
                ? 'Der Arbeitsauftrag ist schon an ' . $name . ' – bitte eine andere Station wählen.'
                : 'The work order is already at ' . $name . ' – please choose another station.'];
        }

        return null;
    }

    /**
     * 0.8: was das Umleiten täte (README 0.8 Regeln 4–7). Fall nach dem Ziel: gleicher Prozess → other_machine;
     * wartender Schritt des Zielprozesses dahinter → forward; Datenprüfung → data_check; Zielprozess kam vorher im Job
     * vor → back; sonst outside. Vorschlag (nur back/data_check, followUp recommended): je ein neuer Schritt für die
     * Prozesse zwischen Ziel und Ausgangsschritt (erledigte und der Ausgangsschritt), Maschine neu nach den Regeln.
     *
     * @param list<OpusJobStepEntity> $sorted
     * @param array<string, mixed>    $to     aus rerouteTarget()
     *
     * @return array{case: string, toStationId: string, toProcessId: ?string, targetId: string, items: list<array<string, mixed>>, ordered: list<OpusJobStepEntity>, rest: list<string>, briefs: array<string, array<string, mixed>>, processes: array<string, array<string, mixed>>}
     */
    private function plan(OpusJobEntity $job, OpusJobStepEntity $from, array $sorted, array $to, string $followUp, bool $german): array
    {
        $fromIndex = (int) array_search($from, $sorted, true);
        $processOf = static fn (OpusJobStepEntity $s): ?string => $s->getProcessId() ?? $s->getStation()?->getProcessId();
        $fromProcess = $processOf($from);
        $toProcess = $to['process_id'];
        $dataCheck = $to['code'] === StationCode::DATA_CHECK;
        $count = \count($sorted);

        $forwardIndex = null;
        if ($toProcess !== null && $toProcess !== $fromProcess) {
            for ($i = $fromIndex + 1; $i < $count; ++$i) {
                if ($sorted[$i]->getStatus() === StepStatus::WAITING && $processOf($sorted[$i]) === $toProcess) {
                    $forwardIndex = $i;
                    break;
                }
            }
        }
        // letzter früherer Schritt des Zielprozesses (bzw. der Datenprüfung)
        $backIndex = null;
        for ($i = $fromIndex - 1; $i >= 0; --$i) {
            if (($toProcess !== null && $processOf($sorted[$i]) === $toProcess) || ($dataCheck && $sorted[$i]->getStation()?->getCode() === StationCode::DATA_CHECK)) {
                $backIndex = $i;
                break;
            }
        }
        $case = match (true) {
            $toProcess !== null && $toProcess === $fromProcess => 'other_machine',
            $forwardIndex !== null => 'forward',
            $dataCheck => 'data_check',
            $backIndex !== null => 'back',
            default => 'outside',
        };

        $items = [];
        $ordered = $sorted;
        if ($case === 'forward') {
            for ($i = $fromIndex + 1; $i < $forwardIndex; ++$i) {
                if ($sorted[$i]->getStatus() === StepStatus::WAITING) {
                    $items[] = ['kind' => 'skipped', 'step' => $sorted[$i], 'id' => $sorted[$i]->getId(), 'stationId' => $sorted[$i]->getStationId(), 'processId' => $processOf($sorted[$i]), 'position' => $i + 1];
                }
            }
            $target = $sorted[$forwardIndex];
            $items[] = [
                'kind' => 'reused_target', 'step' => $target, 'id' => $target->getId(), 'stationId' => $to['id'], 'processId' => $toProcess,
                'settings' => self::withDefaults($target->getSettings(), $to['defaults'], $target), 'position' => $forwardIndex + 1,
            ];
            $targetId = $target->getId();
            $restFrom = $forwardIndex + 1;
        } else {
            // letzter Schritt dieses Prozesses: seine Einstellungen, 0.31 dazu Anweisung und von Hand Entferntes
            $source = match ($case) {
                'other_machine' => $from,
                'back', 'data_check' => $backIndex !== null ? $sorted[$backIndex] : null,
                default => null,
            };
            $new = [['kind' => 'new_target', 'stationId' => $to['id'], 'processId' => $toProcess,
                'settings' => self::withDefaults($source?->getSettings() ?? [], $to['defaults'], $source), 'machine' => null] + self::carried($source)];
            if ($followUp === 'recommended' && \in_array($case, ['back', 'data_check'], true)) {
                $needed = [];
                for ($i = ($backIndex ?? -1) + 1; $i <= $fromIndex; ++$i) {
                    $p = $processOf($sorted[$i]);
                    if ($p === null || $p === $toProcess || ($i < $fromIndex && $sorted[$i]->getStatus() !== StepStatus::DONE)) {
                        continue;
                    }
                    $needed[$p] = $sorted[$i];
                }
                $route = null;
                $data = null;
                foreach ($needed as $p => $last) {
                    $new[] = $this->followUpStep($job, (string) $p, $german, $route, $data, $last);
                }
            }
            foreach ($new as $k => $n) {
                $n['id'] = Uuid::randomHex();
                $n['position'] = $fromIndex + 2 + $k;
                $entity = new OpusJobStepEntity();
                $entity->setId($n['id']);
                $entity->setStationId($n['stationId']);
                $entity->setStatus(StepStatus::WAITING);
                $n['step'] = $entity;
                $items[] = $n;
            }
            array_splice($ordered, $fromIndex + 1, 0, array_column($items, 'step'));
            $targetId = $items[0]['id'];
            $restFrom = $fromIndex + 1;
        }

        $briefs = $this->stationBriefs();
        $processes = array_column($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, name_en FROM ld_opus_process'), null, 'id');
        $rest = [];
        for ($i = $restFrom; $i < $count; ++$i) {
            $s = $sorted[$i];
            if ($s->getStatus() === StepStatus::WAITING && !\in_array($s->getId(), array_column($items, 'id'), true)) {
                $p = $processOf($s);
                $rest[] = $s->getStationId() !== null ? ($briefs[$s->getStationId()]['name'] ?? '') : ($p !== null && isset($processes[$p]) ? RoutingEngine::processLabel($processes[$p], $german) : '');
            }
        }

        return ['case' => $case, 'toStationId' => $to['id'], 'toProcessId' => $toProcess, 'targetId' => $targetId, 'items' => $items, 'ordered' => $ordered, 'rest' => $rest, 'briefs' => $briefs, 'processes' => $processes];
    }

    /**
     * 0.8: vorgeschlagener Folgeschritt eines Prozesses: Station, Einstellungen und Maschinenwahl wie beim Anlegen
     * (Route mit der Konfiguration der Position); kommt der Prozess in der Route heute nicht vor, Wahl im Prozess
     * ohne Regeln (Maschinenwahl 0.7) mit den Vorgaben der gewählten Station. Keine Station → ohne Maschine.
     *
     * @param array<string, mixed>|null $route aus RoutingEngine::route() (einmal je Plan)
     * @param array<string, mixed>|null $data  aus MachineChooser::load() (einmal je Plan)
     *
     * @return array<string, mixed>
     */
    private function followUpStep(OpusJobEntity $job, string $processId, bool $german, ?array &$route, ?array &$data, ?OpusJobStepEntity $last = null): array
    {
        $route ??= $this->routingEngine->run(RoutingInput::fromConfiguration($job->getConfiguration(), $job->getQuantity() ?? 1, $job->isExpress()));
        foreach ($route['steps'] as $r) {
            if ($r['processId'] === $processId) {
                $byHand = self::byHand($last);
                if ($byHand !== [] || self::removed($last) !== []) {
                    // 0.31: von Hand Gesetztes gilt weiter, die Maschine muss es können (sonst wählt die Regel eine, die es nicht kann)
                    $data ??= $this->machineChooser->load();
                    $settings = array_diff_key(array_column(array_filter($r['settings'], static fn (array $s) => $s['origin']['type'] !== 'default'), null, 'key'), self::removed($last));
                    $settings = array_replace($settings, $byHand);
                    $choice = $this->machineChooser->choose($processId, ['settings' => $settings, 'repeat' => null] + ($route['entries'][$processId] ?? []), $data, $german);
                    $defaults = $choice['stationId'] !== null ? ($data['stations'][$choice['stationId']]['defaults'] ?? []) : [];

                    return ['kind' => 'new_follow_up', 'stationId' => $choice['stationId'], 'processId' => $processId,
                        'settings' => self::withDefaults(array_values($settings), $defaults, $last), 'machine' => $choice['machine']] + self::carried($last);
                }

                return self::carried($last) + ['kind' => 'new_follow_up', 'stationId' => $r['stationId'], 'processId' => $processId, 'settings' => $r['settings'], 'machine' => $r['machine']];
            }
        }
        $data ??= $this->machineChooser->load();
        $byHand = self::byHand($last);
        $choice = $this->machineChooser->choose($processId, ['settings' => $byHand, 'prefer' => [], 'exclude' => [], 'pinned' => null], $data, $german);
        $defaults = $choice['stationId'] !== null ? ($data['stations'][$choice['stationId']]['defaults'] ?? []) : [];

        return ['kind' => 'new_follow_up', 'stationId' => $choice['stationId'], 'processId' => $processId, 'settings' => self::withDefaults(array_values($byHand), $defaults, $last), 'machine' => $choice['machine']] + self::carried($last);
    }

    /**
     * @param array<string, mixed> $plan aus plan()
     *
     * @return array<string, mixed> reroutePlan
     */
    private function formatPlan(array $plan, OpusJobStepEntity $from, string $followUp, bool $german): array
    {
        $briefs = $plan['briefs'];
        $processes = $plan['processes'];
        $label = static fn (?string $p): ?string => $p !== null && isset($processes[$p]) ? RoutingEngine::processLabel($processes[$p], $german) : null;
        $steps = [];
        foreach ($plan['items'] as $item) {
            $steps[] = [
                'kind' => $item['kind'],
                'stepId' => \in_array($item['kind'], ['skipped', 'reused_target'], true) ? $item['id'] : null,
                'position' => $item['position'],
                'station' => $item['stationId'] !== null ? ($briefs[$item['stationId']] ?? null) : null,
                'process' => $item['processId'] !== null && isset($processes[$item['processId']]) ? ['id' => $item['processId'], 'label' => $label($item['processId'])] : null,
                'machine' => $item['kind'] === 'new_follow_up' ? $this->jobReader->machine($item['machine'], $german) : null,
            ];
        }

        $target = $briefs[$plan['toStationId']]['name'] ?? '';
        $fromName = $from->getStation()?->getName() ?? '';
        $followUps = array_values(array_filter($plan['items'], static fn (array $i) => $i['kind'] === 'new_follow_up'));
        $rest = $plan['rest'] !== [] ? ($german ? '; dann weiter wie geplant (' : '; then on as planned (') . implode(', ', $plan['rest']) . ')' : '';
        $skippedText = static fn (array $names): string => self::listText($names, $german) . ($german ? (\count($names) > 1 ? ' werden übersprungen.' : ' wird übersprungen.') : (\count($names) > 1 ? ' are skipped.' : ' is skipped.'));

        $info = match ($plan['case']) {
            'forward' => ($german ? 'Weiter direkt mit ' : 'Straight on with ') . $target . '; '
                . $skippedText([$fromName, ...array_map(static fn (array $i) => $i['stationId'] !== null ? ($briefs[$i['stationId']]['name'] ?? '') : (string) $label($i['processId']), array_filter($plan['items'], static fn (array $i) => $i['kind'] === 'skipped'))]),
            'other_machine' => $target . ($german ? ' statt ' : ' instead of ') . $fromName . ($german ? ', mit denselben Einstellungen' : ', with the same settings') . $rest . '. ' . $skippedText([$fromName]),
            'outside' => ($german ? 'Zusätzlich ' : 'Additionally ') . $target . $rest . '. ' . $skippedText([$fromName]),
            default => $target . ($german ? ' neu' : ' again')
                . ($followUps !== [] ? ($german ? ', danach neu ' : ', then again ') . self::listText(array_map(static fn (array $i) => (string) $label($i['processId']), $followUps), $german)
                    . ($german ? ' (Maschine nach den Regeln: ' : ' (machine by the rules: ')
                    . implode(', ', array_map(static fn (array $i) => $i['stationId'] !== null ? ($briefs[$i['stationId']]['name'] ?? '') : ($german ? 'bitte wählen' : 'please choose'), $followUps)) . ')' : '')
                . $rest . '. ' . $skippedText([$fromName]),
        };

        return [
            'fromStepId' => $from->getId(),
            'toStation' => $briefs[$plan['toStationId']],
            'case' => $plan['case'],
            'followUp' => $followUp,
            'steps' => $steps,
            'info' => $info,
        ];
    }

    /**
     * @param list<string> $names
     */
    private static function listText(array $names, bool $german): string
    {
        $names = array_values($names);
        if (\count($names) < 2) {
            return $names[0] ?? '';
        }
        $last = array_pop($names);

        return implode(', ', $names) . ($german ? ' und ' : ' and ') . $last;
    }

    /**
     * Einstellungen für eine (neue) Station: Werte aus Regeln und von Hand bleiben, Vorgaben kommen von der Station.
     *
     * @param list<mixed> $settings
     *
     * @return list<array<string, mixed>>
     */
    private static function withDefaults(array $settings, mixed $defaults, ?OpusJobStepEntity $source = null): array
    {
        $removed = self::removed($source); // 0.31: von Hand Entferntes kommt nicht als Vorgabe zurück
        $settings = array_values(array_filter($settings, static fn ($s) => \is_array($s) && (($s['origin']['type'] ?? null) !== 'default')));
        $set = array_column($settings, null, 'key');
        foreach (\is_array($defaults) ? $defaults : StationReader::jsonMap($defaults) as $key => $value) {
            if (!isset($set[$key]) && !isset($removed[$key])) {
                $settings[] = ['key' => (string) $key, 'value' => $value, 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]];
            }
        }

        return $settings;
    }

    /**
     * 0.31: von Hand gesetzte Einstellungen eines Schritts.
     *
     * @return array<string, array<string, mixed>> Schlüssel → Einstellung
     */
    private static function byHand(?OpusJobStepEntity $step): array
    {
        return array_column(array_filter($step?->getSettings() ?? [], static fn ($s) => \is_array($s) && ($s['origin']['type'] ?? null) === 'manual'), null, 'key');
    }

    /**
     * @return array<string, mixed> Schlüssel der von Hand entfernten Einstellungen
     */
    private static function removed(?OpusJobStepEntity $step): array
    {
        $removed = $step?->getManual()['removed'] ?? null;

        return \is_array($removed) ? $removed : [];
    }

    /**
     * 0.31 (README §2 „Umleiten behält den Plan“): Anweisung und Entferntes gehen auf den neuen Schritt über.
     *
     * @return array{instruction: ?array<string, mixed>, manual: ?array<string, mixed>}
     */
    private static function carried(?OpusJobStepEntity $step): array
    {
        $removed = self::removed($step);

        return ['instruction' => $step?->getInstruction(), 'manual' => $removed !== [] ? ['removed' => $removed] : null];
    }

    /**
     * @return array<string, array{id: string, name: string, shortName: string, color: ?string, icon: ?string}>
     */
    private function stationBriefs(): array
    {
        return array_column(array_map(static fn (array $r) => [
            'id' => $r['id'], 'name' => (string) $r['name'], 'shortName' => (string) $r['short_name'],
            'color' => StationReader::color($r['color']), 'icon' => StationReader::icon($r['icon']),
        ], $this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, short_name, color, icon FROM ld_opus_station')), null, 'id');
    }

    /**
     * 0.8: Proba-Version, mit der Opus gerade arbeitet (aktuelle Job-Dateien), null wenn unbekannt.
     */
    private function currentVersionId(OpusJobEntity $job): ?string
    {
        $version = $this->connection->fetchOne(
            'SELECT LOWER(HEX(artwork_version_id)) FROM ld_opus_job_file WHERE job_id = :id AND superseded_at IS NULL AND artwork_version_id IS NOT NULL ORDER BY created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes($job->getId())],
        );

        return \is_string($version) && $version !== '' ? $version : null;
    }

    /**
     * Schritt anhalten im Auftrag einer Integration (Datentausch mit Proba, Q3; Code exchange). Nur aus waiting oder in_progress.
     *
     * @return string|null voriger Status (zum Wiederherstellen), null wenn nichts angehalten wurde
     */
    public function blockByIntegration(string $stepId, Actor $actor, string $reason, Context $context, string $reasonCode = BlockReason::EXCHANGE): ?string
    {
        $previous = null;
        [, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($actor, $reason, $reasonCode, $context, &$previous): array {
            if (!\in_array($step->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS], true)) {
                return [];
            }
            $previous = $step->getStatus();

            return $this->applyBlock($job, $step, $sorted, $reasonCode, $reason, $reason, $actor, $context);
        });
        $this->dispatch($events);

        return $previous;
    }

    /**
     * Angehaltenen Schritt wieder freigeben (Integration). Stellt den vorigen Status her (in_progress oder waiting).
     */
    public function unblockByIntegration(string $stepId, string $restoreStatus, Actor $actor, ?string $reason, Context $context): bool
    {
        $done = false;
        [, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($restoreStatus, $actor, $reason, $context, &$done): array {
            if ($step->getStatus() !== StepStatus::BLOCKED) {
                return [];
            }
            $step->setBlockPreviousStatus($restoreStatus);
            $done = true;

            return $this->applyUnblock($job, $step, $sorted, $reason, $actor, $context);
        });
        $this->dispatch($events);

        return $done;
    }

    /**
     * 0.6: Job einer Position abbrechen, weil sie nicht mehr intern ist (Ordo: Umleitung bzw. Storno).
     *
     * - Zählt nur der nicht abgebrochene Job der Position; keiner → nichts (null).
     * - Fertiger Job bleibt fertig (Protokoll job.cancel_ignored), abgebrochener unverändert (idempotent).
     * - Laufende Schritte werden angehalten (blockReasonCode job_cancelled, ohne opus.step.blocked), der Job wird cancelled,
     *   Protokoll job.cancelled mit Grund, danach opus.job.cancelled mit haltedStepId.
     *
     * @param string      $code     CancelReason
     * @param string      $reason   Satz für Protokoll und Ereignis, z. B. „Position storniert“
     * @param string|null $logNote  zusätzlich ins Protokoll, z. B. wer in Ordo ausgelöst hat
     *
     * @return string|null Job-ID, wenn ein Job betroffen war
     */
    public function cancelForLineItem(string $lineItemId, string $code, string $reason, Actor $actor, ?string $logNote, Context $context): ?string
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        // 0.14: der normale Job der Position (Ersatz-Jobs haben ihren eigenen Ablauf)
        $jobId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND status <> :cancelled AND kind IS NULL ORDER BY created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'cancelled' => JobStatus::CANCELLED],
        );
        if (!\is_string($jobId)) {
            return null;
        }

        return $this->cancelJob($jobId, $code, $reason, $actor, $logNote, $context);
    }

    /**
     * 0.6/0.14: einen bestimmten Job abbrechen (Regeln wie cancelForLineItem).
     *
     * @return string|null Job-ID, wenn der Job abgebrochen wurde bzw. schon fertig war (Protokoll job.cancel_ignored)
     */
    public function cancelJob(string $jobId, string $code, string $reason, Actor $actor, ?string $logNote, Context $context): ?string
    {
        if (!Uuid::isValid($jobId)) {
            return null;
        }
        $jobId = strtolower($jobId);
        $reason = mb_substr(trim($reason), 0, self::NOTE_LENGTH);
        $logReason = $logNote !== null && $logNote !== '' ? mb_substr($reason . ' (' . $logNote . ')', 0, self::NOTE_LENGTH) : $reason;

        $events = $this->connection->transactional(function () use ($jobId, $code, $reason, $logReason, $actor, $context): array {
            $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
            $job = $this->jobReader->load($jobId, $context);
            if ($job === null || $job->getStatus() === JobStatus::CANCELLED) {
                return [];
            }

            return $context->scope(Context::SYSTEM_SCOPE, function () use ($job, $code, $reason, $logReason, $actor, $context): array {
                $now = $this->jobNow($job);
                if ($job->getStatus() === JobStatus::DONE) {
                    $this->log($job, null, 'job.cancel_ignored', ['status' => JobStatus::DONE], ['cancelReasonCode' => $code], $logReason, $actor, $now, $context);

                    return [];
                }
                $halted = null;
                $text = BlockReason::label(BlockReason::JOB_CANCELLED, $actor->german);
                foreach (StepFlow::sorted($job->getSteps() ?? []) as $step) {
                    if ($step->getStatus() !== StepStatus::IN_PROGRESS) {
                        continue;
                    }
                    $this->ldOpusJobStepRepository->update([[
                        'id' => $step->getId(), 'status' => StepStatus::BLOCKED, 'blockReason' => $text, 'blockReasonCode' => BlockReason::JOB_CANCELLED,
                        'blockedAt' => $now, 'blockPreviousStatus' => StepStatus::IN_PROGRESS, ...$this->actorFields('blockedBy', $actor),
                    ]], $context);
                    $this->log($job, $step, 'step.blocked', ['status' => StepStatus::IN_PROGRESS], ['status' => StepStatus::BLOCKED, 'blockReasonCode' => BlockReason::JOB_CANCELLED], $logReason, $actor, $now, $context);
                    $halted ??= $step->getId();
                }
                $old = $job->getStatus();
                $at = $now->modify('+1 millisecond');
                $this->ldOpusJobRepository->update([[
                    'id' => $job->getId(), 'status' => JobStatus::CANCELLED, 'cancelReasonCode' => $code, 'cancelReason' => $reason, 'cancelledAt' => $at,
                    'orderDeviations' => null, // 0.31
                ]], $context);
                $cleared = array_column($job->getOrderDeviations(), 'key');
                $job->setOrderDeviations([]);
                $job->setStatus(JobStatus::CANCELLED);
                $this->log($job, null, 'job.cancelled', ['status' => $old], ['status' => JobStatus::CANCELLED, 'cancelReasonCode' => $code], $logReason, $actor, $at, $context);
                $this->bump($job);

                $events = [$this->event(OpusStepEvent::JOB_CANCELLED, $job, null, $context, $actor, $at, [
                    'cancelReason' => $reason, 'cancelReasonCode' => $code, 'haltedStepId' => $halted,
                ])];
                if ($cleared !== []) {
                    $events[] = $this->event(OpusStepEvent::DEVIATION_CHANGED, $job, null, $context, $actor, $at, [
                        'deviation' => ['items' => [], 'clearedKeys' => $cleared, 'revision' => $job->getRevision()],
                    ]);
                }

                return $events;
            });
        });
        $this->dispatch($events);

        return $jobId;
    }

    /**
     * Außerhalb von Opus versendet (Probedurchlauf 09.12., Entscheidung Opus-Entwicklung „Weg b“): Ordo meldet die Position
     * als versendet bzw. zugestellt, der normale Job der Position ist aber noch offen (z. B. „Versandbereit“ von Hand in
     * Ordo und Versand über Vectura). Opus räumt nach: alle offenen Schritte (wartend, in Arbeit, angehalten) werden
     * übersprungen (step.skipped, Grund mit Akteur), der Job ist damit fertig (job.finished). Steht noch ein Schritt vor der
     * Versand-Station offen (Produktion nicht abgeschlossen), bekommt sein Grund eine Warnung – geschlossen wird trotzdem,
     * damit nichts in einer Warteschlange hängen bleibt.
     *
     * Idempotent: fertige oder abgebrochene Jobs bleiben unverändert (z. B. nach „Fertig“ an der Verpackung).
     *
     * @return string|null Job-ID, wenn ein offener Job geschlossen wurde
     */
    public function closeShippedElsewhere(string $lineItemId, string $reason, Actor $actor, ?string $logNote, Context $context): ?string
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $jobId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND status NOT IN (:cancelled, :done) AND kind IS NULL ORDER BY created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'cancelled' => JobStatus::CANCELLED, 'done' => JobStatus::DONE],
        );
        if (!\is_string($jobId)) {
            return null;
        }
        $reason = mb_substr(trim($reason), 0, self::NOTE_LENGTH);
        $logReason = $logNote !== null && $logNote !== '' ? $reason . ' (' . $logNote . ')' : $reason;
        $warning = $actor->german ? ' – Achtung: Schritt war noch offen, Produktion nicht abgeschlossen' : ' – Warning: step was still open, production not completed';

        $closed = false;
        $events = $this->connection->transactional(function () use ($jobId, $logReason, $warning, $actor, $context, &$closed): array {
            $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
            $job = $this->jobReader->load($jobId, $context);
            if ($job === null || \in_array($job->getStatus(), [JobStatus::CANCELLED, JobStatus::DONE], true)) {
                return [];
            }

            return $context->scope(Context::SYSTEM_SCOPE, function () use ($job, $logReason, $warning, $actor, $context, &$closed): array {
                $now = $this->jobNow($job);
                $sorted = StepFlow::sorted($job->getSteps() ?? []);
                $events = [];
                foreach ($sorted as $step) {
                    $old = $step->getStatus();
                    if (\in_array($old, StepStatus::COMPLETED, true)) {
                        continue;
                    }
                    $production = $step->getStation()?->getCode() !== StationCode::SHIPPING;
                    $text = mb_substr($logReason . ($production ? $warning : ''), 0, self::NOTE_LENGTH);
                    $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'status' => StepStatus::SKIPPED, 'skipReason' => $text, 'readyAt' => null]], $context);
                    $step->setStatus(StepStatus::SKIPPED);
                    $step->setSkipReason($text);
                    $this->log($job, $step, 'step.skipped', ['status' => $old], ['status' => StepStatus::SKIPPED], $text, $actor, $now, $context);
                    $events[] = $this->event(OpusStepEvent::STEP_SKIPPED, $job, $step, $context, $actor, $now);
                }
                $at = $now->modify('+1 millisecond');
                if ($this->updateJobStatus($job, $sorted, $actor, $at, $context) === JobStatus::DONE) {
                    $events[] = $this->event(OpusStepEvent::JOB_FINISHED, $job, null, $context, $actor, $at);
                }
                $this->bump($job);
                $closed = true;

                return $events;
            });
        });
        $this->dispatch($events);

        return $closed ? $jobId : null;
    }

    /**
     * Ordo meldet die Position als versendet, sie war aber nie versandbereit (z. B. Paketschein zu früh erstellt,
     * D1-Durchlauf 22.12.). Der offene Job wird nicht abgeschlossen, sein aktueller Schritt wird angehalten und muss von
     * Hand geprüft und freigegeben werden. Ein schon angehaltener Schritt behält seinen Grund.
     *
     * @return string|null Job-ID, wenn ein Schritt angehalten wurde
     */
    public function holdShippedElsewhere(string $lineItemId, Actor $actor, ?string $logNote, Context $context): ?string
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $jobId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND status NOT IN (:cancelled, :done) AND kind IS NULL ORDER BY created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'cancelled' => JobStatus::CANCELLED, 'done' => JobStatus::DONE],
        );
        $job = \is_string($jobId) ? $this->jobReader->load($jobId, $context) : null;
        $current = $job === null ? null : StepFlow::current(StepFlow::sorted($job->getSteps() ?? []));
        if ($current === null) {
            return null;
        }
        $note = $logNote !== null && $logNote !== '' ? ' (' . $logNote . ')' : '';
        $reason = $actor->german
            ? 'Als versendet gemeldet' . $note . ', Produktion hier aber noch nicht abgeschlossen. Bitte prüfen, dann freigeben.'
            : 'Reported as shipped' . $note . ', but production is not completed here. Please check, then release.';

        return $this->blockByIntegration($current->getId(), $actor, $reason, $context, BlockReason::OTHER) !== null ? $jobId : null;
    }

    /**
     * Sperrgrund eines angehaltenen Schritts ändern (z. B. „Neue Daten in Prüfung“), protokolliert.
     */
    public function changeBlockReason(string $stepId, Actor $actor, string $reason, Context $context): bool
    {
        $done = false;
        $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step) use ($actor, $reason, $context, &$done): array {
            if ($step->getStatus() !== StepStatus::BLOCKED || $step->getBlockReason() === $reason) {
                return [];
            }
            $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'blockReason' => mb_substr($reason, 0, self::NOTE_LENGTH)]], $context);
            $this->log($job, $step, 'step.block_reason', ['blockReason' => $step->getBlockReason()], ['blockReason' => $reason], null, $actor, $this->jobNow($job), $context);
            $this->bump($job);
            $done = true;

            return [];
        });

        return $done;
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return list<OpusStepEvent>
     */
    private function applyBlock(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, string $reasonCode, string $text, ?string $logReason, Actor $actor, Context $context, ?array $failed = null): array
    {
        $previous = $step->getStatus();
        $now = $this->jobNow($job);
        $text = mb_substr($text, 0, self::NOTE_LENGTH);
        $this->ldOpusJobStepRepository->update([[
            'id' => $step->getId(), 'status' => StepStatus::BLOCKED, 'blockReason' => $text, 'blockReasonCode' => $reasonCode,
            'blockedAt' => $now, 'blockPreviousStatus' => $previous, ...$this->actorFields('blockedBy', $actor),
        ] + ($failed !== null ? ['checklist' => ['failed' => $failed['keys']]] : [])], $context);
        // 0.11: bei check_failed die abweichenden Punkte mit Sollwert ins Protokoll
        $this->log($job, $step, 'step.blocked', ['status' => $previous], ['status' => StepStatus::BLOCKED, 'blockReasonCode' => $reasonCode]
            + ($failed !== null ? ['checkKeys' => $failed['keys'], 'checklist' => $failed['items']] : []), $logReason, $actor, $now, $context);
        if ($failed !== null) {
            $step->setChecklist(['failed' => $failed['keys']]);
        }
        $step->setStatus(StepStatus::BLOCKED);
        $step->setBlockReason($text);
        $step->setBlockReasonCode($reasonCode);
        $step->setBlockPreviousStatus($previous);
        $this->updateJobStatus($job, $sorted, $actor, $now, $context);
        $this->bump($job);

        return [$this->event(OpusStepEvent::STEP_BLOCKED, $job, $step, $context, $actor, $now)];
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return list<OpusStepEvent>
     */
    private function applyUnblock(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, ?string $reason, Actor $actor, Context $context): array
    {
        $status = $step->getBlockPreviousStatus() === StepStatus::IN_PROGRESS ? StepStatus::IN_PROGRESS : StepStatus::WAITING;
        $lifted = ['blockReason' => $step->getBlockReason(), 'blockReasonCode' => $step->getBlockReasonCode()];
        $now = $this->jobNow($job);
        $this->ldOpusJobStepRepository->update([[
            'id' => $step->getId(), 'status' => $status, 'blockReason' => null, 'blockReasonCode' => null, 'blockedAt' => null,
            'blockedByType' => null, 'blockedById' => null, 'blockedByName' => null, 'blockPreviousStatus' => null,
        ] + (\is_array($step->getChecklist()['failed'] ?? null) ? ['checklist' => null] : [])], $context); // 0.11: Punkte wieder offen
        if (\is_array($step->getChecklist()['failed'] ?? null)) {
            $step->setChecklist(null);
        }
        $this->log($job, $step, 'step.unblocked', ['status' => StepStatus::BLOCKED, 'blockReasonCode' => $step->getBlockReasonCode(), 'blockReason' => $step->getBlockReason()], ['status' => $status], $reason, $actor, $now, $context);
        $step->setStatus($status);
        $step->setBlockReason(null);
        $step->setBlockReasonCode(null);
        $this->updateJobStatus($job, $sorted, $actor, $now, $context);
        $this->bump($job);

        // 0.6: Werte des aufgehobenen Halts, customerActionRequired immer false
        return [$this->event(OpusStepEvent::STEP_UNBLOCKED, $job, $step, $context, $actor, $now, $lifted)];
    }

    /**
     * @param string|null $expectedStatus null = Integration (keine Status- und „dran“-Prüfung)
     * @param string|null $handoverNote   Hinweis an den nächsten Schritt („Von <Station>: …“)
     * @param string|null $reason         Grund im Protokoll
     *
     * @return string Job-ID
     */
    private function runFinish(string $stepId, ?string $expectedStatus, ?string $handoverNote, ?string $reason, Actor $actor, Context $context, bool &$done = false, ?array $ticks = null, ?string $expectedConfiguration = null): string
    {
        [$job, $events] = $this->runFinishEvents($stepId, $expectedStatus, $handoverNote, $reason, $actor, $context, $done, $ticks, $expectedConfiguration);
        $this->dispatch($events);

        return $job->getId();
    }

    /**
     * 0.21: Schritt eines Mitglieds beim gemeinsamen „Fertig“ der Sammelform erledigen, in deren Transaktion. Prüft wie
     * „Fertig“ am Arbeitsplatz (Status, dran, Maschine, Prüfliste); $note geht als Hinweis an den nächsten Schritt,
     * $reason ins Protokoll. Ereignisse versendet der Aufrufer nach dem Commit.
     *
     * @param list<mixed>|null $checklist stepFinish.checklist [{key, ok: true}]
     *
     * @return list<OpusStepEvent>
     */
    public function finishForGang(string $stepId, string $expectedStatus, ?string $note, string $reason, ?array $checklist, Actor $actor, Context $context): array
    {
        $done = false;

        return $this->runFinishEvents($stepId, $expectedStatus, self::clean($note), $reason, $actor, $context, $done, $checklist)[1];
    }

    /**
     * 0.21: Schritt eines Mitglieds beim gemeinsamen „Start“ der Sammelform starten, in deren Transaktion;
     * nur aus waiting, sonst nichts. Ereignisse versendet der Aufrufer nach dem Commit.
     *
     * @return list<OpusStepEvent>
     */
    public function startForGroup(string $stepId, ?string $note, Actor $actor, Context $context): array
    {
        return $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($note, $actor, $context): array {
            if ($step->getStatus() !== StepStatus::WAITING) {
                return [];
            }
            $now = $this->jobNow($job);
            $this->ldOpusJobStepRepository->update([[
                'id' => $step->getId(),
                'status' => StepStatus::IN_PROGRESS,
                'startedAt' => $now,
                ...$this->actorFields('startedBy', $actor),
                ...$this->statusFields($step, $step->getStation()?->getStatusOnStart(), $now),
            ]], $context);
            $this->log($job, $step, 'step.started', ['status' => StepStatus::WAITING], ['status' => StepStatus::IN_PROGRESS], $note, $actor, $now, $context);

            $productionStarted = StepFlow::productionStartedAt($sorted) !== null;
            $step->setStatus(StepStatus::IN_PROGRESS);
            $step->setStartedAt($now);
            $this->updateJobStatus($job, $sorted, $actor, $now, $context);
            $this->bump($job);

            $events = [$this->event(OpusStepEvent::STEP_STARTED, $job, $step, $context, $actor, $now)];
            if (!$productionStarted && StepFlow::productionStartedAt($sorted) !== null) {
                $events[] = $this->event(OpusStepEvent::JOB_STARTED, $job, $step, $context, $actor, $now);
            }

            return $events;
        })[1];
    }

    /**
     * @return array{0: OpusJobEntity, 1: list<OpusStepEvent>}
     */
    private function runFinishEvents(string $stepId, ?string $expectedStatus, ?string $handoverNote, ?string $reason, Actor $actor, Context $context, bool &$done = false, ?array $ticks = null, ?string $expectedConfiguration = null): array
    {
        return $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $handoverNote, $reason, $ticks, $expectedConfiguration, $actor, $context, &$done): array {
            if ($expectedStatus !== null) {
                $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING, StepStatus::IN_PROGRESS], $actor, $context);
                $this->assertMachine($job, $step, $actor, $context);
            } elseif (!\in_array($step->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS], true)) {
                return [];
            }
            $done = true;
            $note = $handoverNote;
            $events = [];
            $before = StepFlow::readiness($sorted);
            if ($expectedStatus === null && !($before[$step->getId()] ?? false)) {
                // Integration (Proba-Freigabe) erledigt trotzdem, aber mit Warnung im Protokoll: davor ist noch etwas offen
                $reason = mb_substr(($reason !== null ? $reason . ' – ' : '') . self::outOfOrderWarning($sorted, $step, $actor->german), 0, self::NOTE_LENGTH);
            }
            $now = $this->jobNow($job);
            $finishedAt = $now->modify('+1 millisecond');
            $update = ['id' => $step->getId(), 'status' => StepStatus::DONE, 'finishedAt' => $now, ...$this->actorFields('finishedBy', $actor)];
            // 0.11: Prüfliste (nur beim „Fertig“ von Hand; eine Integration erledigt ohne Prüfliste)
            $checked = null;
            if ($expectedStatus !== null) {
                if ($step->getStatus() === StepStatus::WAITING) {
                    $this->assertReady($job, $step, $sorted, $actor, $context);
                    // direkt „Fertig“ ohne Start: gleiche Prüfung wie beim Start
                    $this->assertConfiguration($job, $step, $expectedConfiguration, $actor, $context);
                }
                $checked = $this->checkFinish($job, $step, $sorted, $ticks, $actor, $context, $finishedAt);
                if ($checked !== null) {
                    $update['checklist'] = $checked;
                }
            }

            if ($step->getStatus() === StepStatus::WAITING) {
                // „Fertig“ ohne „Start“: Start mit derselben Zeit protokollieren
                if ($expectedStatus !== null) {
                    $this->assertReady($job, $step, $sorted, $actor, $context);
                }
                $update += ['startedAt' => $now, ...$this->actorFields('startedBy', $actor), ...$this->statusFields($step, $step->getStation()?->getStatusOnStart(), $now)];
                $this->log($job, $step, 'step.started', ['status' => StepStatus::WAITING], ['status' => StepStatus::IN_PROGRESS], null, $actor, $now, $context);
                $events[] = $this->event(OpusStepEvent::STEP_STARTED, $job, $step, $context, $actor, $now);
                $productionStarted = StepFlow::productionStartedAt($sorted) !== null;
                $step->setStartedAt($now);
                if (!$productionStarted && StepFlow::productionStartedAt($sorted) !== null) {
                    $events[] = $this->event(OpusStepEvent::JOB_STARTED, $job, $step, $context, $actor, $now);
                }
            }
            // Stand bei „Fertig“ ersetzt den Stand bei „Start“ (0.6, JobStatusProvider statusKey)
            $update = array_merge($update, $this->statusFields($step, $step->getStation()?->getStatusOnFinish(), $finishedAt));
            $oldStatus = $step->getStatus() === StepStatus::WAITING ? StepStatus::IN_PROGRESS : $step->getStatus();
            $this->ldOpusJobStepRepository->update([$update], $context);
            $step->setStatus(StepStatus::DONE);

            $next = StepFlow::next($sorted, $step->getId());
            $stationName = $step->getStation()?->getName() ?? '';
            if ($next !== null) {
                $nextUpdate = ['id' => $next->getId(), 'readyAt' => $now];
                if ($note !== null) {
                    $handover = ($actor->german ? 'Von ' : 'From ') . $stationName . ': ' . $note;
                    $nextUpdate['note'] = mb_substr($next->getNote() ? $next->getNote() . "\n" . $handover : $handover, 0, self::NOTE_LENGTH);
                }
                $this->ldOpusJobStepRepository->update([$nextUpdate], $context);
            }

            $newValue = ['status' => StepStatus::DONE];
            if ($next !== null) {
                $newValue['next'] = $next->getStation()?->getName() ?? '';
            }
            if ($checked !== null) {
                // 0.11: wer hat wann was abgehakt (Akteur und Zeit des Eintrags)
                $newValue['checklist'] = self::checkSummary($checked['items']);
                $step->setChecklist($checked);
            }
            // ein Tausendstel später als ein gleichzeitiges step.started, damit die Reihenfolge im Protokoll stimmt
            $this->log($job, $step, 'step.finished', ['status' => $oldStatus], $newValue, $reason, $actor, $finishedAt, $context);
            $events[] = $this->event(OpusStepEvent::STEP_FINISHED, $job, $step, $context, $actor, $finishedAt);
            $this->bump($job);

            if ($this->updateJobStatus($job, $sorted, $actor, $now->modify('+2 milliseconds'), $context) === JobStatus::DONE) {
                $events[] = $this->event(OpusStepEvent::JOB_FINISHED, $job, null, $context, $actor, $now->modify('+2 milliseconds'));
            }

            return [...$events, ...$this->readyEvents(self::newlyReady($before, $sorted), $job, $actor, $finishedAt, $context)];
        });
    }

    /**
     * 0.11: Haken beim „Fertig“ prüfen und das Ergebnis einfrieren; null = Schritt ohne Prüfliste (Haken ignoriert).
     *
     * @param list<OpusJobStepEntity> $sorted
     * @param list<mixed>|null        $ticks  stepFinish.checklist
     *
     * @return array{required: bool, items: list<array<string, mixed>>, checkedAt: ?string, checkedBy: array<string, mixed>}|null
     */
    private function checkFinish(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, ?array $ticks, Actor $actor, Context $context, \DateTimeImmutable $at): ?array
    {
        $list = $this->checklistResolver->forStep($job, $step, $sorted, $actor->german);
        if ($list === null) {
            return null;
        }
        $known = array_column($list['items'], null, 'key');
        $ok = [];
        $errors = [];
        foreach (array_values($ticks ?? []) as $i => $tick) {
            $key = \is_array($tick) ? ($tick['key'] ?? null) : null;
            if (!\is_string($key) || !isset($known[$key])) {
                $errors[] = ['path' => 'checklist/' . $i . '/key', 'message' => $actor->german ? 'Unbekannter Punkt der Prüfliste – bitte die Akte neu laden.' : 'Unknown checklist item – please reload the work order.'];
            } elseif (($tick['ok'] ?? null) !== true) {
                $errors[] = ['path' => 'checklist/' . $i . '/ok', 'message' => $actor->german ? 'Nur abgehakte Punkte schicken; eine Abweichung über „Problem melden“.' : 'Only send ticked items; report a deviation via “Report problem”.'];
            } else {
                $ok[$key] = true;
            }
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $missing = array_values(array_filter(array_keys($known), static fn ($key) => !isset($ok[(string) $key])));
        if ($list['required'] && $missing !== []) {
            throw OpusException::checklistIncomplete(
                $step->getId(),
                array_map('strval', $missing),
                array_map(static fn ($key) => (string) $known[$key]['label'], $missing),
                $this->jobReader->format($job, $context),
                $actor->german,
            );
        }

        return [
            'required' => $list['required'],
            'items' => array_map(static fn (array $item) => ['ok' => isset($ok[$item['key']]) ? true : null] + $item, $list['items']),
            'checkedAt' => OpusTime::dateTime($at),
            'checkedBy' => $actor->toArray(),
        ];
    }

    /**
     * 0.11: „Problem melden“ mit check_failed – Punkte prüfen, Grund „Prüfung: Laminat – erwartet 3J Laminat matt“.
     *
     * @param list<OpusJobStepEntity> $sorted
     * @param list<mixed>             $keys
     *
     * @return array{0: string, 1: array{keys: list<string>, items: list<array<string, mixed>>}}
     */
    private function checkFailed(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, array $keys, ?string $note, Actor $actor): array
    {
        $german = $actor->german;
        $list = $this->checklistResolver->forStep($job, $step, $sorted, $german);
        if ($list === null) {
            throw OpusException::validationFailed([['path' => 'reasonCode', 'message' => $german ? 'Dieser Schritt hat keine Prüfliste.' : 'This step has no checklist.']], $german);
        }
        $known = array_column($list['items'], null, 'key');
        $errors = [];
        $items = [];
        foreach ($keys as $i => $key) {
            if (!isset($known[$key])) {
                $errors[] = ['path' => 'checkKeys/' . $i, 'message' => $german ? 'Unbekannter Punkt der Prüfliste – bitte die Akte neu laden.' : 'Unknown checklist item – please reload the work order.'];
                continue;
            }
            $items[] = $known[$key];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $parts = array_map(static fn (array $item) => $item['type'] === 'text' || $item['expectedLabel'] === ''
            ? $item['label']
            : $item['label'] . ($german ? ' – erwartet ' : ' – expected ') . $item['expectedLabel'], $items);
        $text = BlockReason::label(BlockReason::CHECK_FAILED, $german) . ': ' . implode('; ', $parts) . ($note !== null ? ' – ' . $note : '');

        return [$text, ['keys' => array_map('strval', $keys), 'items' => self::checkSummary(array_map(static fn (array $i) => ['ok' => false] + $i, $items))]];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array{key: string, label: string, expectedLabel: string, ok: ?bool}>
     */
    private static function checkSummary(array $items): array
    {
        return array_map(static fn (array $i) => ['key' => (string) $i['key'], 'label' => (string) $i['label'], 'expectedLabel' => (string) $i['expectedLabel'], 'ok' => $i['ok'] ?? null], $items);
    }

    /**
     * Warnung, wenn eine Integration einen Schritt erledigt, vor dem noch Schritte offen sind (z. B. Datenprüfung hinter
     * RIP, weil ihr Prozess in der Reihenfolge weiter hinten steht).
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    private static function outOfOrderWarning(array $sorted, OpusJobStepEntity $step, bool $german): string
    {
        $open = [];
        foreach ($sorted as $s) {
            if ($s === $step) {
                break;
            }
            if (!\in_array($s->getStatus(), StepStatus::COMPLETED, true)) {
                $open[] = $s->getStation()?->getName() ?? $s->getProcess()?->label($german) ?? '?';
            }
        }

        return ($german ? 'Achtung: außerhalb der Reihenfolge erledigt, davor noch offen: ' : 'Warning: finished out of order, still open before: ') . implode(', ', $open);
    }

    /**
     * Lädt Schritt und Job unter einer Zeilensperre auf den Job und führt die Aktion in einer Transaktion aus.
     *
     * @param callable(OpusJobEntity, OpusJobStepEntity, list<OpusJobStepEntity>): list<OpusStepEvent> $action
     *
     * @return array{0: OpusJobEntity, 1: list<OpusStepEvent>}
     */
    private function locked(string $stepId, Actor $actor, Context $context, callable $action): array
    {
        $jobId = Uuid::isValid($stepId) ? $this->connection->fetchOne(
            'SELECT LOWER(HEX(job_id)) FROM ld_opus_job_step WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($stepId)],
        ) : false;
        if (!\is_string($jobId)) {
            throw OpusException::stepNotFound($stepId, $actor->german);
        }

        return $this->connection->transactional(function () use ($jobId, $stepId, $actor, $context, $action): array {
            $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);

            $job = $this->jobReader->load($jobId, $context);
            $step = $job?->getSteps()?->get($stepId);
            if ($job === null || $step === null) {
                throw OpusException::stepNotFound($stepId, $actor->german);
            }
            if ($job->getStatus() === JobStatus::CANCELLED) {
                throw OpusException::jobCancelled($job->getJobNumber(), $stepId, $step->getStatus(), $this->jobReader->format($job, $context), $actor->german);
            }

            // Context::scope setzt den Scope am selben Objekt: die Aktion schreibt mit $context im System-Scope
            $events = $context->scope(Context::SYSTEM_SCOPE, fn () => $action($job, $step, StepFlow::sorted($job->getSteps())));

            return [$job, $events];
        });
    }

    /**
     * Wie locked(), aber für Aktionen am Job (add).
     *
     * @param callable(OpusJobEntity, list<OpusJobStepEntity>): void $action
     */
    private function lockedJob(string $jobId, Actor $actor, Context $context, callable $action): void
    {
        $this->connection->transactional(function () use ($jobId, $actor, $context, $action): void {
            if (Uuid::isValid($jobId)) {
                $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
            }
            $job = $this->jobReader->load($jobId, $context);
            if ($job === null) {
                throw OpusException::jobNotFound($jobId, $actor->german);
            }
            if ($job->getStatus() === JobStatus::CANCELLED) {
                throw OpusException::jobCancelled($job->getJobNumber(), '', JobStatus::CANCELLED, $this->jobReader->format($job, $context), $actor->german);
            }
            $context->scope(Context::SYSTEM_SCOPE, fn () => $action($job, StepFlow::sorted($job->getSteps() ?? [])));
        });
    }

    /**
     * @param list<string> $allowed Status, aus denen die Aktion möglich ist
     */
    private function assertStatus(OpusJobEntity $job, OpusJobStepEntity $step, string $expectedStatus, array $allowed, Actor $actor, Context $context): void
    {
        $current = $step->getStatus();
        if ($current === $expectedStatus && \in_array($current, $allowed, true)) {
            return;
        }

        [$by, $at] = match ($current) {
            StepStatus::IN_PROGRESS => [$step->getStartedByName(), OpusTime::clock($step->getStartedAt())],
            StepStatus::DONE => [$step->getFinishedByName(), OpusTime::clock($step->getFinishedAt())],
            StepStatus::BLOCKED => [$step->getBlockedByName(), OpusTime::clock($step->getBlockedAt())],
            default => [null, null],
        };

        throw OpusException::stepStatusChanged(
            $step->getId(),
            $expectedStatus,
            $current,
            $step->getStation()?->getName() ?? '',
            $job->getJobNumber(),
            $by,
            $at,
            $this->jobReader->format($job, $context),
            $actor->german,
        );
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     */
    private function assertReady(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, Actor $actor, Context $context): void
    {
        if (StepFlow::readiness($sorted)[$step->getId()] ?? false) {
            return;
        }

        throw OpusException::stepNotReady(
            $step->getId(),
            $step->getStatus(),
            $step->getStation()?->getName() ?? '',
            $job->getJobNumber(),
            StepFlow::blockingPrevious($sorted, $step->getId())?->getStation()?->getName(),
            $this->jobReader->format($job, $context),
            $actor->german,
        );
    }

    public function assertRevision(OpusJobEntity $job, int $expected, Actor $actor, Context $context): void
    {
        if ($job->getRevision() === $expected) {
            return;
        }
        $current = $this->jobReader->format($job, $context);
        $last = $current['log'][0] ?? null;

        throw OpusException::jobChanged(
            $expected,
            $job->getRevision(),
            $job->getJobNumber(),
            $last['actor']['name'] ?? null,
            isset($last['createdAt']) ? OpusTime::clock(new \DateTimeImmutable($last['createdAt'])) : null,
            $current,
            $actor->german,
        );
    }

    /**
     * 0.32: Zeigt die Karte des Mitarbeiters noch, was gilt? Sonst 409 mit der neuen Akte statt eines stillen Starts.
     */
    private function assertConfiguration(OpusJobEntity $job, OpusJobStepEntity $step, ?string $expected, Actor $actor, Context $context): void
    {
        if ($expected !== null && $expected !== $this->jobReader->configurationVersion($job, $step)) {
            throw OpusException::configurationChanged($step->getId(), $job->getJobNumber(), $this->jobReader->format($job, $context), $actor->german);
        }
    }

    /**
     * Erste Position, an die add/move dürfen: hinter dem letzten Schritt, der nicht mehr wartet.
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    private static function firstFreePosition(array $sorted): int
    {
        $last = 0;
        foreach ($sorted as $index => $step) {
            if ($step->getStatus() !== StepStatus::WAITING) {
                $last = $index + 1;
            }
        }

        return $last + 1;
    }

    private static function positionMessage(int $min, int $max, bool $german): string
    {
        if ($min > $max) {
            return $german ? 'Es gibt keinen Platz mehr: alle Schritte sind schon begonnen oder erledigt.' : 'No free position: all steps are already started or done.';
        }

        return $german
            ? \sprintf('Position %d bis %d wählen – vor begonnene, angehaltene oder erledigte Schritte geht es nicht.', $min, $max)
            : \sprintf('Choose position %d to %d – not before started, blocked or finished steps.', $min, $max);
    }

    /**
     * Positionen 1 … n in neuer Reihenfolge speichern (nur geänderte, außer $skipIds).
     *
     * @param list<OpusJobStepEntity> $ordered
     * @param list<string>            $skipIds schon mit richtiger Position angelegt
     */
    public function renumber(array $ordered, array $skipIds, Context $context): void
    {
        $updates = [];
        foreach ($ordered as $index => $step) {
            if (\in_array($step->getId(), $skipIds, true)) {
                $step->setPosition($index + 1);
                continue;
            }
            if ($step->getPosition() !== $index + 1) {
                $updates[] = ['id' => $step->getId(), 'position' => $index + 1];
                $step->setPosition($index + 1);
            }
        }
        if ($updates !== []) {
            $this->ldOpusJobStepRepository->update($updates, $context);
        }
    }

    /**
     * Wartende Schritte, die jetzt dran sind und es vorher nicht waren, bekommen readyAt (= wartet seit).
     *
     * @param array<string, bool>     $before
     * @param list<OpusJobStepEntity> $ordered
     *
     * @return list<OpusJobStepEntity> die jetzt dran sind (für opus.step.ready)
     */
    public function refreshReady(array $before, array $ordered, \DateTimeImmutable $now, Context $context): array
    {
        $ready = self::newlyReady($before, $ordered);
        $updates = [];
        foreach ($ready as $step) {
            $updates[] = ['id' => $step->getId(), 'readyAt' => $now];
            $step->setReadyAt($now);
        }
        if ($updates !== []) {
            $this->ldOpusJobStepRepository->update($updates, $context);
        }

        return $ready;
    }

    /**
     * @param array<string, bool>     $before readiness vor der Aktion
     * @param list<OpusJobStepEntity> $ordered
     *
     * @return list<OpusJobStepEntity> wartende Schritte, die jetzt dran sind und es vorher nicht waren
     */
    private static function newlyReady(array $before, array $ordered): array
    {
        $after = StepFlow::readiness($ordered);

        return array_values(array_filter(
            $ordered,
            static fn (OpusJobStepEntity $step) => $step->getStatus() === StepStatus::WAITING && ($after[$step->getId()] ?? false) && !($before[$step->getId()] ?? false),
        ));
    }

    /**
     * 0.6: opus.step.ready je Schritt, der jetzt dran ist (nicht bei abgeschlossenem oder abgebrochenem Job).
     *
     * @param list<OpusJobStepEntity> $steps
     *
     * @return list<OpusStepEvent>
     */
    public function readyEvents(array $steps, OpusJobEntity $job, Actor $actor, \DateTimeImmutable $at, Context $context): array
    {
        if (\in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true)) {
            return [];
        }

        return array_map(fn (OpusJobStepEntity $step) => $this->event(OpusStepEvent::STEP_READY, $job, $step, $context, $actor, $at), $steps);
    }

    /**
     * 0.6: zuletzt gemeldeten Stand am Schritt merken (JobStatusProvider statusKey); ohne Stand an der Station nichts.
     *
     * @param array<string, mixed>|null $mark statusOnStart bzw. statusOnFinish der Station
     *
     * @return array<string, mixed>
     */
    private function statusFields(OpusJobStepEntity $step, ?array $mark, \DateTimeImmutable $at): array
    {
        $mark = StatusMark::normalize($mark);
        if ($mark === null) {
            return [];
        }
        $step->setStatusKey($mark['key']);
        $step->setStatusLabel($mark['label']);
        $step->setStatusAt($at);

        return ['statusKey' => $mark['key'], 'statusLabel' => $mark['label'], 'statusAt' => $at];
    }

    /**
     * 0.8: Zeitpunkt der Aktion, streng nach dem letzten Protokolleintrag des Jobs (occurredAt steigt je Job).
     */
    public function jobNow(OpusJobEntity $job): \DateTimeImmutable
    {
        $last = $this->connection->fetchOne('SELECT MAX(created_at) FROM ld_opus_log WHERE job_id = :id', ['id' => Uuid::fromHexToBytes($job->getId())]);

        return OpusTime::after(\is_string($last) ? $last : null);
    }

    /**
     * Stand der Route erhöhen (0.3, revision).
     */
    public function bump(OpusJobEntity $job): void
    {
        $this->connection->executeStatement('UPDATE ld_opus_job SET revision = revision + 1 WHERE id = :id', ['id' => Uuid::fromHexToBytes($job->getId())]);
        $job->setRevision($job->getRevision() + 1);
    }

    /**
     * Leitet den Jobstatus aus den (im Speicher aktualisierten) Schritten ab und speichert ihn.
     * Protokolliert wird der Abschluss (job.finished); der Wechsel waiting → in_progress steckt im step.started.
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    public function updateJobStatus(OpusJobEntity $job, array $sorted, Actor $actor, \DateTimeImmutable $now, Context $context): string
    {
        $old = $job->getStatus();
        $new = StepFlow::jobStatus($sorted, $old);
        if ($new === $old) {
            return $new;
        }

        $update = ['id' => $job->getId(), 'status' => $new];
        if ($new === JobStatus::DONE) {
            $update['finishedAt'] = $now;
        }
        $this->ldOpusJobRepository->update([$update], $context);
        $job->setStatus($new);

        if ($new === JobStatus::DONE) {
            $this->log($job, null, 'job.finished', ['status' => $old], ['status' => $new], null, $actor, $now, $context);
        }

        return $new;
    }

    /**
     * @param array<string, mixed>|null $oldValue
     * @param array<string, mixed>|null $newValue
     */
    private function log(OpusJobEntity $job, ?OpusJobStepEntity $step, string $action, ?array $oldValue, ?array $newValue, ?string $reason, Actor $actor, \DateTimeImmutable $at, Context $context): void
    {
        $this->logStation($job, $step?->getId(), $step?->getStationId(), $step?->getStation()?->getName(), $action, $oldValue, $newValue, $reason, $actor, $at, $context);
    }

    /**
     * @param array<string, mixed>|null $oldValue
     * @param array<string, mixed>|null $newValue
     */
    public function logStation(OpusJobEntity $job, ?string $stepId, ?string $stationId, ?string $stationName, string $action, ?array $oldValue, ?array $newValue, ?string $reason, Actor $actor, \DateTimeImmutable $at, Context $context): void
    {
        $this->ldOpusLogRepository->create([[
            'id' => Uuid::randomHex(),
            'jobId' => $job->getId(),
            'jobStepId' => $stepId,
            'stationId' => $stationId,
            'stationName' => $stationName,
            'action' => $action,
            'oldValue' => $oldValue,
            'newValue' => $newValue,
            'reason' => $reason !== null ? mb_substr($reason, 0, self::NOTE_LENGTH) : null,
            'actorType' => $actor->type,
            'userId' => $actor->userId,
            'actorName' => $actor->name,
            'createdAt' => $at,
        ]], $context);
    }

    /**
     * @return array<string, ?string>
     */
    private function actorFields(string $prefix, Actor $actor): array
    {
        return [
            $prefix . 'Type' => $actor->type,
            $prefix . 'Id' => $actor->userId,
            $prefix . 'Name' => $actor->name,
        ];
    }

    /**
     * Ereignis in Vertragsform 0.6 (events.schema.json): Zeit und Akteur, Stand der Station bei Start/Fertig,
     * Grund und customerActionRequired bei Halt/Freigabe, Grund beim Überspringen.
     *
     * @param array<string, mixed> $extra z. B. aufgehobener Halt (unblocked) oder Abbruchgrund (job.cancelled)
     */
    public function event(string $name, OpusJobEntity $job, ?OpusJobStepEntity $step, Context $context, Actor $actor, \DateTimeImmutable $at, array $extra = []): OpusStepEvent
    {
        return $this->eventBuilder->build($name, $job, $step, $context, $actor, $at, $extra);
    }

    /**
     * Ereignisse erst nach dem Commit, damit Zuhörer (Ordo) den neuen Stand lesen.
     *
     * @param list<OpusStepEvent> $events
     */
    public function dispatch(array $events): void
    {
        foreach ($events as $event) {
            $this->eventDispatcher->dispatch($event, $event->getName());
        }
    }

    private static function clean(?string $text): ?string
    {
        $text = $text !== null ? trim($text) : null;

        return $text === '' ? null : $text;
    }
}
