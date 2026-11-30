<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Log;

/**
 * Wer eine Änderung ausgelöst hat.
 */
final class LogActor
{
    /** Automatik (Routing, Statusableitung …) */
    public const SYSTEM = 'system';
    /** Mitarbeiter in der Administration bzw. am Arbeitsplatz */
    public const USER = 'user';
    /** anderes Plugin (Ordo beim Freigabe-Tor …) oder später die Android-App */
    public const INTEGRATION = 'integration';

    public const ALL = [self::SYSTEM, self::USER, self::INTEGRATION];

    private function __construct()
    {
    }
}
