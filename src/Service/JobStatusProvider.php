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
        private readonly ?StepDurationEstimator $durationEstimator = null,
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
     * 0.29 (W2): gescannter Laufzettel-Code oder getippte Nummer → Einträge je Job (auch Ersatz-Jobs), höchstens 20,
     * genaue Jobnummer zuerst. Job-ID (QR), Jobnummer (Code 128), Grundnummer (auch ohne Leerzeichen), Bestellnummer.
     *
     * @return list<array<string, mixed>>
     */
    public function findByCode(string $code, Context $context): array
    {
        $code = trim(mb_substr($code, 0, 100));
        if (mb_strlen($code) < 2) {
            return [];
        }
        // Scanner können Großbuchstaben senden; Uuid::isValid kennt nur Kleinbuchstaben
        if (Uuid::isValid(strtolower($code))) {
            $ids = [strtolower($code)];
        } else {
            $parts = [
                'SELECT id, 0 AS rk FROM ld_opus_job WHERE job_number = :term',
                'SELECT j.id, 2 AS rk FROM `order` o JOIN ld_opus_job j ON j.order_id = o.id AND j.order_version_id = o.version_id WHERE o.order_number = :term',
            ];
            $params = ['term' => $code];
            $base = JobNumber::searchBase($code);
            if ($base !== null) {
                $parts[] = 'SELECT id, 1 AS rk FROM ld_opus_job WHERE base_number = :base';
                $params['base'] = JobNumber::base($base['orderNumber'], $base['position']);
            }
            $ids = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(m.id)) FROM (' . implode(' UNION ALL ', $parts) . ') m
                 JOIN ld_opus_job j ON j.id = m.id
                 GROUP BY m.id ORDER BY MIN(m.rk), MAX(j.created_at) DESC LIMIT 20',
                $params,
            );
        }
        if ($ids === []) {
            return [];
        }
        $entries = $this->entries(new EqualsAnyFilter('id', $ids), $context);
        $order = array_flip($ids);
        usort($entries, static fn (array $a, array $b) => ($order[$a['jobId']] ?? 99) <=> ($order[$b['jobId']] ?? 99));

        return $entries;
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
        return $this->complete($winners);
    }

    /**
     * 0.29: Einträge je Job (ohne Auswahl je Position), für findByCode.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(EqualsAnyFilter $filter, Context $context): array
    {
        $criteria = (new Criteria())->addFilter($filter);
        $criteria->addAssociation('steps.station');
        $criteria->addAssociation('steps.process');
        /** @var OpusJobCollection $jobs */
        $jobs = $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->getEntities());

        return array_values($this->complete($jobs->getElements()));
    }

    /**
     * @template K of array-key
     *
     * @param array<K, OpusJobEntity> $jobs
     *
     * @return array<K, array<string, mixed>>
     */
    private function complete(array $jobs): array
    {
        $jobIds = array_values(array_map(static fn (OpusJobEntity $j) => $j->getId(), $jobs));
        $updated = $this->lastLog($jobIds);
        // 0.21: aktive Sammelform je Position
        $gangs = $this->gangReader?->activeForJobs($jobIds) ?? [];

        return array_map(fn (OpusJobEntity $job) => $this->entry($job, $updated[$job->getId()] ?? null)
            + ['gang' => isset($gangs[$job->getId()]) ? ['gangId' => $gangs[$job->getId()]['gangId'], 'number' => $gangs[$job->getId()]['number']] : null]
            + ['remaining' => $this->remaining($job)], $jobs);
    }

    /**
     * 0.29 (W3): offene Arbeitsgänge mit geschätzter Dauer; null bei fertigem oder abgebrochenem Job.
     *
     * @return array<string, mixed>|null
     */
    private function remaining(OpusJobEntity $job): ?array
    {
        if ($this->durationEstimator === null || \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true)) {
            return null;
        }

        return $this->durationEstimator->remaining(StepFlow::sorted($job->getSteps() ?? []));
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
            // 0.31: offene Abweichungen von der Bestellung (Anweisungen stehen hier nie)
            'orderDeviations' => $job->getOrderDeviations(),
            // 0.32: Daran wird gerade gearbeitet (Ordo warnt vor „Zu mir holen“); null, solange der Schritt wartet oder angehalten ist
            'currentWork' => $currentStep?->getStatus() === StepStatus::IN_PROGRESS
                ? ['startedAt' => OpusTime::dateTime($currentStep->getStartedAt()), 'byName' => $currentStep->getStartedByName()] : null,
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
