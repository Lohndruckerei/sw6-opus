<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.11 (Prüfliste, N9):
 * - Prozess: checklist (JSON, Prüfpunkte) und checklist_required (Pflicht beim „Fertig“, Vorgabe 1)
 * - Schritt: checklist (JSON, eingefrorenes Ergebnis beim „Fertig“ bzw. ok false bei einer Abweichung)
 */
class Migration1796001500OpusChecklist extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001500;
    }

    public function update(Connection $connection): void
    {
        $this->addColumns($connection, 'ld_opus_process', [
            'checklist' => 'JSON NULL',
            'checklist_required' => 'TINYINT(1) NOT NULL DEFAULT 1',
        ]);
        $this->addColumns($connection, 'ld_opus_job_step', [
            'checklist' => 'JSON NULL',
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
