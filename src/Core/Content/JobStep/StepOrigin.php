<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

/**
 * Herkunft eines Arbeitsschritts (Vertrag: step.origin.type).
 */
final class StepOrigin
{
    /** Standard-Route (alle aktiven Stationen in Reihenfolge) */
    public const ROUTE = 'route';
    /** von einer Routing-Regel hinzugefügt oder ersetzt */
    public const RULE = 'rule';
    /** von Hand an der Job-Akte hinzugefügt */
    public const MANUAL = 'manual';

    public const ALL = [self::ROUTE, self::RULE, self::MANUAL];

    private function __construct()
    {
    }
}
