<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

/**
 * Ein Job lässt sich nicht anlegen (Position unbekannt, keine aktive Station). Für Aufrufer wie Ordo und Proba,
 * nicht Teil der Admin-API.
 */
class JobCreationException extends \RuntimeException
{
    public static function lineItemNotFound(string $orderLineItemId): self
    {
        return new self(\sprintf('Opus: Bestellposition %s nicht gefunden.', $orderLineItemId));
    }

    public static function noActiveStation(): self
    {
        return new self('Opus: Es gibt keine aktive Station – bitte zuerst Stationen anlegen.');
    }
}
