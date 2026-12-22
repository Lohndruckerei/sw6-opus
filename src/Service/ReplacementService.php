<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\CancelReason;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobFile\JobFileKind;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * 0.14: Ersatz-Jobs (README „Ersatz produzieren“, „REKLA_-Job aus Ordo“, „Ersatz zurückgenommen“).
 *
 * - manual(): „Ersatz produzieren“ von Hand (ND oder eigene Art), ld_opus.planner.
 * - complaintRequested(): ordo.complaint.replacement_requested → REKLA-Job (nur target internal mit Mensura).
 * - complaintCancelled(): ordo.complaint.replacement_cancelled → abbrechen bzw. Warnung.
 *
 * Druckdaten: Dateien der zuletzt freigegebenen Version der Position werden in den neuen Job übernommen; gibt es keine,
 * steht der erste Schritt „Keine freigegebenen Druckdaten“ (data_missing) – ArtworkHandoverService gibt ihn bei
 * proba.artwork.released selbst frei.
 */
class ReplacementService
{
    public const ORDO = 'Ordo';
    public const CONFIG_COMPLAINT_EXPRESS = 'LdOpus.config.complaintExpress';
    private const ALLOWED_FIELDS = ['reason', 'quantity', 'kind', 'dueDate', 'express', 'expectedRevision'];

