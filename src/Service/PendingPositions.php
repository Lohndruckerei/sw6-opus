<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 0.17 (R-OD-1 a): offene Druckpositionen einer Bestellung – Positionen, auf die eine Sendung wartet, obwohl sie
 * noch keinen Job haben. Offen ist eine Position, wenn
 * 1. Ordos PositionTargetProvider (lose, `on-invalid="null"`) das Ziel intern meldet,
 * 2. sie Druckdaten braucht (`ldMensura.configuration` oder `ldProba.required`, Regel wie Ordos ArtworkGate und Proba),
 * 3. sie keinen nicht abgebrochenen normalen Job hat und
 * 4. Ordo sie nicht als storniert oder versendet gemeldet hat (`ld_opus_line_item_closed`).
 *
 * Ohne Ordo gibt es keine offenen Druckpositionen; Ordo wird nur gefragt, wenn 2.–4. eine Position übrig lassen.
 */
class PendingPositions
{
    public const CLOSED_CANCELLED = 'cancelled';
    public const CLOSED_SHIPPED = 'shipped';

    public function __construct(
        private readonly Connection $connection,
        private readonly ?object $positionTargetProvider = null,
    ) {
    }

    /**
     * Braucht die Position Druckdaten? Dieselbe Regel wie Ordo (ArtworkGate::requiresArtwork) und Proba.
     *
     * @param array<string, mixed> $payload
     */
    public static function requiresArtwork(array $payload): bool
    {
        return \is_array($payload['ldMensura']['configuration'] ?? null) || ($payload['ldProba']['required'] ?? false) === true;
    }

    /**
     * Offene Druckpositionen der Bestellung, nach Positionsnummer.
     *
     * @return list<array{lineItemId: string, positionNumber: string, lineItemLabel: string, quantity: int, dueDate: ?string}>
     */
    public function forOrder(string $orderId, Context $context): array
    {
        if ($this->positionTargetProvider === null || !method_exists($this->positionTargetProvider, 'forOrder') || !Uuid::isValid($orderId)) {
            return [];
        }
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $order = $this->connection->fetchAssociative(
            'SELECT order_number, custom_fields FROM `order` WHERE id = :id AND version_id = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => $live],
        );
        if ($order === false) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(li.id)) AS id, li.position, li.label, li.quantity, li.payload
             FROM order_line_item li
             WHERE li.order_id = :order AND li.order_version_id = :live AND li.version_id = :live AND li.parent_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = li.id AND j.kind IS NULL AND j.status <> :cancelled)
               AND NOT EXISTS (SELECT 1 FROM ld_opus_line_item_closed c WHERE c.line_item_id = li.id)
             ORDER BY li.position',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => $live, 'cancelled' => JobStatus::CANCELLED],
        );
        $candidates = [];
        foreach ($rows as $row) {
            $payload = \is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
            if (\is_array($payload) && self::requiresArtwork($payload)) {
                $candidates[] = $row + ['decoded' => $payload];
            }
        }
        if ($candidates === []) {
            return [];
        }
        $targets = $this->positionTargetProvider->forOrder($orderId, $context);
        if (!\is_array($targets)) {
            return [];
        }
        $orderFields = \is_string($order['custom_fields']) ? (json_decode($order['custom_fields'], true) ?: []) : [];
        $result = [];
        foreach ($candidates as $row) {
            if (($targets[$row['id']]['internal'] ?? false) !== true) {
                continue;
            }
            $due = self::day($row['decoded']['ldDeliveryDate'] ?? null) ?? self::day(\is_array($orderFields) ? ($orderFields['ld_delivery_date'] ?? null) : null);
            $result[] = [
                'lineItemId' => $row['id'],
                'positionNumber' => JobNumber::base((string) $order['order_number'], (int) $row['position']),
                'lineItemLabel' => mb_substr((string) $row['label'], 0, 255),
                'quantity' => max(1, (int) $row['quantity']),
                'dueDate' => $due,
            ];
        }

        return $result;
    }

    /**
     * Ordo meldet die Position storniert bzw. versendet (auch ohne Job). Idempotent.
     *
     * @return string|null Bestellung der Position, null ohne Position
     */
    public function close(string $lineItemId, string $reason): ?string
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $orderId = $this->orderOf($lineItemId);
        if ($orderId === null) {
            return null;
        }
        $this->connection->executeStatement(
            'INSERT IGNORE INTO ld_opus_line_item_closed (line_item_id, order_id, reason, created_at) VALUES (:id, :order, :reason, :at)',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'order' => Uuid::fromHexToBytes($orderId), 'reason' => $reason, 'at' => ShipmentGroupKeeper::storage(OpusTime::now())],
        );

        return $orderId;
    }

    /**
     * Gemeldeter Abschluss je Position (cancelled/shipped), für den Grund im Protokoll.
     *
     * @param list<string> $lineItemIds
     *
     * @return array<string, string>
     */
    public function closedReasons(array $lineItemIds): array
    {
        $lineItemIds = array_values(array_filter($lineItemIds, [Uuid::class, 'isValid']));
        if ($lineItemIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(line_item_id)), reason FROM ld_opus_line_item_closed WHERE line_item_id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($lineItemIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        return array_map('strval', $rows);
    }

    /**
     * Positionen, die inzwischen einen (nicht abgebrochenen) normalen Job haben.
     *
     * @param list<string> $lineItemIds
     *
     * @return list<string>
     */
    public function withJob(array $lineItemIds): array
    {
        $lineItemIds = array_values(array_filter($lineItemIds, [Uuid::class, 'isValid']));
        if ($lineItemIds === []) {
            return [];
        }

        return $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE order_line_item_id IN (:ids) AND kind IS NULL AND status <> :cancelled',
            ['ids' => Uuid::fromHexToBytesList($lineItemIds), 'cancelled' => JobStatus::CANCELLED],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    /**
     * Bestellung einer Position (Live-Version).
     */
    public function orderOf(string $lineItemId): ?string
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $orderId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(order_id)) FROM order_line_item WHERE id = :id AND version_id = :live',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return \is_string($orderId) ? $orderId : null;
    }

    /**
     * Termin als Tag (Y-m-d) in Opus' Zeitzone, wie die Gruppe ihn speichert (JobService::dueAt).
     */
    private static function day(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value, OpusTime::zone());
        } catch (\Exception) {
            return null;
        }

        return OpusTime::date($date->setTimezone(OpusTime::zone())->setTime(0, 0));
    }
}
