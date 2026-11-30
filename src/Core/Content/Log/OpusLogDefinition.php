<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Log;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Protokoll aller Status- und Datenänderungen an Jobs und Schritten (wer bzw. Automatik, wann, Grund).
 * Schritt, Station und Benutzer sind lose IDs, damit Einträge auch nach dem Entfernen erhalten bleiben.
 */
class OpusLogDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_log';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusLogEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusLogCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('job_id', 'jobId', OpusJobDefinition::class))->addFlags(new Required()),
            new IdField('job_step_id', 'jobStepId'),
            new IdField('station_id', 'stationId'),
            new StringField('station_name', 'stationName', 255), // Name der Station zum Zeitpunkt der Aktion
            (new StringField('action', 'action', 64))->addFlags(new Required()), // z. B. job.created, step.status, step.added
            new JsonField('old_value', 'oldValue'),
            new JsonField('new_value', 'newValue'),
            new StringField('reason', 'reason', 1000),
            (new StringField('actor_type', 'actorType', 16))->addFlags(new Required()), // LogActor
            new IdField('user_id', 'userId'),
            new StringField('actor_name', 'actorName', 255),
            new ManyToOneAssociationField('job', 'job_id', OpusJobDefinition::class, 'id', false),
        ]);
    }
}
