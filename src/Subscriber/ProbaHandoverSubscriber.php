<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hört lose auf Probas Ereignisse (nur der Name, keine Proba-Klassen). Ohne Proba passiert nichts.
 *
 * Ein Fehler in Opus darf Probas Übergabe nicht abbrechen: er wird protokolliert (Shopware-Log, Kanal „opus“),
 * der Kundenservice sieht in Ordo/Proba, dass kein Job entstanden ist.
 */
class ProbaHandoverSubscriber implements EventSubscriberInterface
{
    public const RELEASED = 'proba.artwork.released';

    public function __construct(
        private readonly ArtworkHandoverService $handover,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::RELEASED => 'onReleased'];
    }

    public function onReleased(object $event): void
    {
        $artwork = self::artwork($event);
        if ($artwork === null || ($artwork['target'] ?? null) !== ArtworkHandoverService::TARGET_OPUS) {
            return;
        }
        $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context
            ? $event->getContext()
            : Context::createDefaultContext();

        try {
            $this->handover->released($artwork, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Übergabe aus Proba fehlgeschlagen – kein Job angelegt bzw. Version nicht übernommen.', [
                'lineItemId' => $artwork['lineItemId'] ?? null,
                'versionNumber' => $artwork['versionNumber'] ?? null,
                'exception' => $e,
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function artwork(object $event): ?array
    {
        if (method_exists($event, 'getValues')) {
            $values = $event->getValues();
            if (\is_array($values['artwork'] ?? null)) {
                return $values['artwork'];
            }
        }
        if (method_exists($event, 'getArtwork') && \is_array($event->getArtwork())) {
            return $event->getArtwork();
        }

        return null;
    }
}
