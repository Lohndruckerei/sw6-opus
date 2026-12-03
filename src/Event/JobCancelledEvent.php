<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Job abgebrochen (0.6): Ordo hat die Position umgeleitet oder storniert.
 */
class JobCancelledEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::JOB_CANCELLED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
