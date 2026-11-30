<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobFile;

/**
 * Art eines Dateiverweises (Proba files[].kind). Ohne Angabe gilt artwork.
 */
final class JobFileKind
{
    /** Druckdaten */
    public const ARTWORK = 'artwork';
    /** Probas Auftragsblatt: nur Anhang an Job bzw. Laufzettel, keine Druckdatei */
    public const JOB_SHEET = 'job_sheet';

    public const ALL = [self::ARTWORK, self::JOB_SHEET];

    private function __construct()
    {
    }
}
