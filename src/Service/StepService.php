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
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Lohndruckerei\Opus\Core\Content\Station\StatusMark;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Statuswechsel der Arbeitsschritte mit Protokoll (Vertrag 0.1: Start, Fertig, Weiterschalten;
 * 0.3: Problem melden, freigeben, überspringen, hinzufügen, verschieben).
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
    ) {
    }

    /**
     * „Start“: waiting (und dran) → in_progress.
     *
     * @return array<string, mixed> neue Akte (admin-job.schema.json)
     */
    public function start(string $stepId, string $expectedStatus, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING], $actor, $context);
            $this->assertReady($job, $step, $sorted, $actor, $context);
            $this->assertMachine($job, $step, $actor, $context);

            $now = OpusTime::now();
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
     *
     * @return array<string, mixed> neue Akte (admin-job.schema.json)
     */
    public function finish(string $stepId, string $expectedStatus, ?string $note, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $this->stationAccess->assertStep($stepId, $context, $actor->german);
        $note = self::clean($note);

        $jobId = $this->runFinish($stepId, $expectedStatus, $note, $note, $actor, $context);

        return $this->jobReader->job($jobId, $context);
    }

    /**
     * „Fertig“ durch eine Integration (z. B. Proba erledigt die Datenprüfung, Q32): ohne erwarteten Status und ohne
     * „dran“-Prüfung, der Grund steht nur im Protokoll (kein Hinweis an den nächsten Schritt).
     * Schon erledigte oder übersprungene Schritte bleiben unverändert.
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
    public function block(string $stepId, string $expectedStatus, string $reasonCode, ?string $note, Context $context): array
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
        if ($note !== null && mb_strlen($note) > self::NOTE_LENGTH) {
            $errors[] = ['path' => 'note', 'message' => $actor->german ? 'Hinweis: höchstens 1000 Zeichen.' : 'Note: at most 1000 characters.'];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $reasonCode, $note, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING, StepStatus::IN_PROGRESS], $actor, $context);
            if ($step->getStatus() === StepStatus::WAITING) {
                $this->assertReady($job, $step, $sorted, $actor, $context);
            }
            $this->assertMachine($job, $step, $actor, $context);

            $events = $this->applyBlock($job, $step, $sorted, $reasonCode, BlockReason::text($reasonCode, $note, $actor->german), $note, $actor, $context);
            // 0.6: nur „Problem melden“ (nicht Datentausch, nicht Abbruch) – darauf hört die Flow-Vorlage für den Kundenservice
            $events[] = $this->event(OpusStepEvent::STEP_PROBLEM_REPORTED, $job, $step, $context, $actor, $events[0]->getOccurredAt());

            return $events;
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
            $now = OpusTime::now();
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
                throw OpusException::validationFailed([['path' => 'position', 'message' => $actor->german ? 'Der Job ist schon fertig, es lassen sich keine Schritte mehr hinzufügen.' : 'The job is already finished; no more steps can be added.']], $actor->german);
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
            $now = OpusTime::now();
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
                    ? 'Bitte eine aktive Station dieses Prozesses wählen.'
                    : 'Please choose an active station of this process.']], $actor->german);
            }
            $old = $step->getStationId();
            if ($old === $station['id']) {
                return [];
            }
            $before = StepFlow::readiness($sorted);
            $now = OpusTime::now();
            $settings = array_values(array_filter($step->getSettings(), static fn ($s) => \is_array($s) && (($s['origin']['type'] ?? null) !== 'default')));
            $set = array_column($settings, null, 'key');
            foreach (StationReader::jsonMap($station['defaults']) as $key => $value) {
                if (!isset($set[$key])) {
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
            $now = OpusTime::now();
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
        $jobId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND status <> :cancelled ORDER BY created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'cancelled' => JobStatus::CANCELLED],
        );
        if (!\is_string($jobId)) {
            return null;
        }
        $reason = mb_substr(trim($reason), 0, self::NOTE_LENGTH);
        $logReason = $logNote !== null && $logNote !== '' ? mb_substr($reason . ' (' . $logNote . ')', 0, self::NOTE_LENGTH) : $reason;

        $events = $this->connection->transactional(function () use ($jobId, $code, $reason, $logReason, $actor, $context): array {
            $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
            $job = $this->jobReader->load($jobId, $context);
            if ($job === null || $job->getStatus() === JobStatus::CANCELLED) {
                return [];
            }

            return $context->scope(Context::SYSTEM_SCOPE, function () use ($job, $code, $reason, $logReason, $actor, $context): array {
                $now = OpusTime::now();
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
                ]], $context);
                $job->setStatus(JobStatus::CANCELLED);
                $this->log($job, null, 'job.cancelled', ['status' => $old], ['status' => JobStatus::CANCELLED, 'cancelReasonCode' => $code], $logReason, $actor, $at, $context);
                $this->bump($job);

                return [$this->event(OpusStepEvent::JOB_CANCELLED, $job, null, $context, $actor, $at, [
                    'cancelReason' => $reason, 'cancelReasonCode' => $code, 'haltedStepId' => $halted,
                ])];
            });
        });
        $this->dispatch($events);

        return $jobId;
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
            $this->log($job, $step, 'step.block_reason', ['blockReason' => $step->getBlockReason()], ['blockReason' => $reason], null, $actor, OpusTime::now(), $context);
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
    private function applyBlock(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, string $reasonCode, string $text, ?string $logReason, Actor $actor, Context $context): array
    {
        $previous = $step->getStatus();
        $now = OpusTime::now();
        $text = mb_substr($text, 0, self::NOTE_LENGTH);
        $this->ldOpusJobStepRepository->update([[
            'id' => $step->getId(), 'status' => StepStatus::BLOCKED, 'blockReason' => $text, 'blockReasonCode' => $reasonCode,
            'blockedAt' => $now, 'blockPreviousStatus' => $previous, ...$this->actorFields('blockedBy', $actor),
        ]], $context);
        $this->log($job, $step, 'step.blocked', ['status' => $previous], ['status' => StepStatus::BLOCKED, 'blockReasonCode' => $reasonCode], $logReason, $actor, $now, $context);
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
        $now = OpusTime::now();
        $this->ldOpusJobStepRepository->update([[
            'id' => $step->getId(), 'status' => $status, 'blockReason' => null, 'blockReasonCode' => null, 'blockedAt' => null,
            'blockedByType' => null, 'blockedById' => null, 'blockedByName' => null, 'blockPreviousStatus' => null,
        ]], $context);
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
    private function runFinish(string $stepId, ?string $expectedStatus, ?string $handoverNote, ?string $reason, Actor $actor, Context $context, bool &$done = false): string
    {
        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $handoverNote, $reason, $actor, $context, &$done): array {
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
            $now = OpusTime::now();
            $finishedAt = $now->modify('+1 millisecond');
            $update = ['id' => $step->getId(), 'status' => StepStatus::DONE, 'finishedAt' => $now, ...$this->actorFields('finishedBy', $actor)];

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
            // ein Tausendstel später als ein gleichzeitiges step.started, damit die Reihenfolge im Protokoll stimmt
            $this->log($job, $step, 'step.finished', ['status' => $oldStatus], $newValue, $reason, $actor, $finishedAt, $context);
            $events[] = $this->event(OpusStepEvent::STEP_FINISHED, $job, $step, $context, $actor, $finishedAt);
            $this->bump($job);

            if ($this->updateJobStatus($job, $sorted, $actor, $now->modify('+2 milliseconds'), $context) === JobStatus::DONE) {
                $events[] = $this->event(OpusStepEvent::JOB_FINISHED, $job, null, $context, $actor, $now->modify('+2 milliseconds'));
            }

            return [...$events, ...$this->readyEvents(self::newlyReady($before, $sorted), $job, $actor, $finishedAt, $context)];
        });

        $this->dispatch($events);

        return $job->getId();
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

    private function assertRevision(OpusJobEntity $job, int $expected, Actor $actor, Context $context): void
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
    private function renumber(array $ordered, array $skipIds, Context $context): void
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
    private function refreshReady(array $before, array $ordered, \DateTimeImmutable $now, Context $context): array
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
    private function readyEvents(array $steps, OpusJobEntity $job, Actor $actor, \DateTimeImmutable $at, Context $context): array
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
     * Stand der Route erhöhen (0.3, revision).
     */
    private function bump(OpusJobEntity $job): void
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
    private function updateJobStatus(OpusJobEntity $job, array $sorted, Actor $actor, \DateTimeImmutable $now, Context $context): string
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
    private function logStation(OpusJobEntity $job, ?string $stepId, ?string $stationId, ?string $stationName, string $action, ?array $oldValue, ?array $newValue, ?string $reason, Actor $actor, \DateTimeImmutable $at, Context $context): void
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
    private function event(string $name, OpusJobEntity $job, ?OpusJobStepEntity $step, Context $context, Actor $actor, \DateTimeImmutable $at, array $extra = []): OpusStepEvent
    {
        $customer = $job->getOrder()?->getOrderCustomer();
        $jobEvent = \in_array($name, [OpusStepEvent::JOB_CREATED, OpusStepEvent::JOB_FINISHED, OpusStepEvent::JOB_CANCELLED], true);
        $step = $jobEvent ? null : $step;
        $mark = match ($name) {
            OpusStepEvent::STEP_STARTED, OpusStepEvent::JOB_STARTED => StatusMark::normalize($step?->getStation()?->getStatusOnStart()),
            OpusStepEvent::STEP_FINISHED => StatusMark::normalize($step?->getStation()?->getStatusOnFinish()),
            default => null,
        };
        $halt = \in_array($name, [OpusStepEvent::STEP_BLOCKED, OpusStepEvent::STEP_PROBLEM_REPORTED], true);
        $code = $halt ? $step?->getBlockReasonCode() : null;

        return OpusStepEvent::create($name, $job->getId(), $job->getJobNumber(), $job->getOrderId(), $job->getOrderLineItemId(), $step?->getId(), $step?->getStationId(), $context, array_replace([
            'occurredAt' => $at,
            'actor' => $actor->toArray(),
            'lineItemLabel' => $job->getLabel(),
            'jobStatus' => $job->getStatus(),
            'stationName' => $step?->getStation()?->getName(),
            'processId' => $step?->getProcessId(),
            'processName' => $step?->getProcess()?->getName(),
            'statusKey' => $mark['key'] ?? null,
            'statusLabel' => $mark['label'] ?? null,
            'blockReason' => $halt ? $step?->getBlockReason() : null,
            'blockReasonCode' => $code,
            'customerActionRequired' => $halt ? BlockReason::customerActionRequired($code) : ($name === OpusStepEvent::STEP_UNBLOCKED ? false : null),
            'note' => $step?->getNote(),
            'skipReason' => $name === OpusStepEvent::STEP_SKIPPED ? $step?->getSkipReason() : null,
            'salesChannelId' => $job->getOrder()?->getSalesChannelId(),
            'customerEmail' => $customer?->getEmail(),
            'customerName' => $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : null,
        ], array_intersect_key($extra, array_flip(['blockReason', 'blockReasonCode', 'cancelReason', 'cancelReasonCode', 'haltedStepId']))));
    }

    /**
     * Ereignisse erst nach dem Commit, damit Zuhörer (Ordo) den neuen Stand lesen.
     *
     * @param list<OpusStepEvent> $events
     */
    private function dispatch(array $events): void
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
