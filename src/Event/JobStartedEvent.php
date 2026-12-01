<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * Produktion gestartet: erster Schritt nach der Datenprüfung begonnen (ab jetzt Datentausch nur über die Klärung).
 */
class JobStartedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::JOB_STARTED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
