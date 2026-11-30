<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Job;

/**
 * Status eines Jobs (eine Bestellposition in der internen Produktion).
 * Ergibt sich aus den Arbeitsschritten; gesetzt wird er nur über den Statuswechsel mit Protokoll.
 */
final class JobStatus
{
    /** angelegt, noch kein Schritt begonnen */
    public const OPEN = 'open';
    /** mindestens ein Schritt begonnen oder fertig */
    public const IN_PRODUCTION = 'in_production';
    /** ein Schritt ist gesperrt (Problem gemeldet) */
    public const BLOCKED = 'blocked';
    /** alle Schritte fertig oder übersprungen, Position versandbereit */
    public const FINISHED = 'finished';
    /** abgebrochen (z. B. Position storniert oder an Lieferanten umgeleitet) */
    public const CANCELLED = 'cancelled';

    public const ALL = [self::OPEN, self::IN_PRODUCTION, self::BLOCKED, self::FINISHED, self::CANCELLED];

    private function __construct()
    {
    }
}
