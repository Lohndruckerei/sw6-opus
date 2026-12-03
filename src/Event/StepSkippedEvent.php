<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Schritt übersprungen (0.6, Planer, mit Grund).
 */
class StepSkippedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_SKIPPED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
