<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Ereignis der Produktion (KONZEPT 5): opus.job.created, opus.job.started, opus.job.finished, opus.step.started,
 * opus.step.finished, opus.step.blocked, opus.step.unblocked.
 *
 * - Andere Plugins (Ordo) hören auf den Namen und lesen die Getter (IDs und Nummern, keine Preise).
 * - Im Flow Builder auswählbar (FlowEventCollectorSubscriber): Daten `order` (Bestellung) und `opus`
 *   (jobId, jobNumber, lineItemId, lineItemLabel, jobStatus, stepId, stationId, stationName, blockReason,
 *   blockReasonCode, note);
 *   „E-Mail versenden“ geht standardmäßig an den Kunden der Bestellung, eigene Empfänger (z. B. Kundenservice) im Flow.
 *
 * Erzeugen über create(); je Name gibt es eine eigene Klasse (Shopware liest den Namen aus der Klasse).
 */
class OpusStepEvent extends Event implements ShopwareEvent, FlowEventAware, OrderAware, MailAware, ScalarValuesAware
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

    public const CLASSES = [
        self::JOB_CREATED => JobCreatedEvent::class,
        self::JOB_STARTED => JobStartedEvent::class,
        self::JOB_FINISHED => JobFinishedEvent::class,
        self::STEP_STARTED => StepStartedEvent::class,
        self::STEP_FINISHED => StepFinishedEvent::class,
        self::STEP_BLOCKED => StepBlockedEvent::class,
        self::STEP_UNBLOCKED => StepUnblockedEvent::class,
    ];

    /**
     * @param array<string, mixed> $details lineItemLabel, jobStatus, stationName, blockReason, note,
     *                                      salesChannelId, customerEmail, customerName
     */
    public function __construct(
        private readonly string $name,
        private readonly string $jobId,
        private readonly string $jobNumber,
        private readonly string $orderId,
        private readonly string $orderLineItemId,
        private readonly ?string $stepId,
        private readonly ?string $stationId,
        private readonly Context $context,
        private readonly array $details = [],
    ) {
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function create(string $name, string $jobId, string $jobNumber, string $orderId, string $orderLineItemId, ?string $stepId, ?string $stationId, Context $context, array $details = []): self
    {
        $class = self::CLASSES[$name] ?? self::class;

        return new $class($name, $jobId, $jobNumber, $orderId, $orderLineItemId, $stepId, $stationId, $context, $details);
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('opus', new ObjectType());
    }

    public function getName(): string { return $this->name; }
    public function getJobId(): string { return $this->jobId; }
    public function getJobNumber(): string { return $this->jobNumber; }
    public function getOrderId(): string { return $this->orderId; }
    public function getOrderLineItemId(): string { return $this->orderLineItemId; }
    public function getStepId(): ?string { return $this->stepId; }
    public function getStationId(): ?string { return $this->stationId; }
    public function getContext(): Context { return $this->context; }

    public function getSalesChannelId(): ?string
    {
        return \is_string($this->details['salesChannelId'] ?? null) ? $this->details['salesChannelId'] : null;
    }

    public function getMailStruct(): MailRecipientStruct
    {
        $email = $this->details['customerEmail'] ?? null;

        return new MailRecipientStruct(\is_string($email) && $email !== '' ? [$email => (string) ($this->details['customerName'] ?? '')] : []);
    }

    /**
     * Werte für Vorlagen im Flow Builder ({{ opus.jobNumber }}, {{ opus.stationName }} …).
     *
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['opus' => [
            'jobId' => $this->jobId,
            'jobNumber' => $this->jobNumber,
            'lineItemId' => $this->orderLineItemId,
            'lineItemLabel' => $this->details['lineItemLabel'] ?? null,
            'jobStatus' => $this->details['jobStatus'] ?? null,
            'stepId' => $this->stepId,
            'stationId' => $this->stationId,
            'stationName' => $this->details['stationName'] ?? null,
            'blockReason' => $this->details['blockReason'] ?? null,
            'blockReasonCode' => $this->details['blockReasonCode'] ?? null,
            'note' => $this->details['note'] ?? null,
        ]];
    }
}
