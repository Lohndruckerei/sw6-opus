<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\SettingType;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * 0.7: Einstellungsart, die der Planer im Editor anlegt (z. B. „Druckmodus“, KONZEPT-STATIONEN §3, §4.3).
 * key ist technisch und fest; options bei select: [{key, name, nameEn, active}].
 */
class OpusSettingTypeDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_setting_type';
    public const KINDS = ['select', 'number', 'bool', 'text'];

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusSettingTypeEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusSettingTypeCollection::class;
    }

    public function getDefaults(): array
    {
        return ['position' => 0, 'active' => true, 'repeat' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('key', 'key', 64))->addFlags(new Required()),
            (new StringField('name', 'name', 255))->addFlags(new Required()),
            new StringField('name_en', 'nameEn', 255),
            (new StringField('kind', 'kind', 16))->addFlags(new Required()),
            new JsonField('options', 'options'),
            new StringField('unit', 'unit', 16),
            new StringField('help', 'help', 1000),
            new StringField('help_en', 'helpEn', 1000),
            (new IntField('position', 'position', 0))->addFlags(new Required()),
            (new BoolField('active', 'active'))->addFlags(new Required()),
            new BoolField('report_deviation', 'reportDeviation'), // 0.31: Abweichung von der Bestellung melden
            new BoolField('repeat', 'repeat'), // 0.9: bei Folgeaufträgen vom Vorauftrag übernehmen
        ]);
    }
}
