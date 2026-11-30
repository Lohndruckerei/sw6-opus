<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Job;

/**
 * Status eines Jobs (eine Bestellposition in der internen Produktion), Vertrag admin-job.schema.json.
 * Ergibt sich aus den Arbeitsschritten; gesetzt wird er nur über den Statuswechsel mit Protokoll.
 */
final class JobStatus
{
    /** angelegt, noch kein Schritt begonnen */
    public const WAITING = 'waiting';
    /** mindestens ein Schritt begonnen oder fertig */
    public const IN_PROGRESS = 'in_progress';
    /** ein Schritt ist gesperrt (Problem gemeldet) */
    public const BLOCKED = 'blocked';
    /** alle Schritte fertig oder übersprungen, Position versandbereit */
    public const DONE = 'done';
    /** abgebrochen (Position storniert oder an Lieferanten umgeleitet) */
    public const CANCELLED = 'cancelled';

    public const ALL = [self::WAITING, self::IN_PROGRESS, self::BLOCKED, self::DONE, self::CANCELLED];

    private function __construct()
    {
    }
}
