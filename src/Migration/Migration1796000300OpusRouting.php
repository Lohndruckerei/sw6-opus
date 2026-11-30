<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Routing (KONZEPT 2, Fahrplan 3):
 * - ld_opus_routing_rule: Bedingungen über die Konfiguration → Aktionen auf die Route (JSON), Priorität, aktiv
 * - ld_opus_station.in_default_route: gehört zur Standard-Route (sonst nur über Regeln, z. B. Laminieren)
 */
class Migration1796000300OpusRouting extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000300;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_routing_rule` (
    `id` BINARY(16) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `description` VARCHAR(1000) NULL,
    `priority` INT NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `conditions` JSON NULL,
    `actions` JSON NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_opus_routing_rule.active_priority` (`active`, `priority`),
    CONSTRAINT `json.ld_opus_routing_rule.conditions` CHECK (JSON_VALID(`conditions`)),
    CONSTRAINT `json.ld_opus_routing_rule.actions` CHECK (JSON_VALID(`actions`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => 'ld_opus_station', 'c' => 'in_default_route'],
        );
        if ($exists === false) {
            $connection->executeStatement(
                'ALTER TABLE `ld_opus_station` ADD COLUMN `in_default_route` TINYINT(1) NOT NULL DEFAULT 1 AFTER `active`'
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
