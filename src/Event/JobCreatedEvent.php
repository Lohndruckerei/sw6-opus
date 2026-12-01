<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Job angelegt (Ordo am Freigabe-Tor bzw. Proba bei der Übergabe).
 */
class JobCreatedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::JOB_CREATED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
