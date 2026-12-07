<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobFile;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Verweis auf eine freigegebene Druckdatei (aus Proba) am Job. Nur Verweise, keine Datei-Inhalte.
 * Lesen über das Ordo Archiv (archiveFileId), sonst über Probas privaten Pfad.
 */
class OpusJobFileDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_opus_job_file';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OpusJobFileEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OpusJobFileCollection::class;
    }

    public function getDefaults(): array
    {
        return ['kind' => JobFileKind::ARTWORK];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('job_id', 'jobId', OpusJobDefinition::class))->addFlags(new Required()),
            new IdField('artwork_id', 'artworkId'), // Proba (lose)
            new IdField('artwork_version_id', 'artworkVersionId'), // Proba-Version (lose)
            new IntField('version_number', 'versionNumber', 0),
            (new StringField('kind', 'kind', 16))->addFlags(new Required()), // JobFileKind: artwork | job_sheet
            (new StringField('name', 'name', 255))->addFlags(new Required()),
            new StringField('part', 'part', 8), // Übergabe 1.8: Teil a, b … (null = ganze Datei)
            new StringField('internal_name', 'internalName', 255), // Übergabe 1.8: Probas interner Name
            new StringField('file_mode', 'fileMode', 16), // Übergabe 1.8: merged | parts | null
            new IdField('archive_file_id', 'archiveFileId'), // Ordo Archiv (lose, kann nachgeliefert werden)
            new IdField('document_id', 'documentId'), // Shopware-Dokument (Probas Auftragsblatt, kind job_sheet), lose
            new StringField('path', 'path', 1000), // Rückfall: Probas privates Dateisystem
            new StringField('sha256', 'sha256', 64),
            new IntField('page_count', 'pageCount', 0),
            new JsonField('distribution', 'distribution'), // Aufteilung je Seite
            new JsonField('answers', 'answers'), // Antworten (z. B. Rückseite gleich)
            new JsonField('preview', 'preview'), // {path, archiveFileId?}
            new DateTimeField('superseded_at', 'supersededAt'), // durch eine neuere Version ersetzt
            new ManyToOneAssociationField('job', 'job_id', OpusJobDefinition::class, 'id', false),
        ]);
    }
}
