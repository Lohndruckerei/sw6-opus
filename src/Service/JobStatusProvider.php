<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Service\Gang\GangReader;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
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
 * Eintrag (Vertrag 0.6, schema/job-status.schema.json#/$defs/entry): {lineItemId, jobId, jobNumber, status, started,
 * currentStation: ?{id, name, shortName}, startedAt, statusKey, statusLabel, blocked, cancelled, finishedAt, updatedAt}
 * - started/startedAt: erster Schritt nach der Datenprüfung begonnen (wie opus.job.started); Zeiten ISO 8601
 * - currentStation: wo der Job gerade liegt, null wenn fertig oder abgebrochen
 * - statusKey/statusLabel: zuletzt gemeldeter Stand (jüngstes opus.step.started/finished mit Stand)
 * - blocked: angehaltener Schritt mit Grund und customerActionRequired; cancelled: Abbruchgrund
 * - updatedAt: jüngster Protokolleintrag des Jobs
 */
class JobStatusProvider
{
    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly Connection $connection,
        private readonly ?GangReader $gangReader = null,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forLineItem(string $orderLineItemId, Context $context): ?array
    {
        if (!Uuid::isValid($orderLineItemId)) {
            return null;
        }

        return $this->load(new EqualsFilter('orderLineItemId', $orderLineItemId), $context)[strtolower($orderLineItemId)] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forOrder(string $orderId, Context $context): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        $entries = array_values($this->load(new EqualsFilter('orderId', $orderId), $context));
        // nach Position der Bestellung (Jobnummer „{Bestellnummer} - {Position}“, natürlich sortiert)
        usort($entries, static fn (array $a, array $b) => strnatcmp((string) $a['jobNumber'], (string) $b['jobNumber']));

        return $entries;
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
        $criteria->addAssociation('steps.process');
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));

        /** @var OpusJobCollection $jobs */
        $jobs = $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->getEntities());

        $winners = [];
        foreach ($jobs as $job) {
            // 0.14: Ersatz-Jobs (ND, REKLA, eigene Arten) zählen nicht – der Stand bleibt der der normalen Produktion
            if ($job->getKind() !== null) {
                continue;
            }
            $key = strtolower($job->getOrderLineItemId());
            $existing = $winners[$key] ?? null;
            // neuester nicht abgebrochener Job gewinnt; abgebrochene nur, wenn es nichts anderes gibt
            if ($existing !== null && ($existing->getStatus() !== JobStatus::CANCELLED || $job->getStatus() === JobStatus::CANCELLED)) {
                continue;
            }
            $winners[$key] = $job;
        }
        $updated = $this->lastLog(array_values(array_map(static fn (OpusJobEntity $j) => $j->getId(), $winners)));
        // 0.21: aktive Sammelform je Position
        $gangs = $this->gangReader?->activeForJobs(array_values(array_map(static fn (OpusJobEntity $j) => $j->getId(), $winners))) ?? [];

        return array_map(fn (OpusJobEntity $job) => $this->entry($job, $updated[$job->getId()] ?? null)
            + ['gang' => isset($gangs[$job->getId()]) ? ['gangId' => $gangs[$job->getId()]['gangId'], 'number' => $gangs[$job->getId()]['number']] : null], $winners);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(OpusJobEntity $job, ?string $lastLog): array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $startedAt = StepFlow::productionStartedAt($sorted);
        $finished = \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true);
        $currentStep = $finished ? null : StepFlow::current($sorted);
        $current = $currentStep?->getStation();
        $process = $currentStep?->getProcess();

        return [
            'lineItemId' => $job->getOrderLineItemId(),
            'jobId' => $job->getId(),
            'jobNumber' => $job->getJobNumber(),
            'status' => $job->getStatus(),
            'started' => $startedAt !== null,
            'currentStation' => $current !== null ? ['id' => $current->getId(), 'name' => $current->getName(), 'shortName' => $current->getShortName()] : null,
            'startedAt' => OpusTime::dateTime($startedAt),
            // 0.7: Prozess des aktuellen Schritts (auch ohne Maschine; Name in de-DE wie die Ereignisse)
            'currentProcess' => $process !== null ? ['id' => $process->getId(), 'label' => $process->getName()] : null,
            ...self::reported($sorted),
            'blocked' => self::blocked($sorted),
            'cancelled' => $job->getStatus() === JobStatus::CANCELLED ? [
                'cancelReasonCode' => $job->getCancelReasonCode(),
                'cancelReason' => $job->getCancelReason(),
                'cancelledAt' => OpusTime::dateTime($job->getCancelledAt()),
            ] : null,
            'finishedAt' => $job->getStatus() === JobStatus::DONE ? OpusTime::dateTime($job->getFinishedAt()) : null,
            'updatedAt' => OpusTime::dateTime($lastLog !== null ? new \DateTimeImmutable($lastLog, new \DateTimeZone('UTC')) : ($job->getUpdatedAt() ?? $job->getCreatedAt())),
            // 0.8: mindestens einmal umgeleitet („verlässt den geplanten Weg“)
            'offRoute' => $job->getOffRoute() !== null,
            // 0.14
            ...JobNumber::fields($job->getBaseNumber(), $job->getKind(), $job->getCounter(), $job->getComplaintId()),
            'version' => $job->getVersion(),
        ];
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array{statusKey: ?string, statusLabel: ?string}
     */
    private static function reported(array $sorted): array
    {
        $latest = null;
        foreach ($sorted as $step) {
            if ($step->getStatusKey() !== null && $step->getStatusAt() !== null && ($latest === null || $step->getStatusAt() > $latest->getStatusAt())) {
                $latest = $step;
            }
        }

        return ['statusKey' => $latest?->getStatusKey(), 'statusLabel' => $latest !== null ? ($latest->getStatusLabel() ?? $latest->getStatusKey()) : null];
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array<string, mixed>|null
     */
    private static function blocked(array $sorted): ?array
    {
        foreach ($sorted as $step) {
            if ($step->getStatus() === StepStatus::BLOCKED) {
                $code = $step->getBlockReasonCode();

                return [
                    'stepId' => $step->getId(),
                    'stationId' => $step->getStationId(),
                    'blockReasonCode' => $code,
                    'blockReason' => (string) ($step->getBlockReason() ?? ''),
                    'customerActionRequired' => BlockReason::customerActionRequired($code),
                    'blockedAt' => OpusTime::dateTime($step->getBlockedAt() ?? $step->getUpdatedAt() ?? $step->getCreatedAt()),
                ];
            }
        }

        return null;
    }

    /**
     * @param list<string> $jobIds
     *
     * @return array<string, string> jobId → jüngster Protokolleintrag (UTC, Speicherformat)
     */
    private function lastLog(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }

        return array_map('strval', $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(job_id)), MAX(created_at) FROM ld_opus_log WHERE job_id IN (:ids) GROUP BY job_id',
            ['ids' => array_map(Uuid::fromHexToBytes(...), $jobIds)],
            ['ids' => ArrayParameterType::BINARY],
        ));
    }
}
