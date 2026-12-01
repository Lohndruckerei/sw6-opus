<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Ereignis der Produktion (KONZEPT 5): opus.job.created, opus.job.started, opus.step.started, opus.step.finished,
 * opus.job.finished.
 * Andere Plugins (Ordo) hören auf den Namen; Felder sind nur IDs und Nummern, keine Preise.
 * Die Anbindung an den Flow Builder folgt in einem eigenen Schritt.
 */
class OpusStepEvent extends Event implements ShopwareEvent
{
    public const JOB_CREATED = 'opus.job.created';
    /** erster Schritt nach der Datenprüfung begonnen: ab jetzt Datentausch nur noch über die Klärung (Q31) */
    public const JOB_STARTED = 'opus.job.started';
    public const STEP_STARTED = 'opus.step.started';
    public const STEP_FINISHED = 'opus.step.finished';
    /** Schritt angehalten (Datentausch, später „Problem melden“) */
    public const STEP_BLOCKED = 'opus.step.blocked';
    /** Schritt wieder freigegeben */
    public const STEP_UNBLOCKED = 'opus.step.unblocked';
    public const JOB_FINISHED = 'opus.job.finished';

    public function __construct(
        private readonly string $name,
        private readonly string $jobId,
        private readonly string $jobNumber,
        private readonly string $orderId,
        private readonly string $orderLineItemId,
        private readonly ?string $stepId,
        private readonly ?string $stationId,
        private readonly Context $context,
    ) {
    }

    public function getName(): string { return $this->name; }
    public function getJobId(): string { return $this->jobId; }
    public function getJobNumber(): string { return $this->jobNumber; }
    public function getOrderId(): string { return $this->orderId; }
    public function getOrderLineItemId(): string { return $this->orderLineItemId; }
    public function getStepId(): ?string { return $this->stepId; }
    public function getStationId(): ?string { return $this->stationId; }
    public function getContext(): Context { return $this->context; }
}
