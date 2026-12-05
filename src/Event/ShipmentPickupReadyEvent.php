<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Event;

/**
 * 0.12: Sendung abholbereit (einmal je Gruppe).
 */
class ShipmentPickupReadyEvent extends OpusStepEvent
{
    public const EVENT_NAME = self::SHIPMENT_PICKUP_READY;

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
