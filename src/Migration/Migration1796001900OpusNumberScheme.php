<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 0.14 (README „0.14 Migration“): Nummernschema und Reklamation.
 *
 * - ld_opus_job: base_number, kind, counter, version, complaint_id (ohne Fremdschlüssel), replacement (JSON).
 * - Eindeutigkeit der Jobnummer nur unter nicht abgebrochenen Jobs: generierte Spalte active_job_number
 *   (NULL bei cancelled) mit UNIQUE; der alte eindeutige Index auf job_number wird ein normaler Index (Suche).
 * - Genau ein Job je Reklamation und Position: UNIQUE (complaint_id, order_line_item_id), NULL mehrfach erlaubt.
 * - Tabelle ld_opus_job_kind mit den vorbelegten Arten ND und REKLA.
 * - Bestehende Nummern einmalig umstellen (aus Bestellnummer und Position der Datenbank, nicht durch Zerlegen):
 *   10070-3 → „10070 - 3“, Zähler-Jobs 10061-1-2 → „ND_10061 - 1“, 10061-1-3 → „ND2_10061 - 1“; Protokoll job.renumbered.
 */
class Migration1796001900OpusNumberScheme extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001900;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_job_kind` (
    `code` VARCHAR(6) NOT NULL,
    `name` JSON NOT NULL,
    `color` VARCHAR(7) NOT NULL,
    `system` TINYINT(1) NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`code`),
    CONSTRAINT `json.ld_opus_job_kind.name` CHECK (JSON_VALID(`name`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ([
            ['ND', ['de-DE' => 'Nachdruck', 'en-GB' => 'Reprint'], '#d97706'],
            ['REKLA', ['de-DE' => 'Reklamation', 'en-GB' => 'Complaint'], '#dc2626'],
        ] as [$code, $name, $color]) {
            $connection->executeStatement(
                'INSERT IGNORE INTO ld_opus_job_kind (code, name, color, `system`, active, created_at) VALUES (:code, :name, :color, 1, 1, :now)',
                ['code' => $code, 'name' => json_encode($name, \JSON_UNESCAPED_UNICODE), 'color' => $color, 'now' => $now],
            );
        }

        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_job`'), 'Field'));
        $add = [
            'base_number' => 'VARCHAR(64) NULL',
            'kind' => 'VARCHAR(6) NULL',
            'counter' => 'INT NULL',
            'version' => 'INT NULL',
            'complaint_id' => 'BINARY(16) NULL',
            'replacement' => 'JSON NULL',
        ];
        foreach ($add as $column => $definition) {
            if (!\in_array($column, $columns, true)) {
                $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD COLUMN `' . $column . '` ' . $definition);
            }
        }

        $indexes = array_unique(array_column($connection->fetchAllAssociative('SHOW INDEX FROM `ld_opus_job`'), 'Key_name'));
        if (\in_array('uniq.ld_opus_job.job_number', $indexes, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` DROP INDEX `uniq.ld_opus_job.job_number`');
        }
        if (!\in_array('idx.ld_opus_job.job_number', $indexes, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD INDEX `idx.ld_opus_job.job_number` (`job_number`)');
        }
        if (!\in_array('idx.ld_opus_job.base_number', $indexes, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD INDEX `idx.ld_opus_job.base_number` (`base_number`)');
        }

        $this->renumber($connection);

        if (!\in_array('active_job_number', $columns, true)) {
            $connection->executeStatement(
                "ALTER TABLE `ld_opus_job` ADD COLUMN `active_job_number` VARCHAR(64)
                 GENERATED ALWAYS AS (IF(`status` = 'cancelled', NULL, `job_number`)) STORED"
            );
        }
        if (!\in_array('uniq.ld_opus_job.active_job_number', $indexes, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD UNIQUE INDEX `uniq.ld_opus_job.active_job_number` (`active_job_number`)');
        }
        if (!\in_array('uniq.ld_opus_job.complaint_line_item', $indexes, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD UNIQUE INDEX `uniq.ld_opus_job.complaint_line_item` (`complaint_id`, `order_line_item_id`)');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Jobs ohne base_number (vor 0.14) umstellen. Je Position in Anlagereihenfolge: der Job mit der Grundnummer der alten
     * Schreibweise bleibt normal, Zähler-Jobs („-2“, „-3“ …) werden ND (ND_, ND2_ …), replacement bleibt null.
     */
    private function renumber(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT j.id, j.job_number, o.order_number, oli.position
             FROM ld_opus_job j
             LEFT JOIN order_line_item oli ON oli.id = j.order_line_item_id AND oli.version_id = j.order_line_item_version_id
             LEFT JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id
             WHERE j.base_number IS NULL
             ORDER BY j.created_at, j.job_number',
        );
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($rows as $row) {
            $old = (string) $row['job_number'];
            if ($row['order_number'] !== null && $row['position'] !== null) {
                $base = $row['order_number'] . ' - ' . max(1, (int) $row['position']);
                $oldBase = $row['order_number'] . '-' . max(1, (int) $row['position']);
            } elseif (preg_match('/^(.+)-(\d+)(?:-(\d+))?$/', $old, $m) === 1) {
                $base = $m[1] . ' - ' . $m[2]; // Bestellung bzw. Position fehlt: aus der alten Nummer (Notfall)
                $oldBase = $m[1] . '-' . $m[2];
            } else {
                $base = $old;
                $oldBase = $old;
            }
            $kind = null;
            $counter = null;
            if ($old !== $oldBase && preg_match('/^' . preg_quote($oldBase, '/') . '-(\d+)$/', $old, $m) === 1 && (int) $m[1] >= 2) {
                $kind = 'ND';
                $counter = (int) $m[1] - 1 >= 2 ? (int) $m[1] - 1 : null;
            }
            $number = ($kind !== null ? $kind . ($counter ?? '') . '_' : '') . $base;
            $connection->executeStatement(
                'UPDATE ld_opus_job SET job_number = :number, base_number = :base, kind = :kind, counter = :counter WHERE id = :id',
                ['number' => $number, 'base' => $base, 'kind' => $kind, 'counter' => $counter, 'id' => $row['id']],
            );
            if ($number === $old) {
                continue;
            }
            $connection->insert('ld_opus_log', [
                'id' => Uuid::randomBytes(),
                'job_id' => $row['id'],
                'action' => 'job.renumbered',
                'old_value' => json_encode(['jobNumber' => $old], \JSON_UNESCAPED_UNICODE),
                'new_value' => json_encode(['jobNumber' => $number, 'baseNumber' => $base, 'kind' => $kind, 'counter' => $counter], \JSON_UNESCAPED_UNICODE),
                'reason' => 'Nummernschema 0.14: „Best.-Nr. - Pos.“, Zähler-Jobs als Nachdruck',
                'actor_type' => 'system',
                'actor_name' => 'Automatik',
                'created_at' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ]);
        }
    }
}
