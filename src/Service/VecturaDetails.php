<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * R21-1: lesbarer Klartext (detail) zu Vecturas Warnungen und Ablehnungen bei der Versandmeldung, in der Sprache des
 * Benutzers. Aus den Zusatzfeldern nach Vecturas Vertrag (sendungen.md §1, §5.3):
 * - quantity_exceeded {orderLineItemId, ordered, reported}, tracking_code_invalid / carrier_unknown {trackingCode},
 *   duplicate_tracking {shipmentId, externalId, trackingCodes[], addedLineItems[{orderLineItemId, quantity}]}
 * - Fehler (ShipmentException): order_not_found, line_item_not_found (ID steht in der Meldung), delivery_not_found
 * Eine Position heißt wie im Arbeitsplatz: Jobnummer und Name, z. B. 10011-1 „Aufkleber rund“. Fehlen Felder, bleibt
 * Vecturas eigener Text (detail bzw. message). Kein neues Feld, Vertrag unverändert: nur der Inhalt von detail.
 */
final class VecturaDetails
{
    /** @var array<string, string> orderLineItemId → „10011-1 „Name““ */
    private array $positions = [];

    private ?string $orderNumber = null;

    /**
     * @param array<string, mixed> $group Gruppe aus ShipmentGroupReader (members mit lineItemId, jobNumber, lineItemLabel)
     */
    public function __construct(private readonly Connection $connection, private readonly array $group, private readonly bool $german)
    {
        foreach ($group['members'] ?? [] as $m) {
            $id = \is_string($m['lineItemId'] ?? null) ? strtolower($m['lineItemId']) : '';
            if ($id !== '' && !isset($this->positions[$id])) {
                $this->positions[$id] = self::position((string) $m['jobNumber'], (string) $m['lineItemLabel'], $german);
            }
        }
    }

    /**
     * @param array<string, mixed>|string $warning
     *
     * @return array{code: string, detail: string}
     */
    public function warning(array|string $warning): array
    {
        if (\is_string($warning)) {
            return ['code' => 'warning', 'detail' => $warning];
        }
        $code = (string) ($warning['code'] ?? 'warning');
        $fallback = (string) ($warning['detail'] ?? $warning['message'] ?? '');
        $de = $this->german;
        $detail = match ($code) {
            'quantity_exceeded' => isset($warning['orderLineItemId'], $warning['ordered'], $warning['reported'])
                ? \sprintf($de ? 'Position %s: bestellt %s, gemeldet %s' : 'Item %s: ordered %s, reported %s',
                    $this->positionOf((string) $warning['orderLineItemId']), self::number($warning['ordered']), self::number($warning['reported']))
                : null,
            'tracking_code_invalid' => \is_string($warning['trackingCode'] ?? null)
                ? \sprintf($de ? 'Sendungsnummer %s ist ungültig und wurde übersprungen' : 'Tracking number %s is invalid and was skipped', self::quote($warning['trackingCode'], $de))
                : null,
            'carrier_unknown' => \is_string($warning['trackingCode'] ?? null)
                ? \sprintf($de ? 'Zu Sendungsnummer %s wurde kein Versanddienstleister erkannt; sie steht ohne Verfolgungslink an der Sendung'
                    : 'No carrier detected for tracking number %s; it is stored without a tracking link', self::quote($warning['trackingCode'], $de))
                : null,
            'duplicate_tracking' => $this->duplicate($warning),
            default => null,
        };

        return ['code' => $code, 'detail' => $detail ?? ($fallback !== '' ? $fallback : $code)];
    }

    /**
     * @return array{code: string, detail: string}
     */
    public function error(string $code, string $message): array
    {
        $de = $this->german;
        $detail = match ($code) {
            'line_item_not_found' => preg_match('/\b([0-9a-f]{32})\b/i', $message, $hit) === 1
                ? \sprintf($de ? 'Position %s gehört nicht (mehr) zur Bestellung %s' : 'Item %s no longer belongs to order %s', $this->positionOf($hit[1]), $this->orderNumber())
                : null,
            'order_not_found' => \sprintf($de ? 'Bestellung %s nicht gefunden' : 'Order %s not found', $this->orderNumber()),
            'delivery_not_found' => \sprintf($de ? 'Bestellung %s hat keine Lieferung' : 'Order %s has no delivery', $this->orderNumber()),
            default => null,
        };

        return ['code' => $code !== '' ? $code : 'unknown', 'detail' => $detail ?? ($message !== '' ? $message : ($code !== '' ? $code : 'unknown'))];
    }

