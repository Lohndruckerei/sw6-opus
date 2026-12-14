<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Service\Home\HomeTileRules;
use Lohndruckerei\Opus\Service\Home\HomeTileService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, admin-api.md 5.16.4): Kacheln der Startseiten über `ordo.home_tiles.collect`.
 * Hört nur auf den Namen (keine Ordo-Klasse); ohne Ordo passiert nichts. Fehler nur ins Log, Ordos übrige Kacheln bleiben.
 */
class HomeTileSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly HomeTileService $homeTiles,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [HomeTileRules::EVENT => 'onHomeTiles'];
    }

    public function onHomeTiles(object $event): void
    {
        try {
            $this->homeTiles->collect($event);
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Kacheln der Startseite nicht geliefert', ['exception' => $e->getMessage()]);
        }
    }
}
