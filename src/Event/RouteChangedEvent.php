<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * 0.31: Produktionsweg geplant oder Maschine gewechselt (was sich geändert hat, in route; Anweisungen nur als Kennzeichen, nie der Text).
 */
class RouteChangedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::ROUTE_CHANGED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
