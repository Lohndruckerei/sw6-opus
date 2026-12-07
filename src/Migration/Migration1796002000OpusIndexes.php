<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Indizes für die häufigen Abfragen (Aufräumen 2026-12-07), ohne Änderung an Daten oder Vertrag.
 *
 * - ld_opus_job_step (status, finished_at): Kennzahlen „fertig im Zeitraum“ über alle Stationen.
 * - ld_opus_job (status, finished_at): Kennzahlen „Jobs fertig im Zeitraum“.
 * - ld_opus_job (created_at): Vokabular der Regeln (neueste Jobs, RoutingConditionCatalog).
 * - ld_opus_log (action, created_at): Kennzahlen aus dem Protokoll (übersprungen, angehalten im Zeitraum).
 * - ld_opus_log (job_step_id, action, created_at) ersetzt (job_step_id): Freigabe eines Halts je Schritt.
 *
 * Jeder Schritt prüft vorher, ob es den Index schon gibt (wiederholbar).
 */
class Migration1796002000OpusIndexes extends MigrationStep
{
    private const ADD = [
        'ld_opus_job_step' => ['idx.ld_opus_job_step.status_finished' => '`status`, `finished_at`'],
        'ld_opus_job' => [
            'idx.ld_opus_job.status_finished' => '`status`, `finished_at`',
            'idx.ld_opus_job.created' => '`created_at`',
        ],
        'ld_opus_log' => [
            'idx.ld_opus_log.action_created' => '`action`, `created_at`',
            'idx.ld_opus_log.step_action' => '`job_step_id`, `action`, `created_at`',
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1796002000;
    }

    public function update(Connection $connection): void
    {
        foreach (self::ADD as $table => $indexes) {
            $existing = self::indexes($connection, $table);
            foreach ($indexes as $name => $columns) {
                if (!\in_array($name, $existing, true)) {
                    $connection->executeStatement(sprintf('ALTER TABLE `%s` ADD INDEX `%s` (%s)', $table, $name, $columns));
                }
            }
        }
        // durch step_action abgedeckt (gleiche erste Spalte)
        if (\in_array('idx.ld_opus_log.step', self::indexes($connection, 'ld_opus_log'), true)) {
            $connection->executeStatement('ALTER TABLE `ld_opus_log` DROP INDEX `idx.ld_opus_log.step`');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @return list<string>
     */
    private static function indexes(Connection $connection, string $table): array
    {
        return array_values(array_unique(array_column($connection->fetchAllAssociative(sprintf('SHOW INDEX FROM `%s`', $table)), 'Key_name')));
    }
}
