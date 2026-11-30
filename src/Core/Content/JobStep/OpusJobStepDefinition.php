<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobDefinition;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Arbeitsschritt = Job an einer Station (KONZEPT Abschnitt 1 und 4).
 * Benutzer ist eine lose ID (Protokoll bleibt nachvollziehbar, wenn der Benutzer gelöscht wird).
 */
class OpusJobStepDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_job_step';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusJobStepEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusJobStepCollection::class;
    }

    public function getDefaults(): array
    {
        return ['status' => StepStatus::WAITING];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('job_id', 'jobId', OpusJobDefinition::class))->addFlags(new Required()),
            (new FkField('station_id', 'stationId', OpusStationDefinition::class))->addFlags(new Required()),
            (new IntField('position', 'position', 0))->addFlags(new Required()), // Reihenfolge innerhalb des Jobs
            (new StringField('status', 'status', 32))->addFlags(new Required()), // StepStatus
            new DateTimeField('started_at', 'startedAt'),
            new DateTimeField('finished_at', 'finishedAt'),
            new IdField('user_id', 'userId'), // wer zuletzt gestartet/beendet hat
            new StringField('user_name', 'userName', 255), // Name zum Zeitpunkt der Aktion
            new StringField('note', 'note', 1000), // Hinweis für die Station (aus Regel oder von Hand)
            new StringField('block_reason', 'blockReason', 1000), // Sperrgrund bei Status blocked
            new ManyToOneAssociationField('job', 'job_id', OpusJobDefinition::class, 'id', false),
            new ManyToOneAssociationField('station', 'station_id', OpusStationDefinition::class, 'id', false),
        ]);
    }
}
