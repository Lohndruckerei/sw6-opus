<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Job;

use Lohndruckerei\Opus\Core\Content\JobFile\OpusJobFileDefinition;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepDefinition;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemDefinition;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Job = eine Bestellposition in der internen Produktion (KONZEPT Abschnitt 1 und 4).
 * Route und Konfiguration sind Schnappschüsse beim Anlegen: spätere Regel- oder
 * Konfigurationsänderungen ändern laufende Jobs nicht.
 *
 * Rück-Assoziationen an order/order_line_item (EntityExtension) fehlen bewusst: Opus koppelt nur lose an den
 * Shopware-Kern, Bestellungen in der Admin-API sollen keine Produktionsdaten mitliefern, und Ordo liest den Stand
 * über JobStatusProvider bzw. die Ereignisse opus.*. dal:validate meldet das als Hinweis; das ist so gewollt.
 */
class OpusJobDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_job';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusJobEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusJobCollection::class;
    }

    public function getDefaults(): array
    {
        return ['status' => JobStatus::WAITING, 'priority' => 0, 'express' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('order_id', 'orderId', OrderDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderDefinition::class))->addFlags(new Required()),
            (new FkField('order_line_item_id', 'orderLineItemId', OrderLineItemDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderLineItemDefinition::class))->addFlags(new Required()),
            (new StringField('job_number', 'jobNumber', 64))->addFlags(new Required()), // {Bestellnummer}-{Position}, eindeutig, steht auf dem Laufzettel
            (new StringField('status', 'status', 32))->addFlags(new Required()), // JobStatus
            new IntField('revision', 'revision', 0), // Stand der Route (0.3), steigt bei jeder Schrittänderung
            new StringField('label', 'label', 255), // Positionstext, nur zur Anzeige
            new IntField('quantity', 'quantity', 0),
            new DateTimeField('due_at', 'dueAt'), // Termin
            (new IntField('priority', 'priority'))->addFlags(new Required()), // höher = früher
            (new BoolField('express', 'express'))->addFlags(new Required()),
            new JsonField('route', 'route'), // Schnappschuss: geordnete Stationen mit Regel-Herkunft und Hinweisen
            new JsonField('configuration', 'configuration'), // Schnappschuss der Mensura-Konfiguration (ldMensura)
            new JsonField('ticket', 'ticket'), // zuletzt gedruckter Laufzettel {documentId, documentNumber, deepLinkCode, printedAt}
            new JsonField('off_route', 'offRoute'), // 0.8: verlässt den geplanten Weg (Anzahl, letztes Umleiten)
            new JsonField('instruction', 'instruction'), // 0.31: Anweisung für alle Stationen {text, by, at}
            new JsonField('route_basis', 'routeBasis'), // 0.31: Weg nicht nach Regeln: {processes: […]} (ohne Druck, Wareneingang)
            new JsonField('order_deviations', 'orderDeviations'), // 0.31: offene Abweichungen von der Bestellung (admin-route#/$defs/orderDeviation)
            new JsonField('repeat_of', 'repeatOf'), // 0.9: Folgeauftrag – Schnappschuss des Vorauftrags beim Anlegen
            new JsonField('exchange', 'exchange'), // offener Datentausch mit Proba {state, versionId, versionNumber, stepId, stepPreviousStatus, …}
            new DateTimeField('finished_at', 'finishedAt'),
            new StringField('cancel_reason_code', 'cancelReasonCode', 32), // 0.6: CancelReason (target_changed, position_cancelled)
            new StringField('cancel_reason', 'cancelReason', 1000),
            new DateTimeField('cancelled_at', 'cancelledAt'),
            // 0.14: Nummernschema und Ersatz (README 0.14); active_job_number ist eine generierte Spalte, nicht im DAL
            new StringField('base_number', 'baseNumber', 64), // „<Best.-Nr.> - <Pos.>“
            new StringField('kind', 'kind', 6), // null | ND | REKLA | eigene Art (ld_opus_job_kind)
            new IntField('counter', 'counter'), // null | 2…
            new IntField('version', 'version'), // Datenversion aus proba.artwork.released
            new IdField('complaint_id', 'complaintId'), // Ordo-Reklamation (nur REKLA, ohne Fremdschlüssel)
            new JsonField('replacement', 'replacement'), // Schnappschuss des Ersatzes (admin-job.schema.json#/$defs/replacement)
            new ManyToOneAssociationField('order', 'order_id', OrderDefinition::class, 'id', false),
            new ManyToOneAssociationField('orderLineItem', 'order_line_item_id', OrderLineItemDefinition::class, 'id', false),
            (new OneToManyAssociationField('steps', OpusJobStepDefinition::class, 'job_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('logs', OpusLogDefinition::class, 'job_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('files', OpusJobFileDefinition::class, 'job_id'))->addFlags(new CascadeDelete()),
        ]);
    }
}
