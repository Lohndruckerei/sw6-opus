<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\RerouteReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Lohndruckerei\Opus\Service\StepFlow;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * 0.21 (README „Sammelformen“ §5): Ein Mitglied verlässt die Sammelform automatisch, wenn sein Job abgebrochen,
 * umgeleitet bzw. verschoben (auch Ordos back/move, Neustart ab RIP) oder sein aktueller Schritt übersprungen wird,
 * und bei einem Datentausch (Proba: neue Daten, die Sammelform würde alte drucken). Nach opus.job.finished wird
 * die Sammelform geschlossen, wenn alle Mitglieder fertig sind. Fehler gehen ins Log, der Vorgang bricht nie ab.
 */
class GangSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly GangService $gangService,
        private readonly GangReader $gangReader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            OpusStepEvent::JOB_CANCELLED => 'onCancelled',
            OpusStepEvent::STEP_REROUTED => 'onRerouted',
            OpusStepEvent::STEP_SKIPPED => 'onSkipped',
            OpusStepEvent::STEP_BLOCKED => 'onBlocked',
            OpusStepEvent::JOB_FINISHED => 'onFinished',
        ];
    }

    public function onCancelled(OpusStepEvent $event): void
    {
        $values = $event->getValues()['opus'];
        $this->leave($event, ($values['cancelReason'] ?? null) ?: 'Arbeitsauftrag abgebrochen');
    }

    public function onRerouted(OpusStepEvent $event): void
    {
        $values = $event->getValues()['opus'];
        if (($values['gang']['joint'] ?? false) === true) {
            return; // 0.31: die ganze Sammelform wechselt gemeinsam die Maschine
        }
        $reason = $values['reroute']['reason'] ?? null;
        $this->leave($event, RerouteReason::append('Verschoben', \is_string($reason) ? $reason : null));
    }

    public function onSkipped(OpusStepEvent $event): void
    {
        // nur, wenn der übersprungene Schritt der aktuelle war (ein späterer Schritt ändert am gemeinsamen Lauf nichts)
        $stepId = $event->getStepId();
        if ($stepId === null || $this->gangReader->activeForJobs([$event->getJobId()]) === []) {
            return;
        }
        $job = $this->gangReader->loadJobs([$event->getJobId()], $event->getContext())->get($event->getJobId());
        if ($job === null) {
            return;
        }
        foreach (StepFlow::sorted($job->getSteps() ?? []) as $step) {
            if ($step->getId() === $stepId) {
                break;
            }
            if (!\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                return;
            }
        }
        $values = $event->getValues()['opus'];
        $this->leave($event, 'Übersprungen' . (\is_string($values['skipReason'] ?? null) ? ': ' . $values['skipReason'] : ''));
    }

    public function onBlocked(OpusStepEvent $event): void
    {
        if (($event->getValues()['opus']['blockReasonCode'] ?? null) === BlockReason::EXCHANGE) {
            $this->leave($event, 'Datentausch angefordert – neue Druckdaten');
        }
    }

    public function onFinished(OpusStepEvent $event): void
    {
        try {
            $gangId = $this->gangService->openGangOfJob($event->getJobId());
            if ($gangId !== null) {
                $this->gangService->closeIfDone($gangId);
            }
        } catch (\Throwable $e) {
            $this->logger->error('LdOpus: Sammelform nach opus.job.finished nicht geschlossen: ' . $e->getMessage(), ['jobId' => $event->getJobId()]);
        }
    }

    private function leave(OpusStepEvent $event, string $reason): void
    {
        try {
            $a = $event->getActor();
            $actor = new Actor((string) ($a['type'] ?? 'system'), (string) ($a['name'] ?? 'Automatik'), $a['userId'] ?? null);
            $this->gangService->leaveAutomatically($event->getJobId(), $reason, $actor, $event->getContext());
        } catch (\Throwable $e) {
            $this->logger->error('LdOpus: Job nicht aus der Sammelform gelöst: ' . $e->getMessage(), ['jobId' => $event->getJobId(), 'event' => $event->getName()]);
        }
    }
}
