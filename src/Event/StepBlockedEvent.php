<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Arbeitsschritt angehalten (z. B. Datentausch mit Proba), Grund in opus.blockReason.
 */
class StepBlockedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_BLOCKED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
