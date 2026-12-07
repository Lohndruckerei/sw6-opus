<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobFile\JobFileKind;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobFile\OpusJobFileCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Übergabe der Druckdaten aus Proba (INTEGRATION „Proba → Opus“, Q28/Q29/Q32).
 *
 * Bei proba.artwork.released mit Ziel opus:
 * 1. Job anlegen bzw. den bestehenden nehmen (JobService::createForLineItem, idempotent).
 * 2. Version übernehmen: Dateiverweise speichern; eine ältere Version wird als ersetzt markiert (bleibt erhalten).
 *    Dieselbe Version noch einmal ändert nichts.
 * 3. Schritt „Datenprüfung“ (Station mit code data_check) automatisch erledigen, Akteur Proba. 0.8: nach dem Umleiten
 *    „zurück zur Prüfung“ der offene (neue) Schritt – auch wenn die Version gleich bleibt (Freigabe ohne neue Datei).
 *
 * 4. 0.14: Datenversion am Job (version); Ersatz-Jobs der Position mit „Keine freigegebenen Druckdaten“ (data_missing)
 *    übernehmen die Dateien und werden selbst freigegeben (Automatik). Gibt es nur solche und keinen normalen Job,
 *    entsteht kein neuer normaler Job.
 *
 * 5. Probas Übergabe 1.8 (Vertrag 0.9): je Datei `part` und `internalName`, am Ereignis `baseNumber` und `fileMode`
 *    (merged | parts). Bei parts kommen alle Teile samt Auftragsblatt in einem Ereignis; Opus übernimmt sie als eine
 *    Version (alle vorigen Dateien ersetzt). Fehlen die Felder (Proba vor 1.8), bleiben sie null – nichts zerlegen.
 *
 * Die Felder kommen aus dem Ereignis (artwork-Array); Proba-Klassen werden nicht gebraucht.
 */
class ArtworkHandoverService
{
    public const TARGET_OPUS = 'opus';
    public const ACTOR_NAME = 'Proba';
    /** Übergabe 1.8: wie Proba eine aus mehreren Dateien bestehende Version übergibt */
    public const FILE_MODE_MERGED = 'merged';
    public const FILE_MODE_PARTS = 'parts';

    /**
     * @param EntityRepository<OpusJobFileCollection> $ldOpusJobFileRepository
     * @param EntityRepository<OpusLogCollection> $ldOpusLogRepository
     */
    public function __construct(
        private readonly JobService $jobService,
        private readonly StepService $stepService,
        private readonly EntityRepository $ldOpusJobFileRepository,
        private readonly EntityRepository $ldOpusLogRepository,
        private readonly Connection $connection,
        private readonly ArtworkExchangeService $exchangeService,
    ) {
    }

