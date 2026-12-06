<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Vertrag 0.13.1 (R21-2): offene Sendungen anpassen, wenn sich Abholung, Versandart oder Lieferadresse einer Bestellung
 * ändern. Lose gekoppelt: Vecturas Ereignis ld_vectura.pickup.changed nur über den Namen (PHP-Ereignis unter dem
 * Klassennamen, Flow-Ereignis unter dem Ereignisnamen; getPayload()['orderId']), dazu Shopwares order_delivery.written
 * (Live-Version, shippingMethodId bzw. shippingOrderAddressId im Payload). Ohne Vectura wirkt nur der zweite Weg.
 *
 * Mehrfache Auslösung zum selben Wechsel ist harmlos: ShipmentGroupKeeper::refreshOrder protokolliert nur, wenn sich
 * wirklich etwas geändert hat. order_delivery.written läuft spät (Priorität -100), damit Vecturas Abholfeld schon steht.
 * Ein Fehler in Opus darf die Bestellbearbeitung nicht abbrechen: er wird protokolliert (Shopware-Log), mehr nicht.
 */
class ShipmentChangeSubscriber implements EventSubscriberInterface
{
    public const PICKUP_CHANGED = 'ld_vectura.pickup.changed';
    public const PICKUP_CHANGED_CLASS = 'Lohndruckerei\\Vectura\\Event\\PickupChangedEvent';

    public function __construct(
        private readonly ShipmentGroupKeeper $keeper,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::PICKUP_CHANGED => 'onPickupChanged',
            self::PICKUP_CHANGED_CLASS => 'onPickupChanged',
            'order_delivery.written' => ['onDeliveryWritten', -100],
        ];
    }

    public function onPickupChanged(object $event): void
    {
        $payload = method_exists($event, 'getPayload') ? $event->getPayload() : null;
        $orderId = \is_array($payload) && \is_string($payload['orderId'] ?? null) ? $payload['orderId'] : null;
        if ($orderId === null) {
            return;
        }
        $this->refresh($orderId, self::PICKUP_CHANGED, self::context($event));
    }

    public function onDeliveryWritten(EntityWrittenEvent $event): void
    {
        if ($event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }
        $deliveryIds = [];
        foreach ($event->getWriteResults() as $result) {
            $payload = $result->getPayload();
            if (!\array_key_exists('shippingMethodId', $payload) && !\array_key_exists('shippingOrderAddressId', $payload)) {
                continue;
            }
            $key = $result->getPrimaryKey();
            $id = \is_array($key) ? ($key['id'] ?? null) : $key;
            if (\is_string($id) && Uuid::isValid($id)) {
                $deliveryIds[] = strtolower($id);
            }
        }
        if ($deliveryIds === []) {
            return;
        }
        try {
            $orderIds = $this->connection->fetchFirstColumn(
                'SELECT DISTINCT LOWER(HEX(order_id)) FROM order_delivery WHERE id IN (:ids) AND version_id = :live',
                ['ids' => Uuid::fromHexToBytesList(array_values(array_unique($deliveryIds))), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
                ['ids' => ArrayParameterType::BINARY],
            );
        } catch (\Throwable $e) {
            $this->logger->error('LdOpus: order_delivery.written – Bestellung nicht ermittelt: ' . $e->getMessage());

            return;
        }
        foreach ($orderIds as $orderId) {
            $this->refresh((string) $orderId, 'order_delivery.written', $event->getContext());
        }
    }

    private function refresh(string $orderId, string $source, Context $context): void
    {
        try {
            $this->keeper->refreshOrder($orderId, Actor::system(), $context);
        } catch (\Throwable $e) {
            $this->logger->error(\sprintf('LdOpus: Sendungen der Bestellung %s nach %s nicht angepasst: %s', $orderId, $source, $e->getMessage()));
        }
    }

    private static function context(object $event): Context
    {
        $context = method_exists($event, 'getContext') ? $event->getContext() : null;

        return $context instanceof Context ? $context : Context::createDefaultContext();
    }
}
