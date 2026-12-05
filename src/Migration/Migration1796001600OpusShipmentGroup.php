<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.12 (Sammelversand, N6a):
 * - ld_opus_shipment_group: Sendungsgruppen je Bestellung (Termin, Lieferadresse), Status collecting/ready/done,
 *   Sendungsnummern und Vectura-Sendung nach „Versand fertig“, Freigabegrund bei „Trotzdem freigeben“
 * - ld_opus_job.shipment_group_id: Gruppe des Jobs (ohne Fremdschlüssel; abgebrochene Jobs behalten den Verweis)
 * Die Station „Versand“ trägt code shipping (kein neues Feld). Gruppiert wird, sobald eine Station „Versand“ ist.
 */
class Migration1796001600OpusShipmentGroup extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `ld_opus_shipment_group` (
                `id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `order_version_id` BINARY(16) NOT NULL,
                `group_key` VARCHAR(64) NOT NULL,
                `label` VARCHAR(255) NOT NULL,
                `origin` VARCHAR(16) NOT NULL,
                `status` VARCHAR(16) NOT NULL,
                `due_date` DATE NULL,
                `address_key` VARCHAR(64) NULL,
                `pickup` TINYINT(1) NOT NULL DEFAULT 0,
                `tracking_codes` JSON NULL,
                `notify_customer` TINYINT(1) NULL,
                `vectura_shipment_id` BINARY(16) NULL,
                `release_info` JSON NULL,
                `finished_at` DATETIME(3) NULL,
                `finished_by_type` VARCHAR(16) NULL,
                `finished_by_id` BINARY(16) NULL,
                `finished_by_name` VARCHAR(255) NULL,
                `revision` INT NOT NULL DEFAULT 1,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_opus_shipment_group.order_key` (`order_id`, `group_key`),
                KEY `idx.ld_opus_shipment_group.status` (`status`),
                CONSTRAINT `json.ld_opus_shipment_group.tracking_codes` CHECK (JSON_VALID(`tracking_codes`)),
                CONSTRAINT `json.ld_opus_shipment_group.release_info` CHECK (JSON_VALID(`release_info`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_job`'), 'Field'));
        if (!\in_array('shipment_group_id', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD COLUMN `shipment_group_id` BINARY(16) NULL, ADD KEY `idx.ld_opus_job.shipment_group` (`shipment_group_id`)');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