    /**
     * @param array<string, mixed> $artwork artwork aus proba.artwork.released
     *
     * @return string|null Job-ID, null wenn das Ziel nicht Opus ist
     */
    public function released(array $artwork, Context $context): ?string
    {
        if (($artwork['target'] ?? null) !== self::TARGET_OPUS) {
            return null;
        }
        $lineItemId = $artwork['lineItemId'] ?? $artwork['orderLineItemId'] ?? null;
        if (!\is_string($lineItemId) || !Uuid::isValid($lineItemId)) {
            throw JobCreationException::lineItemNotFound((string) $lineItemId);
        }

        $versionNumber = isset($artwork['versionNumber']) ? (int) $artwork['versionNumber'] : null;
        $versionLabel = $versionNumber !== null ? ' (Version ' . $versionNumber . ')' : '';
        $actor = new Actor(LogActor::INTEGRATION, self::ACTOR_NAME);

        $lineItemId = strtolower($lineItemId);
        // 0.14: Datenversion (Proba 0.9 „version“, sonst versionNumber)
        $dataVersion = isset($artwork['version']) && is_numeric($artwork['version']) ? (int) $artwork['version'] : $versionNumber;

        // 0.14: Ersatz-Jobs der Position, die auf freigegebene Daten warten, übernehmen die Version und laufen weiter
        $waiting = $this->replacementsWaitingForData($lineItemId);
        $normalExists = $this->connection->fetchOne(
            'SELECT 1 FROM ld_opus_job WHERE order_line_item_id = :li AND kind IS NULL AND status <> :cancelled LIMIT 1',
            ['li' => Uuid::fromHexToBytes($lineItemId), 'cancelled' => JobStatus::CANCELLED],
        ) !== false;
        $jobId = null;
        if ($normalExists || $waiting === []) {
            $jobId = $this->jobService->createForLineItem($lineItemId, $context, self::ACTOR_NAME, 'Übergabe aus Proba' . $versionLabel);
            $context->scope(Context::SYSTEM_SCOPE, fn () => $this->takeOverVersion($jobId, $artwork, $versionNumber, $dataVersion, $actor, $context));
        }
        foreach ($waiting as $replacement) {
            $context->scope(Context::SYSTEM_SCOPE, fn () => $this->takeOverVersion($replacement['jobId'], $artwork, $versionNumber, $dataVersion, $actor, $context));
            $this->stepService->unblockByIntegration($replacement['stepId'], StepStatus::WAITING, Actor::system(), 'Druckdaten in Proba freigegeben' . $versionLabel, $context);
        }
        if ($jobId === null) {
            return $waiting[0]['jobId'];
        }

        $dataCheckStepId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(s.id)) FROM ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id
             WHERE s.job_id = :job AND st.code = :code ORDER BY s.status IN (:open) DESC, s.position LIMIT 1',
            ['job' => Uuid::fromHexToBytes($jobId), 'code' => StationCode::DATA_CHECK, 'open' => [StepStatus::WAITING, StepStatus::IN_PROGRESS]],
            ['open' => ArrayParameterType::STRING],
        );
        if (\is_string($dataCheckStepId)) {
            $this->stepService->finishByIntegration($dataCheckStepId, $actor, 'Geprüft und freigegeben in Proba' . $versionLabel, $context);
        }

        // Datentausch: war genau diese Version angenommen, geht die Produktion jetzt weiter
        $this->exchangeService->versionReleased($jobId, self::uuidOrNull($artwork['versionId'] ?? null), $context);

        return $jobId;
    }

    /**
     * @param array<string, mixed> $artwork
     */
    private function takeOverVersion(string $jobId, array $artwork, ?int $versionNumber, ?int $dataVersion, Actor $actor, Context $context): void
    {
        $fileMode = \in_array($artwork['fileMode'] ?? null, [self::FILE_MODE_MERGED, self::FILE_MODE_PARTS], true) ? $artwork['fileMode'] : null;
        $baseNumber = \is_string($artwork['baseNumber'] ?? null) && trim($artwork['baseNumber']) !== '' ? mb_substr(trim($artwork['baseNumber']), 0, 64) : null;
        $files = array_values(array_filter(array_map(
            static fn (mixed $file) => self::file($file, $fileMode),
            \is_array($artwork['files'] ?? null) ? $artwork['files'] : [],
        )));
        $artworkId = self::uuidOrNull($artwork['artworkId'] ?? $artwork['id'] ?? null);
        $versionId = self::uuidOrNull($artwork['versionId'] ?? null);

        $this->connection->transactional(function () use ($jobId, $files, $fileMode, $baseNumber, $artworkId, $versionId, $versionNumber, $dataVersion, $actor, $context): void {
            $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);
            if ($dataVersion !== null) {
                $this->connection->executeStatement('UPDATE ld_opus_job SET version = :v WHERE id = :id', ['v' => $dataVersion, 'id' => Uuid::fromHexToBytes($jobId)]);
            }
            $current = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(artwork_version_id)) AS version_id, version_number, kind, name, part, file_mode, sha256
                 FROM ld_opus_job_file WHERE job_id = :job AND superseded_at IS NULL ORDER BY name',
                ['job' => Uuid::fromHexToBytes($jobId)],
            );

            // dieselbe Version (oder ohne Versions-ID: dieselben Dateien) → nichts zu tun
            $sameVersion = $versionId !== null
                ? $current !== [] && array_unique(array_column($current, 'version_id')) === [$versionId]
                : self::fingerprint($current) === self::fingerprint($files);
            if ($sameVersion || ($files === [] && $current === [])) {
                return;
            }

            $now = OpusTime::now();
            if ($current !== []) {
                $this->ldOpusJobFileRepository->update(
                    array_map(static fn (array $row) => ['id' => $row['id'], 'supersededAt' => $now], $current),
                    $context,
                );
            }
            if ($files !== []) {
                $this->ldOpusJobFileRepository->create(array_map(static fn (array $file) => $file + [
                    'id' => Uuid::randomHex(),
                    'jobId' => $jobId,
                    'artworkId' => $artworkId,
                    'artworkVersionId' => $versionId,
                    'versionNumber' => $versionNumber,
                ], $files), $context);
            }

            $this->ldOpusLogRepository->create([[
                'jobId' => $jobId,
                'action' => 'files.version',
                'oldValue' => $current === [] ? null : [
                    'versionNumber' => $current[0]['version_number'] !== null ? (int) $current[0]['version_number'] : null,
                    ...self::namesByKind($current),
                    ...self::handover18(null, $current[0]['file_mode'] ?? null, $current),
                ],
                'newValue' => ['versionNumber' => $versionNumber, ...self::namesByKind($files), ...self::handover18($baseNumber, $fileMode, $files)],
                'reason' => $current === [] ? 'Druckdaten aus Proba übernommen' : 'Neue Version aus Proba übernommen, vorige ersetzt',
                'actorType' => $actor->type,
                'userId' => $actor->userId,
                'actorName' => $actor->name,
                'createdAt' => $now,
            ]], $context);
        });
    }

    /**
     * 0.14: Ersatz-Jobs der Position (mit Art), deren Schritt mit data_missing angehalten ist.
     *
     * @return list<array{jobId: string, stepId: string}>
     */
    private function replacementsWaitingForData(string $lineItemId): array
    {
        return array_map(static fn (array $r) => ['jobId' => (string) $r['job_id'], 'stepId' => (string) $r['step_id']], $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(j.id)) AS job_id, LOWER(HEX(s.id)) AS step_id FROM ld_opus_job j JOIN ld_opus_job_step s ON s.job_id = j.id
             WHERE j.order_line_item_id = :li AND j.kind IS NOT NULL AND j.status NOT IN (:done, :cancelled)
               AND s.status = :blocked AND s.block_reason_code = :code
             ORDER BY j.created_at, s.position',
            ['li' => Uuid::fromHexToBytes($lineItemId), 'done' => JobStatus::DONE, 'cancelled' => JobStatus::CANCELLED,
                'blocked' => StepStatus::BLOCKED, 'code' => BlockReason::DATA_MISSING],
        ));
    }

    /**
     * Ein Eintrag aus artwork.files[] → Felder von ld_opus_job_file; ohne Namen wird er übersprungen.
     * Übergabe 1.8: `part` (Kleinbuchstaben a, b …; sonst null), `internalName` (wie geliefert), `fileMode` vom Ereignis.
     *
     * @return array<string, mixed>|null
     */
    private static function file(mixed $file, ?string $fileMode = null): ?array
    {
        if (!\is_array($file) || !\is_string($file['name'] ?? null) || $file['name'] === '') {
            return null;
        }
        // Art (Proba-Vertrag 1.5): ohne Angabe Druckdaten; unbekannte Arten werden ignoriert
        $kind = $file['kind'] ?? null;
        $kind = $kind === null || $kind === '' ? JobFileKind::ARTWORK : $kind;
        if (!\in_array($kind, JobFileKind::ALL, true)) {
            return null;
        }
        $preview = \is_array($file['preview'] ?? null) ? $file['preview'] : null;
        $sha = \is_string($file['sha256'] ?? null) && preg_match('/^[0-9a-f]{64}$/i', $file['sha256']) ? strtolower($file['sha256']) : null;

        return [
            'kind' => $kind,
            'name' => mb_substr($file['name'], 0, 255),
            'part' => $kind === JobFileKind::ARTWORK && \is_string($file['part'] ?? null) && preg_match('/^[a-z]{1,8}$/', $file['part']) === 1 ? $file['part'] : null,
            'internalName' => \is_string($file['internalName'] ?? null) && trim($file['internalName']) !== '' ? mb_substr(trim($file['internalName']), 0, 255) : null,
            'fileMode' => $fileMode,
            'archiveFileId' => self::uuidOrNull($file['archiveFileId'] ?? null),
            'documentId' => self::uuidOrNull($file['documentId'] ?? null), // Auftragsblatt als Shopware-Dokument
            'path' => \is_string($file['path'] ?? null) ? mb_substr($file['path'], 0, 1000) : null,
            'sha256' => $sha,
            'pageCount' => isset($file['pageCount']) ? max(0, (int) $file['pageCount']) : null,
            'distribution' => \is_array($file['distribution'] ?? null) ? $file['distribution'] : null,
            'answers' => \is_array($file['answers'] ?? null) ? $file['answers'] : null,
            'preview' => $preview !== null ? [
                'path' => \is_string($preview['path'] ?? null) ? $preview['path'] : null,
                'archiveFileId' => self::uuidOrNull($preview['archiveFileId'] ?? null),
            ] : null,
        ];
    }

    /**
     * Für das Protokoll: Druckdaten unter files, Auftragsblatt unter jobSheets (nur wenn vorhanden).
     *
     * @param list<array<string, mixed>> $files
     *
     * @return array{files: list<string>, jobSheets?: list<string>}
     */
    private static function namesByKind(array $files): array
    {
        $names = ['files' => []];
        foreach ($files as $file) {
            if (($file['kind'] ?? JobFileKind::ARTWORK) === JobFileKind::JOB_SHEET) {
                $names['jobSheets'][] = (string) $file['name'];
            } else {
                $names['files'][] = (string) $file['name'];
            }
        }

        return $names;
    }

    /**
     * Für das Protokoll (Übergabe 1.8): Grundnummer, Übergabeart und Teile – nur, was Proba geliefert hat, damit Einträge
     * zu Übergaben vor 1.8 unverändert bleiben.
     *
     * @param list<array<string, mixed>> $files
     *
     * @return array{baseNumber?: string, fileMode?: string, parts?: list<string>}
     */
    private static function handover18(?string $baseNumber, ?string $fileMode, array $files): array
    {
        $parts = array_values(array_filter(array_map(static fn (array $f) => $f['part'] ?? null, $files), 'is_string'));
        sort($parts);

        return array_filter(['baseNumber' => $baseNumber, 'fileMode' => $fileMode, 'parts' => $parts !== [] ? $parts : null], static fn ($v) => $v !== null);
    }

    /**
     * @param list<array<string, mixed>> $files
     */
    private static function fingerprint(array $files): string
    {
        $keys = array_map(static fn (array $f) => ($f['kind'] ?? JobFileKind::ARTWORK) . '#' . ($f['name'] ?? '') . '#' . ($f['part'] ?? '') . '#' . ($f['sha256'] ?? ''), $files);
        sort($keys);

        return implode('|', $keys);
    }

    private static function uuidOrNull(mixed $value): ?string
    {
        return \is_string($value) && Uuid::isValid($value) ? strtolower($value) : null;
    }
}