    public function __construct(
        private readonly JobService $jobService,
        private readonly StepService $stepService,
        private readonly JobReader $jobReader,
        private readonly JobKindService $jobKinds,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfig,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * POST job/{jobId}/replacement (admin-action.schema.json#/$defs/jobReplacement).
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> Akte des neuen Jobs
     */
    public function manual(string $jobId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $job = Uuid::isValid($jobId) ? $this->jobReader->load(strtolower($jobId), $context) : null;
        if ($job === null) {
            throw OpusException::jobNotFound($jobId, $german);
        }

        $errors = [];
        foreach (array_diff(array_keys($body), self::ALLOWED_FIELDS) as $key) {
            $errors[] = ['path' => (string) $key, 'message' => $german ? 'Unbekanntes Feld.' : 'Unknown field.'];
        }
        $reason = \is_string($body['reason'] ?? null) ? trim($body['reason']) : '';
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 1000) {
            $errors[] = ['path' => 'reason', 'message' => $german ? 'Bitte einen Grund angeben (3 bis 1000 Zeichen), z. B. „Fehldruck nach Abschluss bemerkt“.' : 'Please give a reason (3 to 1000 characters), e.g. “Misprint noticed after completion”.'];
        }
        $quantity = $body['quantity'] ?? null;
        if (!\is_int($quantity) || $quantity < 1 || $quantity > 1000000) {
            $errors[] = ['path' => 'quantity', 'message' => $german ? 'Menge: ganze Zahl ab 1 (Stück).' : 'Quantity: whole number from 1 (pieces).'];
        }
        $kind = $body['kind'] ?? null;
        $kind ??= JobNumber::ND;
        $kindRow = \is_string($kind) && preg_match(JobNumber::KIND_PATTERN, $kind) === 1 ? $this->jobKinds->get($kind) : null;
        if ($kind === JobNumber::REKLA || $kindRow === null || !(bool) $kindRow['active']) {
            $errors[] = ['path' => 'kind', 'message' => $kind === JobNumber::REKLA
                ? ($german ? 'REKLA-Arbeitsaufträge legt Ordo aus einer Reklamation an. Bitte eine andere Art wählen, z. B. ND.' : 'REKLA work orders are created by Ordo from a complaint. Please choose another kind, e.g. ND.')
                : ($german ? 'Bitte eine aktive Arbeitsauftrags-Art wählen (Einstellung „Arbeitsauftrags-Arten“).' : 'Please choose an active work order kind (setting “Work order kinds”).')];
        }
        $dueAt = null;
        $dueDate = $body['dueDate'] ?? null;
        if ($dueDate !== null) {
            $parsed = \is_string($dueDate) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate, OpusTime::zone()) : false;
            if ($parsed === false || $parsed->format('Y-m-d') !== $dueDate) {
                $errors[] = ['path' => 'dueDate', 'message' => $german ? 'Termin als Datum JJJJ-MM-TT.' : 'Due date as YYYY-MM-DD.'];
            } else {
                $dueAt = $parsed;
            }
        }
        $express = $body['express'] ?? null;
        if ($express !== null && !\is_bool($express)) {
            $errors[] = ['path' => 'express', 'message' => $german ? 'Eilauftrag: ja, nein oder leer.' : 'Express: yes, no or empty.'];
        }
        $expected = $body['expectedRevision'] ?? null;
        if ($expected !== null && (!\is_int($expected) || $expected < 0)) {
            $errors[] = ['path' => 'expectedRevision', 'message' => $german ? 'Revision: ganze Zahl ab 0.' : 'Revision: whole number from 0.'];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        if ($job->getStatus() === JobStatus::CANCELLED) {
            throw OpusException::replacementNotAllowed($job->getId(), $job->getJobNumber(), $german);
        }
        if ($expected !== null && $expected !== $job->getRevision()) {
            throw OpusException::jobChanged($expected, $job->getRevision(), $job->getJobNumber(), null, null, $this->jobReader->format($job, $context), $german);
        }

        $result = $this->jobService->createReplacement($job->getOrderLineItemId(), [
            'kind' => $kind,
            'quantity' => $quantity,
            'dueAt' => $dueAt,
            'express' => $express,
            'reason' => $reason,
            'source' => 'manual',
            'originalJobId' => $job->getId(),
            'logReason' => $reason,
        ], $actor, $context);
        $this->takeFiles($result['jobId'], $job->getOrderLineItemId(), $actor, $context);

        return $this->jobReader->job($result['jobId'], $context);
    }

    /**
     * ordo.complaint.replacement_requested (inbound.schema.json#/$defs/ordoReplacementRequested).
     *
     * @param array<string, mixed> $values getValues()['replacement']
     *
     * @return string|null Job-ID (neu oder bestehend), null = nicht für Opus
     */
    public function complaintRequested(array $values, Context $context): ?string
    {
        if (($values['target'] ?? null) !== 'internal') {
            return null; // supplier: Ordo bestellt beim Lieferanten
        }
        $lineItemId = $values['orderLineItemId'] ?? null;
        $complaintId = $values['complaintId'] ?? null;
        if (!\is_string($lineItemId) || !Uuid::isValid($lineItemId) || !\is_string($complaintId) || !Uuid::isValid($complaintId)) {
            $this->logger->warning('Opus: ordo.complaint.replacement_requested ohne gültige Position bzw. Reklamation übergangen.', ['values' => $values]);

            return null;
        }
        $item = $this->connection->fetchAssociative(
            'SELECT oli.payload, oli.position, o.order_number FROM order_line_item oli
             JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             WHERE oli.id = :id AND oli.version_id = :version',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        $payload = $item !== false && \is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        if (!\is_array($payload['ldMensura'] ?? null)) {
            return null; // Position ohne Mensura-Konfiguration: nicht intern zu fertigen
        }
        $base = JobNumber::base((string) $item['order_number'], (int) $item['position']);
        if (\is_string($values['baseNumber'] ?? null) && $values['baseNumber'] !== $base) {
            $this->logger->notice(\sprintf('Opus: Grundnummer aus Ordo „%s“ weicht ab, es gilt die eigene „%s“.', $values['baseNumber'], $base), ['complaintId' => $complaintId]);
        }

        $quantity = max(1, (int) ($values['quantity'] ?? 1));
        $reason = \is_string($values['reason'] ?? null) && trim($values['reason']) !== '' ? trim($values['reason']) : 'Reklamation';
        $complaintNumber = \is_string($values['complaintNumber'] ?? null) && $values['complaintNumber'] !== '' ? $values['complaintNumber'] : null;
        $spec = [
            'kind' => JobNumber::REKLA,
            'reference' => \is_string($values['reference'] ?? null) ? $values['reference'] : null,
            'quantity' => $quantity,
            'express' => $this->complaintExpress() ? true : 'position',
            'reason' => $reason,
            'source' => 'complaint',
            'complaint' => [
                'complaintId' => strtolower($complaintId),
                'complaintNumber' => $complaintNumber,
                'problemType' => \is_string($values['problemType'] ?? null) ? $values['problemType'] : null,
            ],
            'complaintId' => strtolower($complaintId),
            'requestedAt' => self::dateTime($values['requestedAt'] ?? null),
            'logReason' => 'Reklamation ' . ($complaintNumber ?? '') . ' aus Ordo: ' . $reason,
        ];
        $due = \is_string($values['dueDate'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr($values['dueDate'], 0, 10), OpusTime::zone()) : false;
        if ($due !== false) {
            $spec['dueAt'] = $due; // fehlt bzw. null: Termin der Originalposition
        }
        $actor = new Actor(LogActor::INTEGRATION, self::ORDO);

        $result = $this->jobService->createReplacement($lineItemId, $spec, $actor, $context);
        foreach ($result['warnings'] as $warning) {
            $this->logger->warning('Opus: REKLA-Job – ' . $warning . ', Opus bildet die Nummer selbst.', ['complaintId' => $complaintId, 'jobId' => $result['jobId']]);
        }
        if ($result['created']) {
            $this->takeFiles($result['jobId'], strtolower($lineItemId), $actor, $context);
        }

        return $result['jobId'];
    }

    /**
     * ordo.complaint.replacement_cancelled (inbound.schema.json#/$defs/ordoReplacementCancelled).
     *
     * @param array<string, mixed> $values getValues()['replacement']
     *
     * @return string|null cancelled | warning | null (nichts zu tun)
     */
    public function complaintCancelled(array $values, Context $context): ?string
    {
        $lineItemId = $values['orderLineItemId'] ?? null;
        $complaintId = $values['complaintId'] ?? null;
        if (!\is_string($lineItemId) || !Uuid::isValid($lineItemId) || !\is_string($complaintId) || !Uuid::isValid($complaintId)) {
            return null;
        }
        $job = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, status, replacement FROM ld_opus_job WHERE complaint_id = :c AND order_line_item_id = :li',
            ['c' => Uuid::fromHexToBytes($complaintId), 'li' => Uuid::fromHexToBytes($lineItemId)],
        );
        if ($job === false || $job['status'] === JobStatus::CANCELLED) {
            return null;
        }
        $replacement = \is_string($job['replacement']) ? (json_decode($job['replacement'], true) ?: []) : [];
        if (($replacement['cancelRequested'] ?? null) !== null) {
            return null; // schon zurückgenommen
        }
        $reason = \is_string($values['reason'] ?? null) && trim($values['reason']) !== '' ? trim($values['reason']) : null;
        $actor = new Actor(LogActor::INTEGRATION, self::ORDO);
        $started = $job['status'] === JobStatus::DONE || $this->connection->fetchOne(
            'SELECT 1 FROM ld_opus_job_step WHERE job_id = :id AND (started_at IS NOT NULL OR status IN (:in, :done)) LIMIT 1',
            ['id' => Uuid::fromHexToBytes($job['id']), 'in' => StepStatus::IN_PROGRESS, 'done' => StepStatus::DONE],
        ) !== false;
        $now = OpusTime::now();

        if (!$started) {
            $this->stepService->cancelJob($job['id'], CancelReason::COMPLAINT_CANCELLED, 'Ersatz von Ordo zurückgenommen' . ($reason !== null ? ': ' . $reason : ''), $actor, null, $context);
            $replacement['cancelRequested'] = ['at' => OpusTime::dateTime($now), 'reason' => $reason, 'result' => 'cancelled'];
            $this->connection->executeStatement(
                'UPDATE ld_opus_job SET replacement = :r WHERE id = :id',
                ['r' => json_encode($replacement, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), 'id' => Uuid::fromHexToBytes($job['id'])],
            );

            return 'cancelled';
        }

        $replacement['cancelRequested'] = ['at' => OpusTime::dateTime($now), 'reason' => $reason, 'result' => 'warning'];
        $this->connection->transactional(function () use ($job, $replacement, $reason, $actor, $now): void {
            $this->connection->executeStatement(
                'UPDATE ld_opus_job SET replacement = :r, revision = revision + 1 WHERE id = :id',
                ['r' => json_encode($replacement, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), 'id' => Uuid::fromHexToBytes($job['id'])],
            );
            $this->log($job['id'], 'complaint.replacement_cancelled', null, ['result' => 'warning', 'jobStatus' => $job['status']],
                'Ersatz von Ordo zurückgenommen' . ($reason !== null ? ': ' . $reason : '') . ' – Arbeitsauftrag läuft schon, bitte klären', $actor, $now);
        });

        return 'warning';
    }

    /**
     * Druckdaten der zuletzt freigegebenen Version der Position in den Ersatz-Job übernehmen; ohne Daten den ersten
     * Schritt mit data_missing anhalten.
     */
    private function takeFiles(string $jobId, string $lineItemId, Actor $actor, Context $context): void
    {
        $source = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(j.id)) AS id, j.job_number, j.version FROM ld_opus_job_file f JOIN ld_opus_job j ON j.id = f.job_id
             WHERE j.order_line_item_id = :li AND j.id <> :job AND f.superseded_at IS NULL AND f.kind = :kind
             ORDER BY f.version_number IS NULL, f.version_number DESC, f.created_at DESC LIMIT 1',
            ['li' => Uuid::fromHexToBytes($lineItemId), 'job' => Uuid::fromHexToBytes($jobId), 'kind' => JobFileKind::ARTWORK],
        );
        if ($source === false) {
            $first = $this->connection->fetchOne(
                'SELECT LOWER(HEX(id)) FROM ld_opus_job_step WHERE job_id = :id ORDER BY position LIMIT 1',
                ['id' => Uuid::fromHexToBytes($jobId)],
            );
            if (\is_string($first)) {
                $this->stepService->blockByIntegration($first, Actor::system(), BlockReason::label(BlockReason::DATA_MISSING, true), $context, BlockReason::DATA_MISSING);
            }

            return;
        }

