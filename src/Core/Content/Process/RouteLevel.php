<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Process;

/**
 * 0.31: Stufe für den Produktionsweg (admin-route.schema.json#/$defs/routeLevel), am Prozess als Vorgabe, an der Station
 * als eigener Wert (null = wie der Prozess).
 */
final class RouteLevel
{
    public const VIEW = 'view';
    /** Maschine, Einstellungen und Anweisungen der offenen Schritte */
    public const OPEN_STEPS = 'open_steps';
    /** dazu Schritte hinzufügen, weglassen und umordnen */
    public const FULL = 'full';
    public const ALL = [self::VIEW, self::OPEN_STEPS, self::FULL];

    private function __construct()
    {
    }

    public static function effective(?string $own, ?string $process): string
    {
        foreach ([$own, $process] as $level) {
            if (\in_array($level, self::ALL, true)) {
                return $level;
            }
        }

        return self::VIEW;
    }

    public static function rank(string $level): int
    {
        return (int) array_search($level, self::ALL, true);
    }

    public static function atLeast(string $level, string $needed): bool
    {
        return self::rank($level) >= self::rank($needed);
    }
}
