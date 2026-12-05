<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * 0.12: an „Versand“ angekommen, die Sendung wartet auf andere Positionen.
 */
class StepCollectWaitingEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_COLLECT_WAITING;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
