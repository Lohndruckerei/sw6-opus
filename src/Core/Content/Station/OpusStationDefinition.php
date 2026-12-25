<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Station;

use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepDefinition;
use Lohndruckerei\Opus\Core\Content\Process\OpusProcessDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\RestrictDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Arbeitsstation der internen Produktion (KONZEPT Abschnitt 1 und 4), frei anlegbar.
 * Stationen mit Arbeitsschritten lassen sich nicht löschen, nur deaktivieren.
 */
class OpusStationDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_station';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusStationEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusStationCollection::class;
    }

    public function getDefaults(): array
    {
        return ['position' => 0, 'active' => true, 'inDefaultRoute' => true, 'gangs' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name', 255))->addFlags(new Required()), // z. B. „Laminieren“
            (new StringField('short_name', 'shortName', 8))->addFlags(new Required()), // Kürzel für Laufzettel und Chips, z. B. „LA“
            (new StringField('code', 'code', 32))->addFlags(new Required()), // technischer Schlüssel für Regeln, z. B. „laminate“ (nicht im Vertrag)
            (new IntField('position', 'position', 0))->addFlags(new Required()), // Reihenfolge der Standard-Route
            new StringField('color', 'color', 16), // Kategorie-Farbe aus dem Admin-Design: c1–c4
            new StringField('icon', 'icon', 64), // Shopware-Icon, z. B. regular-layer-group
            (new BoolField('active', 'active'))->addFlags(new Required()),
            (new BoolField('in_default_route', 'inDefaultRoute'))->addFlags(new Required()), // sonst nur über Routing-Regeln (z. B. Laminieren)
            new BoolField('gangs', 'gangs'), // 0.26: Sammelformen an dieser Station (RIP, Drucker)
            new StringField('route_level', 'routeLevel', 16), // 0.31: Stufe im Produktionsweg (RouteLevel), leer = wie der Prozess
            new IntField('capacity', 'capacity', 0), // Jobs gleichzeitig in Arbeit (optional)
            new JsonField('status_on_start', 'statusOnStart'), // 0.6: Stand bei „Start“ {key, label} für Ordo (StatusMark)
            new JsonField('status_on_finish', 'statusOnFinish'), // 0.6: Stand bei „Fertig“ {key, label}
            new FkField('process_id', 'processId', OpusProcessDefinition::class), // 0.7: Prozess (ab 0.7 immer gesetzt)
            new JsonField('capabilities', 'capabilities'), // 0.7: Fähigkeiten je Einstellungsart
            new JsonField('defaults', 'defaults'), // 0.7: Vorgaben (Standardwerte)
            new JsonField('presets', 'presets'), // 0.7: Vorlagen [{id, name, settings}]
            new ManyToOneAssociationField('process', 'process_id', OpusProcessDefinition::class, 'id', false),
            (new OneToManyAssociationField('steps', OpusJobStepDefinition::class, 'station_id'))->addFlags(new RestrictDelete()),
        ]);
    }
}
