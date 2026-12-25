<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobDefinition;
use Lohndruckerei\Opus\Core\Content\Process\OpusProcessDefinition;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Arbeitsschritt = Job an einer Station (KONZEPT Abschnitt 1 und 4).
 * Benutzer und Regel sind lose IDs mit Namen als Schnappschuss (bleibt nachvollziehbar, wenn sie gelöscht werden).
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
        return ['status' => StepStatus::WAITING, 'originType' => StepOrigin::ROUTE];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('job_id', 'jobId', OpusJobDefinition::class))->addFlags(new Required()),
            new FkField('station_id', 'stationId', OpusStationDefinition::class), // 0.7: leer = Schritt ohne Maschine („Bitte in RIP wählen“)
            new FkField('process_id', 'processId', OpusProcessDefinition::class), // 0.7: Prozess des Schritts
            (new IntField('position', 'position', 0))->addFlags(new Required()), // Reihenfolge innerhalb des Jobs
            (new StringField('status', 'status', 32))->addFlags(new Required()), // StepStatus
            (new StringField('origin_type', 'originType', 16))->addFlags(new Required()), // StepOrigin
            new IdField('origin_rule_id', 'originRuleId'), // Routing-Regel (lose ID)
            new StringField('origin_rule_name', 'originRuleName', 255), // Name der Regel beim Anlegen (Schnappschuss)
            new DateTimeField('ready_at', 'readyAt'), // seit wann der Schritt dran ist (Vertrag: waitingSince)
            new DateTimeField('started_at', 'startedAt'),
            new StringField('started_by_type', 'startedByType', 16), // LogActor
            new IdField('started_by_id', 'startedById'),
            new StringField('started_by_name', 'startedByName', 255), // Name zum Zeitpunkt der Aktion
            new DateTimeField('finished_at', 'finishedAt'),
            new StringField('finished_by_type', 'finishedByType', 16), // LogActor
            new IdField('finished_by_id', 'finishedById'),
            new StringField('finished_by_name', 'finishedByName', 255),
            new StringField('note', 'note', 1000), // Hinweis für die Station (aus Regel, von Hand oder von der vorigen Station)
            new StringField('block_reason', 'blockReason', 1000), // Sperrgrund bei Status blocked (lesbar)
            new StringField('block_reason_code', 'blockReasonCode', 32), // BlockReason
            new DateTimeField('blocked_at', 'blockedAt'),
            new StringField('blocked_by_type', 'blockedByType', 16),
            new IdField('blocked_by_id', 'blockedById'),
            new StringField('blocked_by_name', 'blockedByName', 255),
            new StringField('block_previous_status', 'blockPreviousStatus', 32), // Rückkehr bei unblock
            new StringField('skip_reason', 'skipReason', 1000),
            new StringField('status_key', 'statusKey', 64), // 0.6: zuletzt gemeldeter Stand (statusOnStart/statusOnFinish der Station)
            new StringField('status_label', 'statusLabel', 255),
            new DateTimeField('status_at', 'statusAt'),
            new JsonField('settings', 'settings'), // 0.7: [{key, value, origin}] (Schnappschuss)
            new JsonField('reroute', 'reroute'), // 0.8: am Ausgangsschritt {toStepId, toStationId, toStationName, reasonCode, reason, at, by}
            new IdField('origin_from_step_id', 'originFromStepId'), // 0.8: bei origin reroute der Ausgangsschritt
            new BoolField('origin_follow_up', 'originFollowUp'), // 0.8: bei origin reroute – vorgeschlagener Folgeschritt
            new JsonField('checklist', 'checklist'), // 0.11: Prüfliste {items (eingefroren beim „Fertig“), checkedAt, checkedBy, failed}
            new JsonField('machine', 'machine'), // 0.7: Maschinenwahl {reason, candidates, info} (Schnappschuss)
            new JsonField('instruction', 'instruction'), // 0.31: Anweisung {text, by, at}
            new JsonField('manual', 'manual'), // 0.31: von Hand im Produktionsweg {dropped, added, removed: {Schlüssel: {by, at, value}}}
            new ManyToOneAssociationField('process', 'process_id', OpusProcessDefinition::class, 'id', false),
            new ManyToOneAssociationField('job', 'job_id', OpusJobDefinition::class, 'id', false),
            new ManyToOneAssociationField('station', 'station_id', OpusStationDefinition::class, 'id', false),
        ]);
    }
}
