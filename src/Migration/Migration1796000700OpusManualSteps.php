<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Admin-API 0.3 (Problem melden, Schritte von Hand):
 * - ld_opus_job_step: block_reason_code, blocked_at, blocked_by_*, block_previous_status (Rückkehr bei unblock), skip_reason
 * - ld_opus_job.revision: Stand der Route, steigt bei jeder Schrittänderung (add/move prüfen ihn)
 */
class Migration1796000700OpusManualSteps extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000700;
    }

    public function update(Connection $connection): void
    {
        $columns = [
            'ld_opus_job_step' => [
                'block_reason_code' => 'VARCHAR(32) NULL AFTER `block_reason`',
                'blocked_at' => 'DATETIME(3) NULL AFTER `block_reason_code`',
                'blocked_by_type' => 'VARCHAR(16) NULL AFTER `blocked_at`',
                'blocked_by_id' => 'BINARY(16) NULL AFTER `blocked_by_type`',
                'blocked_by_name' => 'VARCHAR(255) NULL AFTER `blocked_by_id`',
                'block_previous_status' => 'VARCHAR(32) NULL AFTER `blocked_by_name`',
                'skip_reason' => 'VARCHAR(1000) NULL AFTER `block_previous_status`',
            ],
            'ld_opus_job' => [
                'revision' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`',
            ],
        ];
        foreach ($columns as $table => $list) {
            foreach ($list as $column => $definition) {
                $exists = $connection->fetchOne(
                    'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
                    ['t' => $table, 'c' => $column],
                );
                if ($exists === false) {
                    $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD COLUMN `%s` %s', $table, $column, $definition));
                }
            }
        }
        // bestehende Datentausch-Halte bekommen den Code exchange
        $connection->executeStatement(
            "UPDATE ld_opus_job_step SET block_reason_code = 'exchange' WHERE status = 'blocked' AND block_reason_code IS NULL AND block_reason IN ('Klärung Datentausch', 'Neue Daten in Prüfung')"
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
