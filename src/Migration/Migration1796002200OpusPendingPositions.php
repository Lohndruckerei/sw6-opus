<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.17 (R-OD-1 a): Sendung wartet auf Druckpositionen ohne Job.
 *
 * - `ld_opus_shipment_group.pending_line_items` – zuletzt bewertete offene Druckpositionen der Gruppe
 *   (Liste {lineItemId, positionNumber, lineItemLabel, quantity}); Anzeige und Protokoll lesen nur das, nicht Ordo.
 * - `ld_opus_line_item_closed` – von Ordo gemeldete Stornos bzw. Versand je Position, auch ohne Job (ohne Fremdschlüssel).
 *
 * Wiederholbar (prüft vorher Spalte und Tabelle).
 */
class Migration1796002200OpusPendingPositions extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796002200;
    }

    public function update(Connection $connection): void
    {
        $existing = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_shipment_group`'), 'Field'));
        if (!\in_array('pending_line_items', $existing, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_shipment_group` ADD COLUMN `pending_line_items` JSON NULL AFTER `release_info`');
        }
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `ld_opus_line_item_closed` (
                `line_item_id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `reason` VARCHAR(16) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`line_item_id`),
                KEY `idx.ld_opus_line_item_closed.order` (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
