<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * 0.31: Abweichung von der Bestellung gemeldet, geändert oder zurückgenommen (voller Stand in deviation).
 */
class OrderDeviationChangedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::DEVIATION_CHANGED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
