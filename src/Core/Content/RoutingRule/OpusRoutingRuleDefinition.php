<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\RoutingRule;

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
 * Routing-Regel (KONZEPT 2): Bedingungen über die Konfiguration → Aktionen auf die Route.
 * Form von conditions und actions: siehe Lohndruckerei\Opus\Routing\RoutingRuleValidator.
 * Regeln wirken nur beim Anlegen eines Jobs; laufende Jobs behalten ihre Route.
 */
class OpusRoutingRuleDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_routing_rule';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusRoutingRuleEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusRoutingRuleCollection::class;
    }

    public function getDefaults(): array
    {
        return ['priority' => 0, 'active' => true];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name', 255))->addFlags(new Required()), // z. B. „Laminat ≠ ohne → Laminieren“
            new StringField('description', 'description', 1000),
            (new IntField('priority', 'priority'))->addFlags(new Required()), // höher = früher angewendet
            (new BoolField('active', 'active'))->addFlags(new Required()),
            new JsonField('conditions', 'conditions'), // Gruppe {type: all|any, conditions: [...]}; leer = immer
            (new JsonField('actions', 'actions'))->addFlags(new Required()), // Liste von Aktionen
        ]);
    }
}
