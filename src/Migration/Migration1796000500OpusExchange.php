<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Datentausch nach dem Produktionsstart (INTEGRATION „Proba → Opus“, Q3; Proba uebergabe.md 5.1):
 * `ld_opus_job.exchange` hält den offenen Datentausch {state: requested|accepted, versionId, versionNumber, stepId,
 * stepPreviousStatus, source, note, requestedAt}. Leer = kein Datentausch offen.
 */
class Migration1796000500OpusExchange extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000500;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => 'ld_opus_job', 'c' => 'exchange'],
        );
        if ($exists === false) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD COLUMN `exchange` JSON NULL AFTER `ticket`, ADD CONSTRAINT `json.ld_opus_job.exchange` CHECK (JSON_VALID(`exchange`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
