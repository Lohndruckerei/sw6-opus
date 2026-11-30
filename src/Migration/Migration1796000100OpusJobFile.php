<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Dateiverweise am Job (INTEGRATION „Proba → Opus“, Zeile Dateien): Opus speichert nur Verweise auf die von Proba
 * freigegebenen Dateien (Archiv-ID im Ordo Archiv, Proba-Pfad als Rückfall, sha256, Name, Seiten, Aufteilung,
 * Antworten, Vorschau). Je Übergabe eine Version; ältere Versionen bleiben mit superseded_at erhalten.
 * Proba- und Ordo-IDs sind lose (ohne Fremdschlüssel).
 */
class Migration1796000100OpusJobFile extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000100;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_job_file` (
    `id` BINARY(16) NOT NULL,
    `job_id` BINARY(16) NOT NULL,
    `artwork_id` BINARY(16) NULL,
    `artwork_version_id` BINARY(16) NULL,
    `version_number` INT UNSIGNED NULL,
    `name` VARCHAR(255) NOT NULL,
    `archive_file_id` BINARY(16) NULL,
    `path` VARCHAR(1000) NULL,
    `sha256` CHAR(64) NULL,
    `page_count` INT UNSIGNED NULL,
    `distribution` JSON NULL,
    `answers` JSON NULL,
    `preview` JSON NULL,
    `superseded_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_opus_job_file.job_current` (`job_id`, `superseded_at`),
    KEY `idx.ld_opus_job_file.archive` (`archive_file_id`),
    CONSTRAINT `json.ld_opus_job_file.distribution` CHECK (JSON_VALID(`distribution`)),
    CONSTRAINT `json.ld_opus_job_file.answers` CHECK (JSON_VALID(`answers`)),
    CONSTRAINT `json.ld_opus_job_file.preview` CHECK (JSON_VALID(`preview`)),
    CONSTRAINT `fk.ld_opus_job_file.job` FOREIGN KEY (`job_id`)
        REFERENCES `ld_opus_job` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
