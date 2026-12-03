<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * „Problem melden“ am Arbeitsplatz (0.6), direkt nach opus.step.blocked; nicht beim Datentausch. Darauf hört die Flow-Vorlage „Problem gemeldet → Kundenservice“.
 */
class StepProblemReportedEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::STEP_PROBLEM_REPORTED;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
