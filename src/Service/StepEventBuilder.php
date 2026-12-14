<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Core\Content\Station\StatusMark;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Shopware\Core\Framework\Context;

/**
 * Baut Ereignisse in Vertragsform (events.schema.json) für StepService und den Sammelversand (0.12).
 * 0.12: an der Station „Versand“ tragen ready/started/finished die Sendungsgruppe (shipmentGroup).
 */
class StepEventBuilder
{
    /** Felder, die ein Aufrufer setzen bzw. überschreiben darf */
    private const EXTRA = ['blockReason', 'blockReasonCode', 'cancelReason', 'cancelReasonCode', 'haltedStepId', 'reroute', 'statusKey', 'statusLabel', 'shipmentGroup', 'note', 'holdJob', 'text', 'workspaceId', 'eventId', 'gang'];

    /** 0.18: eventId von Ordo für das erste passende Ereignis eines Vorgangs (ordo.position_path.execute) */
    private ?string $claimedEventId = null;

    /** @var list<string> */
    private array $claimedNames = [];

    /** 0.21: Sammelform, deren gemeinsame Aktion gerade läuft (gang.joint true) */
    private ?string $jointGangId = null;

    /** 0.21: lineItemId der Position, an der Ordo die Sammelform gemeldet hat (gang.triggeredBy) */
    private ?string $jointTriggeredBy = null;

    public function __construct(
        private readonly ShipmentGroupReader $shipmentGroupReader,
        private readonly ?GangReader $gangReader = null,
    ) {
    }

    /**
     * 0.21: Ereignisse von Mitgliedern dieser Sammelform tragen gang.joint true, bis null gesetzt wird.
     */
    public function jointGang(?string $gangId, ?string $triggeredBy = null): void
    {
        $this->jointGangId = $gangId;
        $this->jointTriggeredBy = $gangId !== null ? $triggeredBy : null;
    }

    /**
     * 0.18: Das nächste Ereignis mit einem dieser Namen trägt $eventId (Ordo fasst es mit seinem path_*-Eintrag zu einem
     * Protokolleintrag zusammen). null hebt auf. Gilt genau einmal.
     *
     * @param list<string> $names
     */
    public function claimEventId(?string $eventId, array $names = []): void
    {
        $this->claimedEventId = $eventId !== null && preg_match('/^[0-9a-f]{32}$/', $eventId) === 1 ? $eventId : null;
        $this->claimedNames = $names;
    }

    /**
     * @param array<string, mixed> $extra z. B. aufgehobener Halt (unblocked), Abbruchgrund (job.cancelled), shipmentGroup
     */
    public function build(string $name, OpusJobEntity $job, ?OpusJobStepEntity $step, Context $context, Actor $actor, \DateTimeImmutable $at, array $extra = []): OpusStepEvent
    {
        if ($this->claimedEventId !== null && \in_array($name, $this->claimedNames, true) && !isset($extra['eventId'])) {
            $extra['eventId'] = $this->claimedEventId;
            $this->claimedEventId = null;
        }
        $customer = $job->getOrder()?->getOrderCustomer();
        $jobEvent = \in_array($name, [OpusStepEvent::JOB_CREATED, OpusStepEvent::JOB_FINISHED, OpusStepEvent::JOB_CANCELLED], true);
        $step = $jobEvent ? null : $step;
        $mark = match ($name) {
            OpusStepEvent::STEP_STARTED, OpusStepEvent::JOB_STARTED => StatusMark::normalize($step?->getStation()?->getStatusOnStart()),
            OpusStepEvent::STEP_FINISHED => StatusMark::normalize($step?->getStation()?->getStatusOnFinish()),
            default => null,
        };
        $halt = \in_array($name, [OpusStepEvent::STEP_BLOCKED, OpusStepEvent::STEP_PROBLEM_REPORTED], true);
        $code = $halt ? ($extra['blockReasonCode'] ?? $step?->getBlockReasonCode()) : null;
        if (!\array_key_exists('shipmentGroup', $extra) && $step !== null && $step->getStation()?->getCode() === StationCode::SHIPPING
            && \in_array($name, [OpusStepEvent::STEP_READY, OpusStepEvent::STEP_STARTED, OpusStepEvent::STEP_FINISHED], true)) {
            $extra['shipmentGroup'] = $this->shipmentGroupReader->eventGroupForStep($job->getId(), $step->getId());
        }

        // 0.21: Sammelform eines aktiven Mitglieds
        if (!\array_key_exists('gang', $extra) && $this->gangReader !== null) {
            $active = $this->gangReader->activeForJobs([$job->getId()])[$job->getId()] ?? null;
            $extra['gang'] = $active === null ? null : [
                'gangId' => $active['gangId'],
                'number' => $active['number'],
                'share' => $active['share'],
                'areaSqm' => $active['areaSqm'],
                'jobCount' => max(1, $active['jobCount']),
                'joint' => $joint = $this->jointGangId !== null && $this->jointGangId === $active['gangId'],
                'triggeredBy' => $joint ? $this->jointTriggeredBy : null,
            ];
        }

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
            'shipmentGroup' => null,
            'gang' => null,
            // 0.14
            ...JobNumber::fields($job->getBaseNumber(), $job->getKind(), $job->getCounter(), $job->getComplaintId()),
            'version' => $job->getVersion(),
        ], array_intersect_key($extra, array_flip(self::EXTRA))));
    }
}
