<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Kern-Datenmodell Stufe 1 (KONZEPT Abschnitt 4):
 * - ld_opus_station:  Arbeitsstationen (frei anlegbar, Reihenfolge = Standard-Route)
 * - ld_opus_job:      eine Bestellposition in der internen Produktion (Route und Konfiguration als Schnappschuss)
 * - ld_opus_job_step: Job an einer Station mit Status
 * - ld_opus_log:      Protokoll aller Status- und Datenänderungen
 *
 * Fremdschlüssel nur auf Shopware-Kern (Bestellung, Position) und innerhalb von Opus.
 * Felder passend zum Vertrag docs/contract (Admin-API 0.1). Benutzer, Regeln und Protokollverweise auf
 * Schritt/Station sind lose IDs, Namen als Schnappschuss. Stationen mit Schritten
 * lassen sich nicht löschen (RESTRICT), nur deaktivieren. Routing-Regeln folgen mit eigener Migration.
 */
class Migration1796000000OpusCore extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_station` (
    `id` BINARY(16) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `short_name` VARCHAR(8) NOT NULL,
    `code` VARCHAR(32) NOT NULL,
    `position` INT NOT NULL DEFAULT 0,
    `color` VARCHAR(16) NULL,
    `icon` VARCHAR(64) NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `capacity` INT UNSIGNED NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_opus_station.code` (`code`),
    KEY `idx.ld_opus_station.position` (`active`, `position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_job` (
    `id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `order_version_id` BINARY(16) NOT NULL,
    `order_line_item_id` BINARY(16) NOT NULL,
    `order_line_item_version_id` BINARY(16) NOT NULL,
    `job_number` VARCHAR(64) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `label` VARCHAR(255) NULL,
    `quantity` INT UNSIGNED NULL,
    `due_at` DATETIME(3) NULL,
    `priority` INT NOT NULL DEFAULT 0,
    `express` TINYINT(1) NOT NULL DEFAULT 0,
    `route` JSON NULL,
    `configuration` JSON NULL,
    `finished_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_opus_job.job_number` (`job_number`),
    KEY `idx.ld_opus_job.line_item` (`order_line_item_id`, `order_line_item_version_id`),
    KEY `idx.ld_opus_job.order` (`order_id`, `order_version_id`),
    KEY `idx.ld_opus_job.status_due` (`status`, `due_at`),
    CONSTRAINT `json.ld_opus_job.route` CHECK (JSON_VALID(`route`)),
    CONSTRAINT `json.ld_opus_job.configuration` CHECK (JSON_VALID(`configuration`)),
    CONSTRAINT `fk.ld_opus_job.order` FOREIGN KEY (`order_id`, `order_version_id`)
        REFERENCES `order` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_opus_job.line_item` FOREIGN KEY (`order_line_item_id`, `order_line_item_version_id`)
        REFERENCES `order_line_item` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_job_step` (
    `id` BINARY(16) NOT NULL,
    `job_id` BINARY(16) NOT NULL,
    `station_id` BINARY(16) NOT NULL,
    `position` INT NOT NULL DEFAULT 0,
    `status` VARCHAR(32) NOT NULL,
    `origin_type` VARCHAR(16) NOT NULL DEFAULT 'route',
    `origin_rule_id` BINARY(16) NULL,
    `origin_rule_name` VARCHAR(255) NULL,
    `ready_at` DATETIME(3) NULL,
    `started_at` DATETIME(3) NULL,
    `started_by_type` VARCHAR(16) NULL,
    `started_by_id` BINARY(16) NULL,
    `started_by_name` VARCHAR(255) NULL,
    `finished_at` DATETIME(3) NULL,
    `finished_by_type` VARCHAR(16) NULL,
    `finished_by_id` BINARY(16) NULL,
    `finished_by_name` VARCHAR(255) NULL,
    `note` VARCHAR(1000) NULL,
    `block_reason` VARCHAR(1000) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_opus_job_step.job` (`job_id`, `position`),
    KEY `idx.ld_opus_job_step.station_status` (`station_id`, `status`),
    KEY `idx.ld_opus_job_step.station_finished` (`station_id`, `finished_at`),
    CONSTRAINT `fk.ld_opus_job_step.job` FOREIGN KEY (`job_id`)
        REFERENCES `ld_opus_job` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_opus_job_step.station` FOREIGN KEY (`station_id`)
        REFERENCES `ld_opus_station` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_log` (
    `id` BINARY(16) NOT NULL,
    `job_id` BINARY(16) NOT NULL,
    `job_step_id` BINARY(16) NULL,
    `station_id` BINARY(16) NULL,
    `station_name` VARCHAR(255) NULL,
    `action` VARCHAR(64) NOT NULL,
    `old_value` JSON NULL,
    `new_value` JSON NULL,
    `reason` VARCHAR(1000) NULL,
    `actor_type` VARCHAR(16) NOT NULL,
    `user_id` BINARY(16) NULL,
    `actor_name` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_opus_log.job_created` (`job_id`, `created_at`),
    KEY `idx.ld_opus_log.step` (`job_step_id`),
    CONSTRAINT `json.ld_opus_log.old_value` CHECK (JSON_VALID(`old_value`)),
    CONSTRAINT `json.ld_opus_log.new_value` CHECK (JSON_VALID(`new_value`)),
    CONSTRAINT `fk.ld_opus_log.job` FOREIGN KEY (`job_id`)
        REFERENCES `ld_opus_job` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
