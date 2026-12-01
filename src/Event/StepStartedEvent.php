<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Arbeitsschritt an einer Station begonnen.
 */
class StepStartedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_STARTED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
