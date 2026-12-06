<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.13 (N6c, Verpackung und Versand an einer Station, Teilmengen):
 * - ld_opus_shipment_group.quantities: beim „Versand fertig“/„Abholbereit“ festgehaltene Menge je Job {jobId: Stück}
 *   (auch die Mitglieder der Teilsendung, wenn der Job danach in der Restgruppe weiterläuft)
 * - ld_opus_shipment_group.checklists: abgehakte Prüfliste je Job dieser Teilsendung {jobId: stepChecklist}
 * - ld_opus_shipment_group.from_group_id: Ursprung einer Restgruppe (origin partial)
 * origin „partial“ braucht keine Änderung (VARCHAR).
 */
class Migration1796001700OpusShipmentPartial extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796001700;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_shipment_group`'), 'Field'));
        $add = [];
        if (!\in_array('quantities', $columns, true)) {
            $add[] = 'ADD COLUMN `quantities` JSON NULL';
            $add[] = 'ADD CONSTRAINT `json.ld_opus_shipment_group.quantities` CHECK (JSON_VALID(`quantities`))';
        }
        if (!\in_array('checklists', $columns, true)) {
            $add[] = 'ADD COLUMN `checklists` JSON NULL';
            $add[] = 'ADD CONSTRAINT `json.ld_opus_shipment_group.checklists` CHECK (JSON_VALID(`checklists`))';
        }
        if (!\in_array('from_group_id', $columns, true)) {
            $add[] = 'ADD COLUMN `from_group_id` BINARY(16) NULL';
        }
        if ($add !== []) {
            $connection->executeStatement('ALTER TABLE `ld_opus_shipment_group` ' . implode(', ', $add));
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
