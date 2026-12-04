<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * 0.8: vom Schritt, an dem der Job war, umgeleitet bzw. verschoben (Ausgangsschritt; Ziel und Grund in reroute).
 */
class StepReroutedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_REROUTED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
