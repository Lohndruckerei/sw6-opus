<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.9 (Folgeauftrag „wie Best.-Nr. …“):
 * - Einstellungsart: repeat (bool) – vom Vorauftrag übernehmen (alles, was die Farbe bestimmt)
 * - Job: repeat_of (JSON) – Schnappschuss des Vorauftrags beim Anlegen (gefunden, übernommene Einstellungen, Maschinen)
 */
class Migration1796001400OpusRepeat extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001400;
    }

    public function update(Connection $connection): void
    {
        $this->addColumns($connection, 'ld_opus_setting_type', [
            'repeat' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ]);
        $this->addColumns($connection, 'ld_opus_job', [
            'repeat_of' => 'JSON NULL',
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
