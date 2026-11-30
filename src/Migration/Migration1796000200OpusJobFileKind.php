<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Art des Dateiverweises (INTEGRATION „Proba → Opus“, Proba-Vertrag 1.5 Abschnitt 4.1):
 * artwork = Druckdaten (Standard, auch für alte Einträge ohne Art), job_sheet = Probas Auftragsblatt als Anhang.
 */
class Migration1796000200OpusJobFileKind extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000200;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => 'ld_opus_job_file', 'c' => 'kind'],
        );
        if ($exists !== false) {
            return;
        }

        $connection->executeStatement(
            "ALTER TABLE `ld_opus_job_file` ADD COLUMN `kind` VARCHAR(16) NOT NULL DEFAULT 'artwork' AFTER `version_number`"
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
