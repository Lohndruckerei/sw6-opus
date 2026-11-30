<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\JobFile\JobFileKind;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Findet Probas Auftragsblatt zum Job (aktueller Dateiverweis kind job_sheet mit Shopware-Dokument), lose über die
 * Dokument-ID. Ohne Proba oder ohne Dokument: null.
 */
class JobTicketSheetFinder
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{documentId: string, documentNumber: ?string, deepLinkCode: string, fileName: string}|null
     */
    public function forJob(string $jobId): ?array
    {
        if (!Uuid::isValid($jobId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            "SELECT LOWER(HEX(d.id)) AS document_id, d.deep_link_code, JSON_UNQUOTE(JSON_EXTRACT(d.config, '$.documentNumber')) AS number, f.name
             FROM ld_opus_job_file f
             JOIN document d ON d.id = f.document_id
             WHERE f.job_id = :job AND f.kind = :kind AND f.superseded_at IS NULL
             ORDER BY f.created_at DESC LIMIT 1",
            ['job' => Uuid::fromHexToBytes($jobId), 'kind' => JobFileKind::JOB_SHEET],
        );
        if ($row === false) {
            return null;
        }

        return [
            'documentId' => $row['document_id'],
            'documentNumber' => \is_string($row['number']) && $row['number'] !== 'null' ? $row['number'] : null,
            'deepLinkCode' => (string) $row['deep_link_code'],
            'fileName' => (string) $row['name'],
        ];
    }
}
