<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 0.5: feste Zuordnung Mitarbeiter ↔ Station, gepflegt vom Planer. Fremdschlüssel auf die eigene Station und
 * auf Shopwares Benutzer; beide löschen die Zuordnung mit. Änderungen protokolliert ld_opus_change_log (user_stations).
 */
class Migration1796000900OpusStationUser extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000900;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_station_user` (
    `station_id` BINARY(16) NOT NULL,
    `user_id` BINARY(16) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `created_by_user_id` BINARY(16) NULL,
    PRIMARY KEY (`station_id`, `user_id`),
    KEY `idx.ld_opus_station_user.user` (`user_id`),
    CONSTRAINT `fk.ld_opus_station_user.station_id` FOREIGN KEY (`station_id`)
        REFERENCES `ld_opus_station` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_opus_station_user.user_id` FOREIGN KEY (`user_id`)
        REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
