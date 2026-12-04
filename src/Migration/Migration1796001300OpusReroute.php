<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.8 (Umleiten und Verschieben, N5):
 * - Schritt: reroute (JSON, am Ausgangsschritt: wohin, Grund, wer, wann), origin_from_step_id und origin_follow_up
 *   (an Schritten mit Herkunft reroute)
 * - Job: off_route (JSON: Anzahl und letztes Umleiten, „verlässt den geplanten Weg“)
 */
class Migration1796001300OpusReroute extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001300;
    }

    public function update(Connection $connection): void
    {
        $this->addColumns($connection, 'ld_opus_job_step', [
            'reroute' => 'JSON NULL',
            'origin_from_step_id' => 'BINARY(16) NULL',
            'origin_follow_up' => 'TINYINT(1) NULL',
        ]);
        $this->addColumns($connection, 'ld_opus_job', [
            'off_route' => 'JSON NULL',
        ]);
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
