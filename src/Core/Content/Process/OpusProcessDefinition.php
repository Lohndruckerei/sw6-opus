<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Process;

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
 * 0.7: Prozess = was mit dem Job passiert (Druck, Laminieren, Schneiden …); Stationen sind die Maschinen dazu
 * (KONZEPT-STATIONEN §3). mode required = in jeder Route, rule = nur per Regel „Prozess hinzufügen“.
 * Die Standardstation ist eine lose ID (gehört zum Prozess, gepflegt von ProcessService).
 */
class OpusProcessDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_process';
    public const MODE_REQUIRED = 'required';
    public const MODE_RULE = 'rule';
    public const MODES = [self::MODE_REQUIRED, self::MODE_RULE];

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusProcessEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusProcessCollection::class;
    }

    public function getDefaults(): array
    {
        return ['position' => 0, 'mode' => self::MODE_REQUIRED, 'active' => true];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name', 255))->addFlags(new Required()), // de-DE, z. B. „Druck“
            new StringField('name_en', 'nameEn', 255), // en-GB, leer = de-DE
            (new IntField('position', 'position', 0))->addFlags(new Required()), // Reihenfolge der Schritte
            (new StringField('mode', 'mode', 16))->addFlags(new Required()),
            new IdField('default_station_id', 'defaultStationId'),
            new StringField('route_level', 'routeLevel', 16), // 0.31: Vorgabe der Stufe im Produktionsweg (RouteLevel)
            new JsonField('fields', 'fields'), // 0.31: Einstellungsarten als Felder im Produktionsweg
            (new BoolField('active', 'active'))->addFlags(new Required()),
        ]);
    }
}
