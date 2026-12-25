<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

use Lohndruckerei\Opus\Service\OpusTime;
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
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Ereignis der Produktion (KONZEPT 5, Vertrag 0.6 schema/events.schema.json): opus.job.created, opus.job.started,
 * opus.job.finished, opus.job.cancelled, opus.step.ready, opus.step.started, opus.step.finished, opus.step.skipped,
 * opus.step.blocked, opus.step.unblocked, opus.step.problem_reported; 0.8: opus.step.rerouted;
 * 0.31: opus.route.changed, opus.order.deviation_changed.
 *
 * - 0.8: jedes Ereignis trägt eine eigene eventId (bei erneuter Zustellung desselben Objekts dieselbe).
 *
 * - Andere Plugins (Ordo) hören auf den Namen und lesen getValues()['opus'] bzw. die Getter (IDs und Nummern, keine Preise).
 * - Im Flow Builder auswählbar (FlowEventCollectorSubscriber): Daten `order` (Bestellung) und `opus`
 *   (Felder wie events.schema.json: occurredAt, actor, jobId, jobNumber, orderId, lineItemId, lineItemLabel, jobStatus,
 *   stepId, stationId, stationName, statusKey, statusLabel, blockReason, blockReasonCode, customerActionRequired, note,
 *   skipReason, cancelReason, cancelReasonCode, haltedStepId; 0.14 baseNumber, kind, counter, complaintId, version; 0.20 quantity);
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
    /** Schritt angehalten (Problem melden, Datentausch mit Proba, Abbruch nicht) */
    public const STEP_BLOCKED = 'opus.step.blocked';
    /** Schritt wieder freigegeben */
    public const STEP_UNBLOCKED = 'opus.step.unblocked';
    public const JOB_FINISHED = 'opus.job.finished';
    /** 0.6: Job abgebrochen (Ordo: Umleitung weg von INTERN bzw. Storno) */
    public const JOB_CANCELLED = 'opus.job.cancelled';
    /** 0.6: ein wartender Schritt ist dran */
    public const STEP_READY = 'opus.step.ready';
    /** 0.6: Schritt übersprungen (Planer) */
    public const STEP_SKIPPED = 'opus.step.skipped';
    /** 0.6: nur „Problem melden“ am Arbeitsplatz, direkt nach opus.step.blocked (Flow-Vorlage Kundenservice) */
    public const STEP_PROBLEM_REPORTED = 'opus.step.problem_reported';
    /** 0.8: umgeleitet bzw. verschoben (Ausgangsschritt; Ziel in reroute) */
    public const STEP_REROUTED = 'opus.step.rerouted';
    /** 0.31: Produktionsweg geplant oder Maschine gewechselt (route) */
    public const ROUTE_CHANGED = 'opus.route.changed';
    /** 0.31: Abweichung von der Bestellung gemeldet, geändert oder zurückgenommen (deviation) */
    public const DEVIATION_CHANGED = 'opus.order.deviation_changed';
    /** Ereignisse am Job, ohne Schritt und Station */
    public const JOB_EVENTS = [self::JOB_CREATED, self::JOB_FINISHED, self::JOB_CANCELLED, self::ROUTE_CHANGED, self::DEVIATION_CHANGED];

    public const CLASSES = [
        self::JOB_CREATED => JobCreatedEvent::class,
        self::JOB_STARTED => JobStartedEvent::class,
        self::JOB_FINISHED => JobFinishedEvent::class,
        self::STEP_STARTED => StepStartedEvent::class,
        self::STEP_FINISHED => StepFinishedEvent::class,
        self::STEP_BLOCKED => StepBlockedEvent::class,
        self::STEP_UNBLOCKED => StepUnblockedEvent::class,
        self::JOB_CANCELLED => JobCancelledEvent::class,
        self::STEP_READY => StepReadyEvent::class,
        self::STEP_SKIPPED => StepSkippedEvent::class,
        self::STEP_PROBLEM_REPORTED => StepProblemReportedEvent::class,
        self::STEP_REROUTED => StepReroutedEvent::class,
        self::ROUTE_CHANGED => RouteChangedEvent::class,
        self::DEVIATION_CHANGED => OrderDeviationChangedEvent::class,
    ];

    /** Felder aus $details, die getValues() weitergibt (events.schema.json) */
    private const VALUE_FIELDS = [
        'lineItemLabel', 'jobStatus', 'stationName', 'statusKey', 'statusLabel', 'blockReason', 'blockReasonCode',
        'customerActionRequired', 'note', 'skipReason', 'cancelReason', 'cancelReasonCode', 'haltedStepId',
        // 0.7: Prozess des Schritts (bei Schritt ohne Maschine sind stationId und stationName null)
        'processId', 'processName',
        // 0.8: nur bei opus.step.rerouted (sonst null)
        'reroute',
        // 0.18: nur bei opus.step.problem_reported (sonst null)
        'holdJob', 'text', 'workspaceId',
        // 0.14: Nummernschema (Grundnummer, Art, Zähler, Reklamation) und Datenversion; vor 0.14 null
        'baseNumber', 'kind', 'counter', 'complaintId', 'version',
        // 0.20: Stückzahl des neuen Jobs, nur bei opus.job.created (sonst null)
        'quantity',
        // 0.21: Sammelform eines aktiven Mitglieds (sonst null)
        'gang',
        // 0.31: nur bei opus.route.changed bzw. opus.order.deviation_changed (sonst null)
        'route', 'deviation',
    ];

    private readonly string $eventId;

    /**
     * @param array<string, mixed> $details occurredAt (\DateTimeInterface), actor ({type, name, userId}), VALUE_FIELDS,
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
        $this->eventId = \is_string($details['eventId'] ?? null) ? $details['eventId'] : Uuid::randomHex();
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
    /** 0.8: eindeutige ID dieses Ereignisses (32 Hex-Zeichen klein) */
    public function getEventId(): string { return $this->eventId; }

    /**
     * 0.6: Zeitpunkt der Änderung (gleich dem Protokolleintrag).
     */
    public function getOccurredAt(): \DateTimeImmutable
    {
        $at = $this->details['occurredAt'] ?? null;

        return $at instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($at) : new \DateTimeImmutable();
    }

    /**
     * 0.6: wer ausgelöst hat.
     *
     * @return array{type: string, name: string, userId: ?string}
     */
    public function getActor(): array
    {
        $actor = $this->details['actor'] ?? null;

        return \is_array($actor) && isset($actor['type'], $actor['name'])
            ? ['type' => (string) $actor['type'], 'name' => (string) $actor['name'], 'userId' => $actor['userId'] ?? null]
            : ['type' => 'system', 'name' => 'Automatik', 'userId' => null];
    }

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
        $values = [
            'name' => $this->name,
            'eventId' => $this->eventId,
            'occurredAt' => OpusTime::dateTime($this->getOccurredAt()),
            'actor' => $this->getActor(),
            'jobId' => $this->jobId,
            'jobNumber' => $this->jobNumber,
            'orderId' => $this->orderId,
            'lineItemId' => $this->orderLineItemId,
            'stepId' => $this->stepId,
            'stationId' => $this->stationId,
        ];
        foreach (self::VALUE_FIELDS as $field) {
            $values[$field] = $this->details[$field] ?? null;
        }

        return ['opus' => $values];
    }
}
