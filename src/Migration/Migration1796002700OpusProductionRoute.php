<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 0.31 „Produktionsweg“ (README 0.31 §9):
 * - ld_opus_process.route_level, fields · ld_opus_station.route_level (null = wie der Prozess) · ld_opus_setting_type.report_deviation
 * - ld_opus_job.instruction, order_deviations, route_basis (ohne Druck bzw. Wareneingang: Prozesse statt Regeln) · ld_opus_job_step.instruction, manual (von Hand: weggelassen, entfernt, hinzugefügt)
 * - Vorgaben einmalig beim Anlegen der Spalten, nur aus den Daten der Einrichtung (keine Namen, Codes nur dataCheck);
 *   danach gehören sie dem Benutzer.
 */
class Migration1796002700OpusProductionRoute extends MigrationStep
{
    private const DATA_CHECK = 'data_check';

    public function getCreationTimestamp(): int
    {
        return 1796002700;
    }

    public function update(Connection $connection): void
    {
        // Weg vor der letzten Verschiebung in Ordo, je Job einer (Rückgängig, Ordo-Vertrag 1.52)
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_opus_ordo_move` (
    `job_id` BINARY(16) NOT NULL,
    `move_id` BINARY(16) NOT NULL,
    `state_before` JSON NOT NULL,
    `fingerprint` CHAR(64) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    PRIMARY KEY (`job_id`),
    CONSTRAINT `fk.ld_opus_ordo_move.job` FOREIGN KEY (`job_id`)
        REFERENCES `ld_opus_job` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $this->add($connection, 'ld_opus_job', 'instruction', 'JSON NULL');
        $this->add($connection, 'ld_opus_job', 'order_deviations', 'JSON NULL');
        $this->add($connection, 'ld_opus_job', 'route_basis', 'JSON NULL');
        // In Ordo an die Datenprüfung verschoben: nach der nächsten Freigabe beginnt der Auftrag beim ersten Schritt neu
        $this->add($connection, 'ld_opus_job', 'restart_on_release', 'TINYINT(1) NOT NULL DEFAULT 0');
        $this->add($connection, 'ld_opus_job_step', 'instruction', 'JSON NULL');
        $this->add($connection, 'ld_opus_job_step', 'manual', 'JSON NULL');
        $this->add($connection, 'ld_opus_station', 'route_level', 'VARCHAR(16) NULL');
        $this->add($connection, 'ld_opus_process', 'fields', 'JSON NULL');
        // Die beiden letzten Spalten tragen die Vorgaben: Ist eine schon da, bleiben die Werte des Benutzers
        $reportNew = $this->add($connection, 'ld_opus_setting_type', 'report_deviation', 'TINYINT(1) NOT NULL DEFAULT 0');
        $levelNew = $this->add($connection, 'ld_opus_process', 'route_level', "VARCHAR(16) NOT NULL DEFAULT 'view'");

        $this->addMarkTypes($connection);
        $rules = $this->rules($connection);
        if ($reportNew) {
            foreach (array_keys($rules['fromOrder']) as $key) {
                $connection->executeStatement('UPDATE ld_opus_setting_type SET report_deviation = 1 WHERE `key` = :k', ['k' => (string) $key]);
            }
        }
        if ($levelNew) {
            $this->processDefaults($connection, $rules);
        }
    }

    private function add(Connection $connection, string $table, string $column, string $definition): bool
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `' . $table . '`'), 'Field'));
        if (\in_array($column, $columns, true)) {
            return false;
        }
        $connection->executeStatement('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);

        return true;
    }

    /**
     * Druckmarken und Schneidmarken, nur wenn der Schlüssel fehlt.
     */
    private function addMarkTypes(Connection $connection): void
    {
        $types = [
            'print_marks' => ['Druckmarken', 'Print marks',
                'Marken, die mitgedruckt werden. Beispiel: „Beschnittzeichen“ für den Zuschnitt von Hand.',
                'Marks printed with the artwork. Example: “Crop marks” for cutting by hand.',
                [['none', 'keine', 'none'], ['frame', 'Rahmen', 'Frame'], ['crop_marks', 'Beschnittzeichen', 'Crop marks']]],
            'cut_marks' => ['Schneidmarken', 'Cut marks',
                'Marken, an denen die Schneidemaschine ausrichtet. Beispiel: „Wild-Punkte“, wenn danach auf der Wild geschnitten wird.',
                'Marks the cutter uses for alignment. Example: “Wild dots” if the job is then cut on the Wild.',
                [['none', 'keine', 'none'], ['wild_dots', 'Wild-Punkte', 'Wild dots'], ['mimaki_cut_profile', 'Mimaki mit Cut-Profil', 'Mimaki with cut profile'], ['cut_profile', 'Cut-Profil', 'Cut profile']]],
        ];
        foreach ($types as $key => [$name, $nameEn, $help, $helpEn, $options]) {
            if ($connection->fetchOne('SELECT 1 FROM ld_opus_setting_type WHERE `key` = :k', ['k' => $key]) !== false) {
                continue;
            }
            $connection->insert('ld_opus_setting_type', [
                'id' => Uuid::randomBytes(),
                '`key`' => $key,
                'name' => $name,
                'name_en' => $nameEn,
                'kind' => 'select',
                'options' => json_encode(array_map(static fn (array $o) => ['key' => $o[0], 'name' => $o[1], 'nameEn' => $o[2], 'active' => true], $options), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
                'help' => $help,
                'help_en' => $helpEn,
                'position' => (int) $connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 10 FROM ld_opus_setting_type'),
                'active' => 1,
                'created_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ]);
        }
    }

    /**
     * @return array{fromOrder: array<string, true>, active: array<string, array<string, true>>, all: array<string, array<string, true>>}
     *         Schlüssel „aus der Bestellung“ (aktive Regeln) und je Prozess die gesetzten Schlüssel (aktive bzw. alle Regeln)
     */
    private function rules(Connection $connection): array
    {
        $result = ['fromOrder' => [], 'active' => [], 'all' => []];
        foreach ($connection->fetchAllAssociative('SELECT active, actions FROM ld_opus_routing_rule') as $rule) {
            foreach (self::json($rule['actions']) as $action) {
                $type = \is_array($action) ? ($action['type'] ?? null) : null;
                $key = \is_array($action) ? ($action['settingKey'] ?? null) : null;
                if (!\in_array($type, ['setSetting', 'setSettingFromOrder'], true) || !\is_string($key)) {
                    continue;
                }
                $active = (bool) $rule['active'];
                if ($active && $type === 'setSettingFromOrder') {
                    $result['fromOrder'][$key] = true;
                }
                if (\is_string($action['processId'] ?? null)) {
                    $pid = strtolower($action['processId']);
                    $result['all'][$pid][$key] = true;
                    if ($active) {
                        $result['active'][$pid][$key] = true;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param array{fromOrder: array<string, true>, active: array<string, array<string, true>>, all: array<string, array<string, true>>} $rules
     */
    private function processDefaults(Connection $connection, array $rules): void
    {
        $types = [];
        foreach ($connection->fetchAllAssociative('SELECT `key`, kind FROM ld_opus_setting_type WHERE active = 1 ORDER BY position, name') as $type) {
            $types[(string) $type['key']] = (string) $type['kind'];
        }
        $dataCheck = [];
        $capabilities = [];
        $used = $rules['all'];
        foreach ($connection->fetchAllAssociative('SELECT LOWER(HEX(process_id)) AS pid, code, capabilities, defaults FROM ld_opus_station WHERE process_id IS NOT NULL') as $station) {
            $pid = (string) $station['pid'];
            if ($station['code'] === self::DATA_CHECK) {
                $dataCheck[$pid] = true;
            }
            foreach (array_keys(self::json($station['capabilities'])) as $key) {
                $capabilities[$pid] = true;
                if (\in_array($types[(string) $key] ?? null, ['select', 'bool'], true)) {
                    $used[$pid][(string) $key] = true;
                }
            }
            foreach (array_keys(self::json($station['defaults'])) as $key) {
                $used[$pid][(string) $key] = true;
            }
        }
        foreach ($connection->fetchAllAssociative('SELECT LOWER(HEX(process_id)) AS pid, settings FROM ld_opus_job_step WHERE process_id IS NOT NULL AND settings IS NOT NULL') as $step) {
            foreach (self::json($step['settings']) as $setting) {
                if (\is_array($setting) && \is_string($setting['key'] ?? null)) {
                    $used[(string) $step['pid']][$setting['key']] = true;
                }
            }
        }

        $full = null;
        foreach ($connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, mode, active FROM ld_opus_process ORDER BY position, name') as $process) {
            $pid = (string) $process['id'];
            $level = 'view';
            if ($full === null && (bool) $process['active'] && $process['mode'] === 'required' && !isset($dataCheck[$pid])) {
                $full = $pid;
                $level = 'full';
            } elseif (isset($rules['active'][$pid]) || isset($capabilities[$pid])) {
                $level = 'open_steps';
            }
            if ($level === 'open_steps' && isset($capabilities[$pid])) {
                $used[$pid]['print_marks'] = true;
                $used[$pid]['cut_marks'] = true;
            }
            $fields = \array_slice(array_values(array_filter(array_map('strval', array_keys($types)), static fn (string $key) => isset($used[$pid][$key]))), 0, 50);
            $connection->executeStatement('UPDATE ld_opus_process SET route_level = :l, fields = :f WHERE id = :id', [
                'l' => $level,
                'f' => $fields === [] ? null : json_encode($fields, \JSON_THROW_ON_ERROR),
                'id' => Uuid::fromHexToBytes($pid),
            ]);
        }
    }

    /**
     * @return array<mixed>
     */
    private static function json(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($value) ? $value : [];
    }
}
