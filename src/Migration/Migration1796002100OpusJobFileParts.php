<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Probas Übergabe 1.8 (Vertrag 0.9, Nummernschema Stand 2): je Datei am Job zusätzlich
 *
 * - `part` – Teil einer aus mehreren Dateien bestehenden Version („a“, „b“ …), null = ganze Datei bzw. Auftragsblatt,
 * - `internal_name` – Probas interner Name `[FG_]<Grundnummer>[-Version][_Teil]` (zum Anzeigen, nie zerlegen),
 * - `file_mode` – wie Proba die Version übergeben hat: `merged` | `parts` | null (vor 1.8).
 *
 * Nur neue, nullable Spalten; alte Zeilen bleiben gültig. Wiederholbar (prüft vorher, ob es die Spalte gibt).
 */
class Migration1796002100OpusJobFileParts extends MigrationStep
{
    private const COLUMNS = [
        'part' => 'VARCHAR(8) NULL AFTER `name`',
        'internal_name' => 'VARCHAR(255) NULL AFTER `part`',
        'file_mode' => 'VARCHAR(16) NULL AFTER `internal_name`',
    ];

    public function getCreationTimestamp(): int
    {
        return 1796002100;
    }

    public function update(Connection $connection): void
    {
        $existing = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_job_file`'), 'Field'));
        foreach (self::COLUMNS as $column => $definition) {
            if (!\in_array($column, $existing, true)) {
                $connection->executeStatement(sprintf('ALTER TABLE `ld_opus_job_file` ADD COLUMN `%s` %s', $column, $definition));
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
