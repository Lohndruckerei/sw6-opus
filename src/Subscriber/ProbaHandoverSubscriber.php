<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Service\ArtworkExchangeService;
use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hört lose auf Probas Ereignisse (nur der Name, keine Proba-Klassen). Ohne Proba passiert nichts.
 *
 * - proba.artwork.released          → Job anlegen bzw. Version übernehmen, Datenprüfung erledigen, ggf. Datentausch abschließen
 * - proba.artwork.exchange_requested → Schritt anhalten („Klärung Datentausch“)
 * - proba.artwork.exchange_decided   → freigeben (declined) bzw. angehalten lassen (accepted)
 *
 * Ein Fehler in Opus darf Probas Ablauf nicht abbrechen: er wird protokolliert (Shopware-Log), mehr nicht.
 */
class ProbaHandoverSubscriber implements EventSubscriberInterface
{
    public const RELEASED = 'proba.artwork.released';
    public const EXCHANGE_REQUESTED = 'proba.artwork.exchange_requested';
    public const EXCHANGE_DECIDED = 'proba.artwork.exchange_decided';

    public function __construct(
        private readonly ArtworkHandoverService $handover,
        private readonly ArtworkExchangeService $exchange,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::RELEASED => 'onReleased',
            self::EXCHANGE_REQUESTED => 'onExchangeRequested',
            self::EXCHANGE_DECIDED => 'onExchangeDecided',
        ];
    }

    public function onReleased(object $event): void
    {
        $this->handle($event, self::RELEASED, fn (array $artwork, Context $context) => $this->handover->released($artwork, $context));
    }

    public function onExchangeRequested(object $event): void
    {
        $this->handle($event, self::EXCHANGE_REQUESTED, fn (array $artwork, Context $context) => $this->exchange->requested($artwork, $context));
    }

    public function onExchangeDecided(object $event): void
    {
        $this->handle($event, self::EXCHANGE_DECIDED, fn (array $artwork, Context $context) => $this->exchange->decided($artwork, $context));
    }

    /**
     * @param callable(array<string, mixed>, Context): mixed $action
     */
    private function handle(object $event, string $name, callable $action): void
    {
        $artwork = self::artwork($event);
        if ($artwork === null || ($artwork['target'] ?? null) !== ArtworkHandoverService::TARGET_OPUS) {
            return;
        }
        $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context
            ? $event->getContext()
            : Context::createDefaultContext();

        try {
            $action($artwork, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Verarbeitung von ' . $name . ' fehlgeschlagen.', [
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
