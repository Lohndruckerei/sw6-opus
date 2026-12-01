<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Statuswechsel der Arbeitsschritte mit Protokoll (Vertrag 0.1: Start, Fertig, Weiterschalten).
 *
 * - Jede Aktion prüft den erwarteten Status (sonst 409 mit aktueller Akte) und läuft unter einer Sperre auf den Job,
 *   damit zwei Mitarbeiter denselben Schritt nicht gleichzeitig starten.
 * - „Fertig“ schaltet weiter: nächster Schritt ist dran (readyAt), ein Hinweis geht an ihn („Von <Station>: …“).
 *   Letzter Schritt → Job done, Protokoll job.finished, Ereignis opus.job.finished.
 * - Rechte (ld_opus.worker) prüft der Controller; geschrieben wird im System-Scope, protokolliert der echte Benutzer.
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

        [$job, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($expectedStatus, $actor, $context): array {
            $this->assertStatus($job, $step, $expectedStatus, [StepStatus::WAITING], $actor, $context);
            $this->assertReady($job, $step, $sorted, $actor, $context);

            $now = OpusTime::now();
            $this->ldOpusJobStepRepository->update([[
                'id' => $step->getId(),
                'status' => StepStatus::IN_PROGRESS,
                'startedAt' => $now,
                ...$this->actorFields('startedBy', $actor),
            ]], $context);
            $this->log($job, $step, 'step.started', ['status' => StepStatus::WAITING], ['status' => StepStatus::IN_PROGRESS], null, $actor, $now, $context);

            $productionStarted = StepFlow::productionStartedAt($sorted) !== null;
            $step->setStatus(StepStatus::IN_PROGRESS);
            $step->setStartedAt($now);
            $this->updateJobStatus($job, $sorted, $actor, $now, $context);

            $events = [$this->event(OpusStepEvent::STEP_STARTED, $job, $step, $context)];
            if (!$productionStarted && StepFlow::productionStartedAt($sorted) !== null) {
                $events[] = $this->event(OpusStepEvent::JOB_STARTED, $job, $step, $context);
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
        $note = $note !== null ? trim($note) : null;
        $note = $note === '' ? null : $note;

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
     * Schritt anhalten im Auftrag einer Integration (z. B. Datentausch mit Proba, Q3). Nur aus waiting oder in_progress.
     *
     * @return string|null voriger Status (zum Wiederherstellen), null wenn nichts angehalten wurde
     */
    public function blockByIntegration(string $stepId, Actor $actor, string $reason, Context $context): ?string
    {
        $previous = null;
        [, $events] = $this->locked($stepId, $actor, $context, function (OpusJobEntity $job, OpusJobStepEntity $step, array $sorted) use ($actor, $reason, $context, &$previous): array {
            if (!\in_array($step->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS], true)) {
                return [];
            }
            $previous = $step->getStatus();
            $now = OpusTime::now();
            $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'status' => StepStatus::BLOCKED, 'blockReason' => mb_substr($reason, 0, 1000)]], $context);
            $this->log($job, $step, 'step.blocked', ['status' => $previous], ['status' => StepStatus::BLOCKED], $reason, $actor, $now, $context);
            $step->setStatus(StepStatus::BLOCKED);
            $step->setBlockReason(mb_substr($reason, 0, 1000));
            $this->updateJobStatus($job, $sorted, $actor, $now, $context);

            return [$this->event(OpusStepEvent::STEP_BLOCKED, $job, $step, $context)];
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
            $status = $restoreStatus === StepStatus::IN_PROGRESS ? StepStatus::IN_PROGRESS : StepStatus::WAITING;
            $now = OpusTime::now();
            $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'status' => $status, 'blockReason' => null]], $context);
            $this->log($job, $step, 'step.unblocked', ['status' => StepStatus::BLOCKED, 'blockReason' => $step->getBlockReason()], ['status' => $status], $reason, $actor, $now, $context);
            $step->setStatus($status);
            $this->updateJobStatus($job, $sorted, $actor, $now, $context);
            $done = true;

            return [$this->event(OpusStepEvent::STEP_UNBLOCKED, $job, $step, $context)];
        });
        $this->dispatch($events);

        return $done;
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
            $this->ldOpusJobStepRepository->update([['id' => $step->getId(), 'blockReason' => mb_substr($reason, 0, 1000)]], $context);
            $this->log($job, $step, 'step.block_reason', ['blockReason' => $step->getBlockReason()], ['blockReason' => $reason], null, $actor, OpusTime::now(), $context);
            $done = true;

            return [];
        });

        return $done;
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
            } elseif (!\in_array($step->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS], true)) {
                return [];
            }
            $done = true;
            $note = $handoverNote;
            $events = [];
            $now = OpusTime::now();
            $update = ['id' => $step->getId(), 'status' => StepStatus::DONE, 'finishedAt' => $now, ...$this->actorFields('finishedBy', $actor)];

            if ($step->getStatus() === StepStatus::WAITING) {
                // „Fertig“ ohne „Start“: Start mit derselben Zeit protokollieren
                if ($expectedStatus !== null) {
                    $this->assertReady($job, $step, $sorted, $actor, $context);
                }
                $update += ['startedAt' => $now, ...$this->actorFields('startedBy', $actor)];
                $this->log($job, $step, 'step.started', ['status' => StepStatus::WAITING], ['status' => StepStatus::IN_PROGRESS], null, $actor, $now, $context);
                $events[] = $this->event(OpusStepEvent::STEP_STARTED, $job, $step, $context);
                $productionStarted = StepFlow::productionStartedAt($sorted) !== null;
                $step->setStartedAt($now);
                if (!$productionStarted && StepFlow::productionStartedAt($sorted) !== null) {
                    $events[] = $this->event(OpusStepEvent::JOB_STARTED, $job, $step, $context);
                }
            }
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
            $this->log($job, $step, 'step.finished', ['status' => $oldStatus], $newValue, $reason, $actor, $now->modify('+1 millisecond'), $context);
            $events[] = $this->event(OpusStepEvent::STEP_FINISHED, $job, $step, $context);

            if ($this->updateJobStatus($job, $sorted, $actor, $now->modify('+2 milliseconds'), $context) === JobStatus::DONE) {
                $events[] = $this->event(OpusStepEvent::JOB_FINISHED, $job, null, $context);
            }

            return $events;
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
        $this->ldOpusLogRepository->create([[
            'id' => Uuid::randomHex(),
            'jobId' => $job->getId(),
            'jobStepId' => $step?->getId(),
            'stationId' => $step?->getStationId(),
            'stationName' => $step?->getStation()?->getName(),
            'action' => $action,
            'oldValue' => $oldValue,
            'newValue' => $newValue,
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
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

    private function event(string $name, OpusJobEntity $job, ?OpusJobStepEntity $step, Context $context): OpusStepEvent
    {
        $customer = $job->getOrder()?->getOrderCustomer();

        return OpusStepEvent::create($name, $job->getId(), $job->getJobNumber(), $job->getOrderId(), $job->getOrderLineItemId(), $step?->getId(), $step?->getStationId(), $context, [
            'lineItemLabel' => $job->getLabel(),
            'jobStatus' => $job->getStatus(),
            'stationName' => $step?->getStation()?->getName(),
            'blockReason' => $name === OpusStepEvent::STEP_BLOCKED ? $step?->getBlockReason() : null,
            'note' => $step?->getNote(),
            'salesChannelId' => $job->getOrder()?->getSalesChannelId(),
            'customerEmail' => $customer?->getEmail(),
            'customerName' => $customer !== null ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : null,
        ]);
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
}
