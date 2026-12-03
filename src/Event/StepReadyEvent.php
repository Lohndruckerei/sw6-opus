<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Ein wartender Schritt ist dran (0.6).
 */
class StepReadyEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_READY;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
