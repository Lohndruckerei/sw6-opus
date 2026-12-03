<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 0.7 (Stations-Editor Stufe 1, KONZEPT-STATIONEN §3–§5):
 * - ld_opus_process: Prozesse (Name de/en, Reihenfolge, mode required|rule, Standardstation)
 * - ld_opus_setting_type: Einstellungsarten (Schlüssel, Name de/en, Typ, Auswahlwerte, Einheit, Hilfetext)
 * - Station: process_id, capabilities, defaults, presets
 * - Schritt: process_id, settings, machine; station_id darf leer sein (Schritt ohne Maschine)
 * - Migrationspfad (README 0.7): jede Station ohne Prozess bekommt ihren eigenen Prozess (1:1, Name = Stationsname,
 *   position = Position der Station, mode aus in_default_route, Standardstation = die Station, aktiv wie die Station);
 *   vorhandene Schritte bekommen den Prozess ihrer Station. So entsteht jede Route wie vorher.
 */
class Migration1796001200OpusProcesses extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_process` (
    `id` BINARY(16) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `name_en` VARCHAR(255) NULL,
    `position` INT NOT NULL DEFAULT 0,
    `mode` VARCHAR(16) NOT NULL DEFAULT 'required',
    `default_station_id` BINARY(16) NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_opus_process.position` (`active`, `position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_setting_type` (
    `id` BINARY(16) NOT NULL,
    `key` VARCHAR(64) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `name_en` VARCHAR(255) NULL,
    `kind` VARCHAR(16) NOT NULL,
    `options` JSON NULL,
    `unit` VARCHAR(16) NULL,
    `help` VARCHAR(1000) NULL,
    `help_en` VARCHAR(1000) NULL,
    `position` INT NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_opus_setting_type.key` (`key`),
    CONSTRAINT `json.ld_opus_setting_type.options` CHECK (JSON_VALID(`options`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $this->addColumns($connection, 'ld_opus_station', [
            'process_id' => 'BINARY(16) NULL',
            'capabilities' => 'JSON NULL',
            'defaults' => 'JSON NULL',
            'presets' => 'JSON NULL',
        ]);
        $this->addColumns($connection, 'ld_opus_job_step', [
            'process_id' => 'BINARY(16) NULL',
            'settings' => 'JSON NULL',
            'machine' => 'JSON NULL',
        ]);
        $this->addIndex($connection, 'ld_opus_station', 'idx.ld_opus_station.process', '`process_id`');
        $this->addIndex($connection, 'ld_opus_job_step', 'idx.ld_opus_job_step.process', '`process_id`, `status`');

        // Schritt ohne Maschine („Bitte in RIP wählen“): station_id darf leer sein, der Fremdschlüssel bleibt
        $nullable = $connection->fetchOne(
            "SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_opus_job_step' AND COLUMN_NAME = 'station_id'"
        );
        if ($nullable === 'NO') {
            $connection->executeStatement('ALTER TABLE `ld_opus_job_step` MODIFY `station_id` BINARY(16) NULL');
        }

        self::assignOwnProcesses($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Migrationspfad: Station ohne Prozess → eigener Prozess (1:1); Schritte ohne Prozess → Prozess ihrer Station.
     * Wiederholbar (nimmt nur, was noch keinen Prozess hat).
     */
    public static function assignOwnProcesses(Connection $connection): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($connection->fetchAllAssociative(
            'SELECT id, name, position, active, in_default_route FROM ld_opus_station WHERE process_id IS NULL ORDER BY position, name'
        ) as $station) {
            $processId = Uuid::randomBytes();
            $connection->insert('ld_opus_process', [
                'id' => $processId,
                'name' => mb_substr((string) $station['name'], 0, 255),
                'name_en' => null,
                'position' => max(0, (int) $station['position']),
                'mode' => (bool) $station['in_default_route'] ? 'required' : 'rule',
                'default_station_id' => $station['id'],
                'active' => (int) (bool) $station['active'],
                'created_at' => $now,
            ]);
            $connection->executeStatement('UPDATE ld_opus_station SET process_id = :p WHERE id = :id', ['p' => $processId, 'id' => $station['id']]);
        }
        $connection->executeStatement(
            'UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.process_id = st.process_id WHERE s.process_id IS NULL'
        );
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

    private function addIndex(Connection $connection, string $table, string $name, string $columns): void
    {
        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :n',
            ['t' => $table, 'n' => $name],
        );
        if ($exists === false) {
            $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD KEY `%s` (%s)', $table, $name, $columns));
        }
    }
}