        $now = OpusTime::now();
        $this->connection->transactional(function () use ($jobId, $source, $actor, $now): void {
            $files = $this->connection->fetchAllAssociative(
                'SELECT * FROM ld_opus_job_file WHERE job_id = :job AND superseded_at IS NULL ORDER BY name',
                ['job' => Uuid::fromHexToBytes($source['id'])],
            );
            $version = null;
            $names = ['files' => []];
            foreach ($files as $file) {
                $file['id'] = Uuid::randomBytes();
                $file['job_id'] = Uuid::fromHexToBytes($jobId);
                $file['created_at'] = ShipmentGroupKeeper::storage($now);
                $file['updated_at'] = null;
                $this->connection->insert('ld_opus_job_file', $file);
                $version ??= $file['version_number'] !== null ? (int) $file['version_number'] : null;
                if ($file['kind'] === JobFileKind::JOB_SHEET) {
                    $names['jobSheets'][] = (string) $file['name'];
                } else {
                    $names['files'][] = (string) $file['name'];
                }
            }
            $version = $source['version'] !== null ? (int) $source['version'] : $version;
            $this->connection->executeStatement('UPDATE ld_opus_job SET version = :v WHERE id = :id', ['v' => $version, 'id' => Uuid::fromHexToBytes($jobId)]);
            $this->log($jobId, 'files.version', null, ['versionNumber' => $version, ...$names],
                'Druckdaten der zuletzt freigegebenen Version aus ' . $source['job_number'] . ' übernommen', $actor, $now->modify('+2 milliseconds'));
        });
    }

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    private function log(string $jobId, string $action, ?array $old, ?array $new, ?string $reason, Actor $actor, \DateTimeImmutable $at): void
    {
        $this->connection->insert('ld_opus_log', [
            'id' => Uuid::randomBytes(),
            'job_id' => Uuid::fromHexToBytes($jobId),
            'action' => $action,
            'old_value' => $old !== null ? json_encode($old, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) : null,
            'new_value' => $new !== null ? json_encode($new, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) : null,
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actor_type' => $actor->type,
            'user_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
            'actor_name' => $actor->name,
            'created_at' => ShipmentGroupKeeper::storage($at),
        ]);
    }

    private function complaintExpress(): bool
    {
        $value = $this->systemConfig->get(self::CONFIG_COMPLAINT_EXPRESS);

        return $value === null ? true : (bool) $value;
    }

    private static function dateTime(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
