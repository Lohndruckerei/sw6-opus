<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.13.1 (R21-2): ld_opus_shipment_group.shipping_method_id – Versandart beim Anlegen bzw. letzten Anpassen der
 * Sendung, damit ein Wechsel (Versandart, Abholung) erkannt und mit alt/neu protokolliert wird (ohne Fremdschlüssel).
 * Bestehende Sendungen bleiben NULL = unbekannt; die erste Anpassung füllt sie still nach.
 */
class Migration1796001800OpusShipmentMethod extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001800;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_shipment_group`'), 'Field'));
        if (!\in_array('shipping_method_id', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_shipment_group` ADD COLUMN `shipping_method_id` BINARY(16) NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
