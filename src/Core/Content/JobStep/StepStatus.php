<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

/**
 * Status eines Arbeitsschritts (Job an einer Station, KONZEPT Abschnitt 1).
 */
final class StepStatus
{
    public const WAITING = 'waiting';
    public const IN_PROGRESS = 'in_progress';
    public const DONE = 'done';
    /** Problem gemeldet, Sperrgrund gesetzt */
    public const BLOCKED = 'blocked';
    /** von Hand übersprungen (protokolliert) */
    public const SKIPPED = 'skipped';

    public const ALL = [self::WAITING, self::IN_PROGRESS, self::DONE, self::BLOCKED, self::SKIPPED];

    /** Schritte, die den Job nicht mehr aufhalten */
    public const COMPLETED = [self::DONE, self::SKIPPED];

    private function __construct()
    {
    }
}
