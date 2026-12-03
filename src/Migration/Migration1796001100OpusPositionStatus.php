<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 0.6 (Stand je Position für Ordo, KONZEPT E25):
 * - Station: Stände statusOnStart/statusOnFinish ({key, label} als JSON)
 * - Schritt: zuletzt gemeldeter Stand (status_key, status_label, status_at) für JobStatusProvider
 * - Job: Abbruchgrund (cancel_reason_code, cancel_reason, cancelled_at)
 * - Flow-Vorlage „Problem gemeldet → Kundenservice“ von opus.step.blocked auf opus.step.problem_reported umhängen,
 *   aber nur, solange sie inaktiv und unverändert ist (vom Benutzer entschieden 03.12.2026).
 */
class Migration1796001100OpusPositionStatus extends MigrationStep
{
    public const EVENT = 'opus.step.problem_reported';

    public function getCreationTimestamp(): int
    {
        return 1796001100;
    }

    public function update(Connection $connection): void
    {
        $this->addColumns($connection, 'ld_opus_station', [
            'status_on_start' => 'JSON NULL',
            'status_on_finish' => 'JSON NULL',
        ]);
        $this->addColumns($connection, 'ld_opus_job_step', [
            'status_key' => 'VARCHAR(64) NULL',
            'status_label' => 'VARCHAR(255) NULL',
            'status_at' => 'DATETIME(3) NULL',
        ]);
        $this->addColumns($connection, 'ld_opus_job', [
            'cancel_reason_code' => 'VARCHAR(32) NULL',
            'cancel_reason' => 'VARCHAR(1000) NULL',
            'cancelled_at' => 'DATETIME(3) NULL',
        ]);

        $flowId = Uuid::fromHexToBytes(Migration1796001000OpusProblemFlow::flowId());
        $connection->executeStatement(
            'UPDATE `flow` f SET f.event_name = :new
             WHERE f.id = :id AND f.active = 0 AND f.event_name = :old AND f.updated_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM flow_sequence s WHERE s.flow_id = f.id AND s.updated_at IS NOT NULL)',
            ['new' => self::EVENT, 'old' => Migration1796001000OpusProblemFlow::EVENT, 'id' => $flowId],
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @param array<string, string> $columns
     */
    private function addColumns(Connection $connection, string $table, array $columns): void
    {
        $existing = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `' . $table . '`'), 'Field'));
        foreach ($columns as $name => $definition) {
            if (!\in_array($name, $existing, true)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD COLUMN `%s` %s', $table, $name, $definition));
            }
        }
    }
}
