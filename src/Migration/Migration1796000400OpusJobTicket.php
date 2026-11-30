<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Laufzettel (KONZEPT 1, Fahrplan 4; INTEGRATION „Proba → Opus“, Q30): eigener Shopware-Dokumenttyp `ld_opus_job_ticket`
 * mit Nummernkreis `document_ld_opus_job_ticket` (LZ-{n}) und globalen Grundeinstellungen (Einstellungen → Dokumente;
 * Firmenangaben aus dem Lieferschein übernommen, keine Preise).
 * Dazu `ld_opus_job.ticket` (zuletzt gedruckter Laufzettel) und `ld_opus_job_file.document_id` (Probas Auftragsblatt als
 * Shopware-Dokument, lose).
 */
class Migration1796000400OpusJobTicket extends MigrationStep
{
    use ImportTranslationsTrait;

    public const TYPE = 'ld_opus_job_ticket';
    public const NUMBER_RANGE = 'document_ld_opus_job_ticket';

    public function getCreationTimestamp(): int
    {
        return 1796000400;
    }

    public function update(Connection $connection): void
    {
        if (!$this->hasColumn($connection, 'ld_opus_job', 'ticket')) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job` ADD COLUMN `ticket` JSON NULL AFTER `configuration`, ADD CONSTRAINT `json.ld_opus_job.ticket` CHECK (JSON_VALID(`ticket`))');
        }
        if (!$this->hasColumn($connection, 'ld_opus_job_file', 'document_id')) {
            $connection->executeStatement('ALTER TABLE `ld_opus_job_file` ADD COLUMN `document_id` BINARY(16) NULL AFTER `archive_file_id`');
        }

        $now = (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $typeId = $connection->fetchOne('SELECT `id` FROM `document_type` WHERE `technical_name` = :name', ['name' => self::TYPE]);
        if ($typeId === false) {
            $typeId = Uuid::randomBytes();
            $connection->insert('document_type', ['id' => $typeId, 'technical_name' => self::TYPE, 'created_at' => $now]);
            $this->importTranslation('document_type_translation', new Translations(
                ['document_type_id' => $typeId, 'name' => 'Laufzettel'],
                ['document_type_id' => $typeId, 'name' => 'Job ticket'],
            ), $connection);
        }

        if ($connection->fetchOne('SELECT 1 FROM `document_base_config` WHERE `document_type_id` = :id AND `global` = 1', ['id' => $typeId]) === false) {
            $base = $connection->fetchOne(
                'SELECT b.`config` FROM `document_base_config` b JOIN `document_type` t ON t.`id` = b.`document_type_id`
                  WHERE t.`technical_name` = \'delivery_note\' AND b.`global` = 1 LIMIT 1'
            );
            $config = \is_string($base) ? (json_decode($base, true) ?: []) : [];
            $config = array_merge($config, [
                'displayPrices' => false,
                'displayLineItems' => false,
                'fileTypes' => ['pdf'],
                'pageSize' => 'a4',
                'pageOrientation' => 'portrait',
            ]);
            $connection->insert('document_base_config', [
                'id' => Uuid::randomBytes(),
                'name' => self::TYPE,
                'filename_prefix' => 'laufzettel_',
                'global' => 1,
                'document_type_id' => $typeId,
                'config' => json_encode($config, \JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
        }

        if ($connection->fetchOne('SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name', ['name' => self::NUMBER_RANGE]) === false) {
            $rangeTypeId = Uuid::randomBytes();
            $connection->insert('number_range_type', ['id' => $rangeTypeId, 'technical_name' => self::NUMBER_RANGE, 'global' => 0, 'created_at' => $now]);
            $this->importTranslation('number_range_type_translation', new Translations(
                ['number_range_type_id' => $rangeTypeId, 'type_name' => 'Laufzettel'],
                ['number_range_type_id' => $rangeTypeId, 'type_name' => 'Job ticket'],
            ), $connection);
            $rangeId = Uuid::randomBytes();
            $connection->insert('number_range', ['id' => $rangeId, 'type_id' => $rangeTypeId, 'global' => 1, 'pattern' => 'LZ-{n}', 'start' => 1000, 'created_at' => $now]);
            $this->importTranslation('number_range_translation', new Translations(
                ['number_range_id' => $rangeId, 'name' => 'Laufzettel'],
                ['number_range_id' => $rangeId, 'name' => 'Job tickets'],
            ), $connection);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => $table, 'c' => $column],
        ) !== false;
    }
}
