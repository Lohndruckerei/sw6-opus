<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stand der internen Produktion je Position, lesend für Ordo (Kundenservice) und Proba (Datentausch, Q31).
 * INTEGRATION „Proba → Opus“, Zeile Rückmeldung. Keine Preise.
 *
 * Je Position zählt der neueste nicht abgebrochene Job; gibt es nur abgebrochene, der neueste davon.
 *
 * Eintrag: {lineItemId, jobId, jobNumber, status, started, currentStation: ?{id, name, shortName}, startedAt}
 * - started/startedAt: erster Schritt nach der Datenprüfung begonnen (wie opus.job.started); startedAt ISO 8601
 * - currentStation: wo der Job gerade liegt, null wenn fertig oder abgebrochen
 */
class JobStatusProvider
{
    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     */
    public function __construct(private readonly EntityRepository $ldOpusJobRepository)
    {
    }

    /**
     * @return array{lineItemId: string, jobId: string, jobNumber: string, status: string, started: bool, currentStation: ?array{id: string, name: string, shortName: string}, startedAt: ?string}|null
     */
    public function forLineItem(string $orderLineItemId, Context $context): ?array
    {
        if (!Uuid::isValid($orderLineItemId)) {
            return null;
        }

        return $this->load(new EqualsFilter('orderLineItemId', $orderLineItemId), $context)[strtolower($orderLineItemId)] ?? null;
    }

    /**
     * @return list<array{lineItemId: string, jobId: string, jobNumber: string, status: string, started: bool, currentStation: ?array{id: string, name: string, shortName: string}, startedAt: ?string}>
     */
    public function forOrder(string $orderId, Context $context): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        return array_values($this->load(new EqualsFilter('orderId', $orderId), $context));
    }

    /**
     * Für mehrere Positionen auf einmal (z. B. Auftragsliste in Ordo).
     *
     * @param list<string> $orderLineItemIds
     *
     * @return array<string, array<string, mixed>> lineItemId → Eintrag
     */
    public function forLineItems(array $orderLineItemIds, Context $context): array
    {
        $ids = array_values(array_filter($orderLineItemIds, static fn ($id) => \is_string($id) && Uuid::isValid($id)));

        return $ids === [] ? [] : $this->load(new EqualsAnyFilter('orderLineItemId', $ids), $context);
    }

    /**
     * @return array<string, array<string, mixed>> lineItemId → Eintrag
     */
    private function load(EqualsFilter|EqualsAnyFilter $filter, Context $context): array
    {
        $criteria = (new Criteria())->addFilter($filter);
        $criteria->addAssociation('steps.station');
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));

        /** @var OpusJobCollection $jobs */
        $jobs = $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->getEntities());

        $result = [];
        foreach ($jobs as $job) {
            $key = strtolower($job->getOrderLineItemId());
            $existing = $result[$key] ?? null;
            // neuester nicht abgebrochener Job gewinnt; abgebrochene nur, wenn es nichts anderes gibt
            if ($existing !== null && ($existing['status'] !== JobStatus::CANCELLED || $job->getStatus() === JobStatus::CANCELLED)) {
                continue;
            }
            $result[$key] = $this->entry($job);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(OpusJobEntity $job): array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $startedAt = StepFlow::productionStartedAt($sorted);
        $finished = \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true);
        $current = $finished ? null : StepFlow::current($sorted)?->getStation();

        return [
            'lineItemId' => $job->getOrderLineItemId(),
            'jobId' => $job->getId(),
            'jobNumber' => $job->getJobNumber(),
            'status' => $job->getStatus(),
            'started' => $startedAt !== null,
            'currentStation' => $current !== null ? ['id' => $current->getId(), 'name' => $current->getName(), 'shortName' => $current->getShortName()] : null,
            'startedAt' => OpusTime::dateTime($startedAt),
        ];
    }
}
