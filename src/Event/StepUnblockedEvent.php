<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Angehaltener Arbeitsschritt wieder freigegeben.
 */
class StepUnblockedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_UNBLOCKED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
