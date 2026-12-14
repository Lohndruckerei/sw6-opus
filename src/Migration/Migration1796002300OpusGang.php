<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.21 (Sammelformen, E7):
 * - ld_opus_gang: Sammelform je Bestellung (Nummer SF[n]_<Best.-Nr.>), Status open/closed/dissolved, Material und Laminat
 *   aus dem Mensura-Schnappschuss beim Bilden, Maschine, an der sie gebildet wurde
 * - ld_opus_gang_job: Mitglieder mit Fläche und Flächenanteil; left_at gesetzt = verlassen (bleibt für die Geschichte).
 *   Ein Job hat höchstens einen offenen Eintrag (open_job_id ist NULL nach dem Verlassen, UNIQUE erlaubt mehrere NULL).
 * Keine Fremdschlüssel (wie ld_opus_shipment_group).
 */
class Migration1796002300OpusGang extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796002300;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `ld_opus_gang` (
                `id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `order_version_id` BINARY(16) NOT NULL,
                `number` VARCHAR(64) NOT NULL,
                `counter` INT NOT NULL DEFAULT 1,
                `status` VARCHAR(16) NOT NULL,
                `station_id` BINARY(16) NULL,
                `material_key` VARCHAR(255) NULL,
                `material_match` VARCHAR(255) NULL,
                `material_label` VARCHAR(255) NULL,
                `laminate_key` VARCHAR(255) NULL,
                `laminate_label` VARCHAR(255) NULL,
                `note` VARCHAR(1000) NULL,
                `revision` INT NOT NULL DEFAULT 1,
                `created_by_type` VARCHAR(16) NOT NULL,
                `created_by_id` BINARY(16) NULL,
                `created_by_name` VARCHAR(255) NULL,
                `closed_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_opus_gang.order_counter` (`order_id`, `counter`),
                KEY `idx.ld_opus_gang.status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `ld_opus_gang_job` (
                `id` BINARY(16) NOT NULL,
                `gang_id` BINARY(16) NOT NULL,
                `job_id` BINARY(16) NOT NULL,
                `open_job_id` BINARY(16) NULL,
                `area_sqm` DECIMAL(12,4) NULL,
                `share` DECIMAL(6,4) NOT NULL DEFAULT 0,
                `joined_at` DATETIME(3) NOT NULL,
                `left_at` DATETIME(3) NULL,
                `left_reason` VARCHAR(1000) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_opus_gang_job.open_job` (`open_job_id`),
                KEY `idx.ld_opus_gang_job.gang` (`gang_id`),
                KEY `idx.ld_opus_gang_job.job` (`job_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
