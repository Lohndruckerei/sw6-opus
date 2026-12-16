<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.26 (Sammelformen je Station, Testtag L6):
 * - ld_opus_station.gangs: an dieser Station können Sammelformen gebildet und erweitert werden
 * - einmalig beim Anlegen der Spalte: gangs = 1 für aktive Stationen, deren Prozess Pflicht ist (mode required),
 *   außer der Versand-Station (code shipping); heute RIP und Mimaki A–D
 */
class Migration1796002500OpusStationGangs extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796002500;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_opus_station`'), 'Field'));
        if (\in_array('gangs', $columns, true)) {
            return;
        }
        $connection->executeStatement('ALTER TABLE `ld_opus_station` ADD COLUMN `gangs` TINYINT(1) NOT NULL DEFAULT 0 AFTER `in_default_route`');
        $connection->executeStatement(
            'UPDATE `ld_opus_station` s INNER JOIN `ld_opus_process` p ON p.id = s.process_id
             SET s.gangs = 1
             WHERE s.active = 1 AND p.mode = :required AND s.code <> :shipping',
            ['required' => 'required', 'shipping' => 'shipping'],
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