    /**
     * @param array<string, mixed> $warning
     */
    private function duplicate(array $warning): ?string
    {
        $codes = array_values(array_filter(\is_array($warning['trackingCodes'] ?? null) ? $warning['trackingCodes'] : [], 'is_string'));
        if ($codes === []) {
            return null;
        }
        $de = $this->german;
        $own = ($warning['externalId'] ?? null) === 'opus:' . ($this->group['id'] ?? '');
        $list = implode(', ', $codes);
        $text = \count($codes) === 1
            ? \sprintf($de ? ($own ? 'Nummer %s ist schon an dieser Sendung gemeldet' : 'Nummer %s ist schon an einer anderen Sendung') : ($own ? 'Number %s was already reported for this shipment' : 'Number %s already belongs to another shipment'), $list)
            : \sprintf($de ? ($own ? 'Nummern %s sind schon an dieser Sendung gemeldet' : 'Nummern %s sind schon an einer anderen Sendung') : ($own ? 'Numbers %s were already reported for this shipment' : 'Numbers %s already belong to another shipment'), $list);
        $text .= $de ? ', keine neue Sendung' : ', no new shipment';
        $added = [];
        foreach (\is_array($warning['addedLineItems'] ?? null) ? $warning['addedLineItems'] : [] as $item) {
            if (\is_array($item) && \is_string($item['orderLineItemId'] ?? null)) {
                $added[] = $this->positionOf($item['orderLineItemId']) . (isset($item['quantity']) ? ' +' . self::number($item['quantity']) : '');
            }
        }
        if ($added !== []) {
            $text .= ($de ? '; ergänzt: ' : '; added: ') . implode(', ', $added);
        }

        return $text;
    }

    private function positionOf(string $lineItemId): string
    {
        $id = strtolower($lineItemId);
        if (isset($this->positions[$id])) {
            return $this->positions[$id];
        }
        if (!Uuid::isValid($id)) {
            return $lineItemId;
        }
        // Position außerhalb der Gruppe: Job der Position, sonst nur der Name der Bestellposition
        $row = $this->connection->fetchAssociative(
            'SELECT j.job_number, COALESCE(j.label, oli.label) AS label FROM order_line_item oli
             LEFT JOIN ld_opus_job j ON j.order_line_item_id = oli.id AND j.status <> :cancelled
             WHERE oli.id = :id AND oli.version_id = :live ORDER BY j.job_number LIMIT 1',
            ['id' => Uuid::fromHexToBytes($id), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => 'cancelled'],
        );

        return $this->positions[$id] = \is_array($row)
            ? ($row['job_number'] !== null ? self::position((string) $row['job_number'], (string) $row['label'], $this->german) : self::quote((string) $row['label'], $this->german))
            : $lineItemId;
    }

    private function orderNumber(): string
    {
        if ($this->orderNumber === null) {
            $number = \is_string($this->group['orderId'] ?? null) && Uuid::isValid($this->group['orderId'])
                ? $this->connection->fetchOne('SELECT order_number FROM `order` WHERE id = :id AND version_id = :live',
                    ['id' => Uuid::fromHexToBytes($this->group['orderId']), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)])
                : false;
            $this->orderNumber = \is_string($number) && $number !== '' ? $number : (string) ($this->group['orderId'] ?? '–');
        }

        return $this->orderNumber;
    }

    private static function position(string $jobNumber, string $label, bool $german): string
    {
        return trim($label) !== '' ? $jobNumber . ' ' . self::quote(trim($label), $german) : $jobNumber;
    }

    private static function quote(string $text, bool $german): string
    {
        return $german ? '„' . $text . '“' : '“' . $text . '”';
    }

    private static function number(mixed $value): string
    {
        return is_numeric($value) ? (string) (0 + $value) : (string) $value;
    }
}
