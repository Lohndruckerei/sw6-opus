<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Änderungsprotokoll für Stammdaten (Admin-API 0.2, Punkt 10): Stationen und Routing-Regeln, wer, wann, alt/neu.
 * Ohne Fremdschlüssel, damit Einträge nach dem Löschen lesbar bleiben (GET station/{id}/log, routing-rule/{id}/log).
 */
class Migration1796000600OpusChangeLog extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_change_log` (
    `id` BINARY(16) NOT NULL,
    `subject_type` VARCHAR(32) NOT NULL,
    `subject_id` BINARY(16) NOT NULL,
    `action` VARCHAR(32) NOT NULL,
    `old_value` JSON NULL,
    `new_value` JSON NULL,
    `actor_type` VARCHAR(16) NOT NULL,
    `user_id` BINARY(16) NULL,
    `actor_name` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_opus_change_log.subject` (`subject_type`, `subject_id`, `created_at`),
    CONSTRAINT `json.ld_opus_change_log.old_value` CHECK (JSON_VALID(`old_value`)),
    CONSTRAINT `json.ld_opus_change_log.new_value` CHECK (JSON_VALID(`new_value`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
