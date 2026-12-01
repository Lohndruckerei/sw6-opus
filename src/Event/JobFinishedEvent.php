<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Alle Schritte erledigt: Position versandbereit (für Ordo).
 */
class JobFinishedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::JOB_FINISHED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
