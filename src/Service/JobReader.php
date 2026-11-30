<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogEntity;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesedienst für den Arbeitsplatz: liefert Arrays genau in Vertragsform (docs/contract/schema).
 * Preise, EK und Marge kommen nie vor.
 */
class JobReader
{
    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * Job-Akte (admin-job.schema.json).
     *
     * @return array<string, mixed>
     */
    public function job(string $jobId, Context $context): array
    {
        $job = $this->load($jobId, $context);
        if ($job === null) {
            throw OpusException::jobNotFound($jobId, $this->actorResolver->resolve($context)->german);
        }

        return $this->format($job, $context);
    }

    /**
     * Job mit allem, was die Akte braucht. Ohne Rechteprüfung auf Entity-Ebene (die macht der Controller).
     */
    public function load(string $jobId, Context $context): ?OpusJobEntity
    {
        if (!Uuid::isValid($jobId)) {
            return null;
        }
        $criteria = new Criteria([$jobId]);
        $criteria->addAssociation('steps.station');
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');
        $criteria->getAssociation('steps')->addSorting(new FieldSorting('position'));
        $criteria->getAssociation('logs')->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));

        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->first());
    }

    /**
     * @return array<string, mixed>
     */
    public function format(OpusJobEntity $job, Context $context): array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $ready = StepFlow::readiness($sorted);
        $current = StepFlow::current($sorted);

        $steps = [];
        foreach ($sorted as $index => $step) {
            $steps[] = $this->formatStep($step, $index + 1, $ready[$step->getId()], $job->getStatus());
        }

        $logs = [];
        foreach ($job->getLogs() ?? [] as $log) {
            $logs[] = $this->formatLog($log);
        }
        // Sortierung der Assoziation ist nicht garantiert, wenn die Logs nachgeladen werden
        usort($logs, static fn (array $a, array $b) => strcmp($b['_sort'], $a['_sort']));
        $logs = array_map(static function (array $l) { unset($l['_sort']); return $l; }, $logs);

        return [
            'id' => $job->getId(),
            'jobNumber' => $job->getJobNumber(),
            'status' => $job->getStatus(),
            'order' => $this->formatOrder($job, $context),
            'customer' => $this->formatCustomer($job),
            'lineItem' => $this->formatLineItem($job),
            'dueDate' => OpusTime::date($job->getDueAt()),
            'urgency' => OpusTime::urgency($job->getDueAt()),
            'express' => $job->isExpress(),
            'priority' => $job->getPriority(),
            'currentStation' => $current?->getStation() ? $this->stationBrief($current->getStation()) : null,
            'currentStepId' => $current?->getId(),
            'createdAt' => OpusTime::dateTime($job->getCreatedAt()),
            'finishedAt' => OpusTime::dateTime($job->getFinishedAt()),
            'steps' => $steps,
            'log' => $logs,
        ];
    }

    /**
     * @return array{id: string, name: string, shortName: string, color: ?string, icon: ?string}
     */
    public function stationBrief(OpusStationEntity $station): array
    {
        return [
            'id' => $station->getId(),
            'name' => $station->getName(),
            'shortName' => $station->getShortName(),
            'color' => $station->getColor(),
            'icon' => $station->getIcon(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStep(OpusJobStepEntity $step, int $position, bool $ready, string $jobStatus): array
    {
        $station = $step->getStation();

        return [
            'id' => $step->getId(),
            'position' => $position,
            'station' => $station ? $this->stationBrief($station) : ['id' => $step->getStationId(), 'name' => '', 'shortName' => '', 'color' => null, 'icon' => null],
            'status' => $step->getStatus(),
            'ready' => $ready,
            'origin' => [
                'type' => $step->getOriginType(),
                'ruleId' => $step->getOriginRuleId(),
                'ruleName' => $step->getOriginRuleName(),
            ],
            'waitingSince' => $ready ? OpusTime::dateTime($step->getReadyAt()) : null,
            'startedAt' => OpusTime::dateTime($step->getStartedAt()),
            'startedBy' => self::actor($step->getStartedByType(), $step->getStartedByName(), $step->getStartedById()),
            'finishedAt' => OpusTime::dateTime($step->getFinishedAt()),
            'finishedBy' => self::actor($step->getFinishedByType(), $step->getFinishedByName(), $step->getFinishedById()),
            'note' => $step->getNote(),
            'blockReason' => $step->getBlockReason(),
            'allowedActions' => StepFlow::allowedActions($step, $ready, $jobStatus),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLog(OpusLogEntity $log): array
    {
        $created = $log->getCreatedAt();

        return [
            'action' => $log->getAction(),
            'stepId' => $log->getJobStepId(),
            'stationName' => $log->getStationName(),
            'actor' => self::actor($log->getActorType(), $log->getActorName(), $log->getUserId()) ?? Actor::system()->toArray(),
            'oldValue' => $log->getOldValue() ?: null,
            'newValue' => $log->getNewValue() ?: null,
            'reason' => $log->getReason(),
            'createdAt' => OpusTime::dateTime($created),
            '_sort' => $created ? $created->format('Y-m-d H:i:s.u') : '',
        ];
    }

    /**
     * @return array{type: string, name: string, userId: ?string}|null
     */
    private static function actor(?string $type, ?string $name, ?string $userId): ?array
    {
        if ($type === null) {
            return null;
        }

        return ['type' => $type, 'name' => $name ?? '', 'userId' => $userId];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOrder(OpusJobEntity $job, Context $context): array
    {
        $order = $job->getOrder();
        $source = $context->getSource();
        $mayOpenOrder = !$source instanceof AdminApiSource || $source->isAllowed('order:read');

        return [
            'id' => $job->getOrderId(),
            'orderNumber' => (string) $order?->getOrderNumber(),
            'orderDate' => OpusTime::dateTime($order?->getOrderDateTime()) ?? OpusTime::dateTime($job->getCreatedAt()),
            'adminUrl' => $mayOpenOrder ? '#/sw/order/detail/' . $job->getOrderId() : null,
        ];
    }

    /**
     * @return array{name: string, company: ?string, customerNumber: ?string}
     */
    private function formatCustomer(OpusJobEntity $job): array
    {
        $customer = $job->getOrder()?->getOrderCustomer();

        return [
            'name' => $customer ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : '',
            'company' => $customer?->getCompany() ?: null,
            'customerNumber' => $customer?->getCustomerNumber() ?: null,
        ];
    }

    /**
     * Konfiguration aus dem Schnappschuss am Job (Form wie im Vertrag: calculation, material, format, motifs, options).
     *
     * @return array<string, mixed>
     */
    private function formatLineItem(OpusJobEntity $job): array
    {
        $lineItem = $job->getOrderLineItem();
        $config = $job->getConfiguration() ?? [];

        return [
            'id' => $job->getOrderLineItemId(),
            'position' => $lineItem?->getPosition() ?: null,
            'label' => $job->getLabel() ?? $lineItem?->getLabel() ?? '',
            'quantity' => max(1, $job->getQuantity() ?? $lineItem?->getQuantity() ?? 1),
            'calculation' => self::keyLabel($config['calculation'] ?? null),
            'material' => self::keyLabel($config['material'] ?? null),
            'format' => isset($config['format']['widthMm'], $config['format']['heightMm'])
                ? ['widthMm' => $config['format']['widthMm'], 'heightMm' => $config['format']['heightMm']]
                : null,
            'motifs' => isset($config['motifs']) && (int) $config['motifs'] >= 1 ? (int) $config['motifs'] : null,
            'options' => array_values(array_map(
                static fn (array $o) => [
                    'group' => (string) ($o['group'] ?? ''),
                    'value' => (string) ($o['value'] ?? ''),
                    'groupLabel' => (string) ($o['groupLabel'] ?? $o['group'] ?? ''),
                    'valueLabel' => (string) ($o['valueLabel'] ?? $o['value'] ?? ''),
                ],
                array_filter($config['options'] ?? [], 'is_array'),
            )),
        ];
    }

    /**
     * @return array{key: string, label: string}|null
     */
    private static function keyLabel(mixed $value): ?array
    {
        if (!\is_array($value) || !isset($value['key'])) {
            return null;
        }

        return ['key' => (string) $value['key'], 'label' => (string) ($value['label'] ?? $value['key'])];
    }
}
