<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.30 (Benutzer 22.12.2026, G-F1/U-2 „festes Paket, Zweitwege entfallen“): Sendungen bündelt nur Vectura, die
 * Zuordnung Mitarbeiter ↔ Maschine kommt nur aus den Ordo-Arbeitsplätzen.
 *
 * - update(): nichts, die alten Daten bleiben stehen (der Code liest sie nicht mehr)
 * - updateDestructive(): Spalte ld_opus_job.shipment_group_id sowie die Tabellen ld_opus_shipment_group (samt
 *   pending_line_items), ld_opus_line_item_closed und ld_opus_station_user entfernen
 *
 * Wiederholbar (prüft vorher Spalte und Tabellen).
 */
class Migration1796002600OpusRemoveSecondWays extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796002600;
    }

    public function update(Connection $connection): void
    {
    }

    public function updateDestructive(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_job`'), 'Field'));
        if (\in_array('shipment_group_id', $columns, true)) {
            // der Index idx.ld_opus_job.shipment_group enthält nur diese Spalte und fällt mit ihr weg
            $connection->executeStatement('ALTER TABLE `ld_opus_job` DROP COLUMN `shipment_group_id`');
        }
        foreach (['ld_opus_shipment_group', 'ld_opus_line_item_closed', 'ld_opus_station_user'] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }
}
