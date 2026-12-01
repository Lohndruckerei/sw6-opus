<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Arbeitsschritt an einer Station fertig gemeldet; der nächste ist dran.
 */
class StepFinishedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_FINISHED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
