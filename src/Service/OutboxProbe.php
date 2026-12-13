<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * 0.19 §1 (README „Verpackung je Position, Versand im Ausgangskorb“): Sammelt Vecturas Ausgangskorb die Bestellungen?
 *
 * Lose gekoppelt, ohne Vectura-Klassen: Dienst-ID {@see self::SERVICE} (öffentlich) und
 * `isActive(?string $salesChannelId): bool` mit dem Verkaufskanal der Bestellung. Fehlt der Dienst, liefert er false
 * oder wirft er einen Fehler, gilt „Sammeln“ nach N6a wie bisher (sicherer Rückfall, mit Eintrag im Shopware-Log).
 *
 * Gefragt wird je Job, wenn er an der Verpackung ankommt (ShipmentGroupKeeper::sync, wo sonst die Sendungsgruppe
 * zugeordnet wird). Das Ergebnis je Verkaufskanal wird für die Dauer eines Aufrufs gemerkt (kernel.reset leert es).
 */
class OutboxProbe implements ResetInterface
{
    public const SERVICE = 'Lohndruckerei\Vectura\Service\Dispatch\OutboxService';

    /** @var array<string, bool> Verkaufskanal ('' = ohne) → Korb-Betrieb */
    private array $cache = [];

    private bool $missingLogged = false;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Korb-Betrieb für die Bestellung? Bei unbekannter Bestellung wird Vectura ohne Verkaufskanal gefragt.
     */
    public function activeForOrder(?string $orderId): bool
    {
        $salesChannelId = null;
        if ($orderId !== null && Uuid::isValid($orderId)) {
            $id = $this->connection->fetchOne(
                'SELECT LOWER(HEX(sales_channel_id)) FROM `order` WHERE id = :id AND version_id = :live',
                ['id' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            $salesChannelId = \is_string($id) && $id !== '' ? $id : null;
        }

        return $this->isActive($salesChannelId);
    }

    public function isActive(?string $salesChannelId): bool
    {
        $key = $salesChannelId ?? '';
        if (\array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        return $this->cache[$key] = $this->ask($salesChannelId);
    }

    /** Merker leeren (kernel.reset, oder nachdem Vecturas Einstellung im selben Aufruf umgeschaltet wurde) */
    public function reset(): void
    {
        $this->cache = [];
        $this->missingLogged = false;
    }

    private function ask(?string $salesChannelId): bool
    {
        if (!$this->container->has(self::SERVICE)) {
            if (!$this->missingLogged) {
                $this->missingLogged = true;
                $this->logger?->info('LdOpus: Vecturas Ausgangskorb nicht vorhanden, Verpackung sammelt nach Sendungsgruppen (Vertrag 0.19 §1).');
            }

            return false;
        }
        try {
            $service = $this->container->get(self::SERVICE);
            if (!\is_object($service) || !method_exists($service, 'isActive')) {
                $this->logger?->warning('LdOpus: Vecturas Ausgangskorb ohne isActive(), Verpackung sammelt nach Sendungsgruppen (Vertrag 0.19 §1).');

                return false;
            }
            $active = $service->isActive($salesChannelId) === true;
            if (!$active) {
                $this->logger?->info('LdOpus: Vecturas Ausgangskorb ist aus, Verpackung sammelt nach Sendungsgruppen (Vertrag 0.19 §1).', ['salesChannelId' => $salesChannelId]);
            }

            return $active;
        } catch (\Throwable $e) {
            $this->logger?->warning('LdOpus: Abfrage von Vecturas Ausgangskorb fehlgeschlagen, Verpackung sammelt nach Sendungsgruppen (Vertrag 0.19 §1): ' . $e->getMessage(), [
                'salesChannelId' => $salesChannelId,
                'exception' => $e,
            ]);

            return false;
        }
    }
}
