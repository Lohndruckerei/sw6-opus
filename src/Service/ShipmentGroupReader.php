<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.12 (README „Sammelversand“): liest Sendungsgruppen (Tabelle ld_opus_shipment_group) und den Stand ihrer Jobs.
 * Ändert nichts. „Angekommen“ = alle Schritte vor dem Versand-Schritt erledigt oder übersprungen; Versand-Schritt =
 * der letzte nicht übersprungene Schritt an der Station mit code shipping.
 *
 * 0.13 (N6c): Teilmengen. Eine fertige Gruppe hält Menge und Prüfliste je Job fest (quantities, checklists); ein Job
 * mit Restmenge läuft in der Restgruppe (origin partial) weiter, gehört aber über quantities weiter zur fertigen Gruppe.
 * groupQuantity = festgehaltene Menge bzw. bestellt minus schon versendet; shippedQuantity = mit anderen fertigen Gruppen.
 */
class ShipmentGroupReader
{
    public const DONE = 'done';
    public const READY = 'ready';
    public const COLLECTING = 'collecting';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationAccess $stationAccess,
    ) {
    }

    /**
     * Gibt es eine Station „Versand“? Ohne sie gibt es keine Gruppen.
     */
    public function shippingStationId(): ?string
    {
        $id = $this->connection->fetchOne('SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE code = :code', ['code' => StationCode::SHIPPING]);

        return \is_string($id) ? $id : null;
    }

    /**
     * Gruppe je Job für Akte und Liste: Versand-Schritt, ob er auf die Gruppe wartet (held) und die Kurzform.
     *
     * @param list<string> $jobIds
     *
     * @return array<string, array{groupId: string, stepId: ?string, held: bool, open: bool, collect: array<string, mixed>}>
     */
    public function forJobs(array $jobIds, ?Context $context = null): array
    {
        $jobIds = array_values(array_filter($jobIds, [Uuid::class, 'isValid']));
        if ($jobIds === []) {
            return [];
        }
        $groupIds = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(shipment_group_id)) FROM ld_opus_job WHERE id IN (:ids) AND shipment_group_id IS NOT NULL',
            ['ids' => Uuid::fromHexToBytesList($jobIds)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        $groups = $this->groups($groupIds);
        // Rechte einmal je Aufruf, nicht je Gruppe (je zwei Abfragen)
        $rights = $context !== null && $groups !== [] ? $this->rights($context) : null;
        foreach ($groups as $group) {
            $brief = $this->brief($group, $context, $rights);
            foreach ($group['members'] as $member) {
                if (!\in_array($member['jobId'], $jobIds, true)) {
                    continue;
                }
                $result[$member['jobId']] = [
                    'groupId' => $group['id'],
                    'stepId' => $member['stepId'],
                    'held' => $member['held'],
                    'open' => $group['status'] !== self::DONE,
                    'collect' => $brief,
                ];
            }
        }

        return $result;
    }

    /**
     * Gruppen mit Jobs und deren Stand (intern).
     *
     * @param list<string> $groupIds
     *
     * @return list<array<string, mixed>>
     */
    public function groups(array $groupIds, bool $german = true): array
    {
        $groupIds = array_values(array_unique(array_filter($groupIds, [Uuid::class, 'isValid'])));
        if ($groupIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(g.id)) AS id, LOWER(HEX(g.order_id)) AS order_id, LOWER(HEX(g.order_version_id)) AS order_version_id, g.group_key, g.label, g.origin,
                    g.status, g.due_date, g.address_key, g.pickup, g.tracking_codes, g.notify_customer, LOWER(HEX(g.vectura_shipment_id)) AS vectura_shipment_id,
                    g.release_info, g.pending_line_items, g.finished_at, g.finished_by_type, LOWER(HEX(g.finished_by_id)) AS finished_by_id, g.finished_by_name, g.revision,
                    g.quantities, g.checklists, LOWER(HEX(g.from_group_id)) AS from_group_id,
                    o.id IS NOT NULL AS order_found, o.custom_fields AS order_custom_fields
             FROM ld_opus_shipment_group g
             LEFT JOIN `order` o ON o.id = g.order_id AND o.version_id = :live
             WHERE g.id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($groupIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY],
        );
        // 0.13: Mitglieder fertiger Teilsendungen (quantities) gehören dazu, auch wenn der Job weitergezogen ist
        $snapshots = [];
        foreach ($rows as $row) {
            $quantities = self::jsonMap($row['quantities']);
            if ($row['status'] === self::DONE && $quantities !== null) {
                $snapshots[$row['id']] = array_values(array_filter(array_map('strval', array_keys($quantities)), [Uuid::class, 'isValid']));
            }
        }
        $members = $this->members(array_column($rows, 'id'), $german, $snapshots);
        $shipped = $this->shippedSnapshots(array_values(array_unique(array_column($rows, 'order_id'))));
        $groups = [];
        foreach ($rows as $row) {
            $list = $members[$row['id']] ?? [];
            $done = $row['status'] === self::DONE;
            $own = self::jsonMap($row['quantities']) ?? [];
            $finishedAt = $row['finished_at'] !== null ? (string) $row['finished_at'] : null;
            foreach ($list as &$m) {
                $other = 0;
                foreach ($shipped[$row['order_id']] ?? [] as $snap) {
                    if ($snap['groupId'] === $row['id'] || !isset($snap['quantities'][$m['jobId']])) {
                        continue;
                    }
                    // fertige Gruppe: nur, was vorher ging; offene: alles schon Versendete
                    if ($done && ($finishedAt === null || $snap['finishedAt'] === null || $snap['finishedAt'] >= $finishedAt)) {
                        continue;
                    }
                    $other += (int) $snap['quantities'][$m['jobId']];
                }
                $ordered = max(1, $m['quantity']);
                $m['groupQuantity'] = isset($own[$m['jobId']]) && is_numeric($own[$m['jobId']]) ? max(1, (int) $own[$m['jobId']]) : max(1, $ordered - $other);
                $m['shippedQuantity'] = $other;
                $m['started'] = $done || \in_array($m['stepStatus'], [StepStatus::IN_PROGRESS, StepStatus::DONE], true);
            }
            unset($m);
            $active = array_values(array_filter($list, static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED));
            $release = self::jsonMap($row['release_info']);
            // 0.17: offene Druckpositionen ohne Job (zuletzt bewertet, ShipmentGroupKeeper); nur bei offenen Gruppen
            $pending = $done ? [] : self::pendingList($row['pending_line_items']);
            $group = [
                'id' => $row['id'],
                'orderId' => $row['order_id'],
                'orderVersionId' => $row['order_version_id'],
                'groupKey' => (string) $row['group_key'],
                'label' => (string) $row['label'],
                'origin' => (string) $row['origin'],
                'status' => (string) $row['status'],
                'dueDate' => $row['due_date'] !== null ? substr((string) $row['due_date'], 0, 10) : null,
                'addressKey' => $row['address_key'],
                // 0.12.1: beim Lesen aus der Bestellung (eine Quelle, auch für schon angelegte Gruppen); Spalte nur Rückfall ohne Bestellung
                'pickup' => (bool) $row['order_found'] ? self::pickup($row['order_custom_fields']) : (bool) $row['pickup'],
                'arrived' => \count(array_filter($active, static fn (array $m) => $m['arrived'])),
                'total' => \count($active) + \count($pending),
                'pending' => $pending,
                'members' => array_map(static fn (array $m) => $m + ['held' => !$done && $row['status'] === self::COLLECTING && $m['arrived'] && $m['stepStatus'] === StepStatus::WAITING], $list),
                'trackingCodes' => self::jsonList($row['tracking_codes']),
                'notifyCustomer' => $row['notify_customer'] !== null ? (bool) $row['notify_customer'] : null,
                'vecturaShipmentId' => $row['vectura_shipment_id'] ?: null,
                'release' => $release,
                'fromGroupId' => $row['from_group_id'] ?: (\is_string($release['fromGroupId'] ?? null) ? $release['fromGroupId'] : null),
                'quantities' => $own,
                'checklists' => self::jsonMap($row['checklists']) ?? [],
                'finishedAt' => self::time($row['finished_at']),
                'finishedBy' => $row['finished_by_name'] !== null ? ['type' => (string) $row['finished_by_type'], 'name' => (string) $row['finished_by_name'], 'userId' => $row['finished_by_id'] ?: null] : null,
                'revision' => (int) $row['revision'],
            ];
            // ein angehaltener Versand-Schritt hält die Gruppe an (README 0.12, Rückmeldung Arbeitsplatz)
            $group['blocked'] = array_values(array_filter($active, static fn (array $m) => $m['arrived'] && $m['stepStatus'] === StepStatus::BLOCKED));
            // 0.13: Schritte, die „Verpacken beginnen“ noch starten kann
            $group['startable'] = array_values(array_filter($active, static fn (array $m) => $m['arrived'] && $m['stepId'] !== null && $m['stepStatus'] === StepStatus::WAITING));
            $group['startedCount'] = \count(array_filter($active, static fn (array $m) => $m['stepStatus'] === StepStatus::IN_PROGRESS));
            // 0.14: Reklamation der Gruppe (origin complaint: aus ihrem REKLA-Job, Ordos Nummer der Reklamation unverändert)
            $rekla = null;
            if ($group['origin'] === 'complaint') {
                foreach ($list as $m) {
                    if ($m['complaintId'] !== null) {
                        $rekla = $m;
                        break;
                    }
                }
            }
            $group['complaintId'] = $rekla['complaintId'] ?? null;
            $group['complaintNumber'] = $rekla['complaintNumber'] ?? null;
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function group(string $groupId, bool $german = true): ?array
    {
        return $this->groups([$groupId], $german)[0] ?? null;
    }

    /**
     * groupBrief (step.collect, queueItem.collect).
     *
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    public function brief(array $group, ?Context $context = null, ?array $rights = null): array
    {
        $waiting = [];
        if ($group['status'] === self::COLLECTING) {
            foreach ($group['members'] as $m) {
                if ($m['jobStatus'] !== JobStatus::CANCELLED && !$m['arrived']) {
                    $waiting[] = ['jobId' => $m['jobId'], 'jobNumber' => $m['jobNumber'], 'station' => $m['currentStation'], 'blocked' => $m['blocked'] !== null];
                }
            }
        }

        return [
            'groupId' => $group['id'],
            'label' => $group['label'],
            'status' => $group['status'],
            'arrived' => $group['arrived'],
            'total' => max(1, $group['total']),
            'pending' => \count($group['pending']),
            'pickup' => $group['pickup'],
            'started' => $group['startedCount'],
            'allowedActions' => $context !== null ? $this->groupActions($group, $rights ?? $this->rights($context)) : [],
            'waitingFor' => $waiting,
        ];
    }

    /**
     * shipmentGroup in Ereignissen (events.schema.json).
     *
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    public static function eventGroup(array $group): array
    {
        return [
            'groupId' => $group['id'],
            'groupKey' => $group['groupKey'],
            'label' => $group['label'],
            'status' => $group['status'],
            'arrived' => $group['arrived'],
            'total' => $group['total'],
            'pickup' => $group['pickup'],
            'lineItemIds' => array_values(array_map(static fn (array $m) => $m['lineItemId'], array_filter($group['members'], static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED))),
            'lineItems' => self::lineItems($group),
            // 0.14
            'origin' => $group['origin'],
            'complaintId' => $group['complaintId'] ?? null,
            'complaintNumber' => $group['complaintNumber'] ?? null,
        ];
    }

    /**
     * 0.13: Menge je Position in dieser Gruppe (Form wie Vecturas registerExternal), immer > 0.
     *
     * @param array<string, mixed> $group
     *
     * @return list<array{orderLineItemId: string, quantity: int}>
     */
    public static function lineItems(array $group, array $override = []): array
    {
        $sum = [];
        foreach ($group['members'] as $m) {
            if ($m['jobStatus'] === JobStatus::CANCELLED || !\is_string($m['lineItemId']) || $m['lineItemId'] === '') {
                continue;
            }
            $sum[$m['lineItemId']] = ($sum[$m['lineItemId']] ?? 0) + max(1, (int) ($override[$m['jobId']] ?? $m['groupQuantity'] ?? $m['quantity']));
        }
        $result = [];
        foreach ($sum as $id => $quantity) {
            $result[] = ['orderLineItemId' => $id, 'quantity' => $quantity];
        }

        return $result;
    }

    /**
     * shipmentGroup für den Versand-Schritt eines Jobs (null = nicht in einer Gruppe bzw. anderer Schritt).
     *
     * @return array<string, mixed>|null
     */
    public function eventGroupForStep(string $jobId, string $stepId): ?array
    {
        $groupId = $this->connection->fetchOne('SELECT LOWER(HEX(shipment_group_id)) FROM ld_opus_job WHERE id = :id', ['id' => Uuid::fromHexToBytes($jobId)]);
        if (!\is_string($groupId) || $groupId === '') {
            return null;
        }
        $group = $this->group($groupId);
        if ($group === null) {
            return null;
        }
        foreach ($group['members'] as $m) {
            if ($m['jobId'] === $jobId && $m['stepId'] === $stepId) {
                return self::eventGroup($group);
            }
        }

        return null;
    }

    /**
     * Versand-Ansicht einer Bestellung (admin-shipping.schema.json#/$defs/shippingView).
     *
     * @return array<string, mixed>|null null = Bestellung ohne Jobs
     */
    public function view(string $orderId, Context $context, bool $german, bool $vectura): ?array
    {
        if (!Uuid::isValid($orderId)) {
            return null;
        }
        $order = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.id)) AS id, o.order_number, o.order_date_time, o.custom_fields, LOWER(HEX(o.version_id)) AS version_id
             FROM `order` o WHERE o.id = :id AND o.version_id = :version',
            ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        if ($order === false) {
            return null;
        }
        $groupIds = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = :id',
            ['id' => Uuid::fromHexToBytes($orderId)],
        );
        $groups = $this->groups($groupIds, $german);
        usort($groups, static fn (array $a, array $b) => [$a['status'] === self::DONE, self::keyNumber($a['groupKey']), $a['groupKey']] <=> [$b['status'] === self::DONE, self::keyNumber($b['groupKey']), $b['groupKey']]);
        $delivery = $this->delivery($orderId);
        $pickup = self::pickup($order['custom_fields']);
        $internal = (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT order_line_item_id) FROM ld_opus_job WHERE order_id = :id AND status <> :cancelled',
            ['id' => Uuid::fromHexToBytes($orderId), 'cancelled' => JobStatus::CANCELLED],
        );
        $lineItems = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM order_line_item WHERE order_id = :id AND version_id = :version AND parent_id IS NULL AND type IN ('product', 'custom')",
            ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        $source = $context->getSource();
        $mayOpenOrder = !$source instanceof AdminApiSource || $source->isAllowed('order:read');
        $rights = $this->rights($context);

        return [
            'order' => [
                'id' => $order['id'],
                'orderNumber' => (string) $order['order_number'],
                'orderDate' => self::time($order['order_date_time']),
                'adminUrl' => $mayOpenOrder ? '#/sw/order/detail/' . $order['id'] : null,
            ],
            'pickup' => $pickup,
            'vectura' => $vectura,
            'groups' => array_map(fn (array $g) => $this->format($g, $delivery, $rights), $groups),
            'externalLineItems' => max(0, $lineItems - $internal),
        ];
    }

    /**
     * Lieferadresse und Versandart der (einen) Lieferung der Bestellung; Schlüssel der Adresse für die Gruppenbildung.
     *
     * @return array{addressKey: ?string, address: ?array<string, mixed>, shippingMethod: ?array{id: string, name: string}}
     */
    public function delivery(string $orderId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(d.shipping_order_address_id)) AS address_id, LOWER(HEX(d.shipping_method_id)) AS method_id,
                    a.first_name, a.last_name, a.company, a.street, a.additional_address_line1, a.zipcode, a.city, c.iso,
                    COALESCE(smt.name, smt2.name) AS method_name
             FROM order_delivery d
             LEFT JOIN order_address a ON a.id = d.shipping_order_address_id AND a.version_id = d.version_id
             LEFT JOIN country c ON c.id = a.country_id
             LEFT JOIN shipping_method_translation smt ON smt.shipping_method_id = d.shipping_method_id AND smt.language_id = :lang
             LEFT JOIN shipping_method_translation smt2 ON smt2.shipping_method_id = d.shipping_method_id AND smt2.language_id <> :lang
             WHERE d.order_id = :id AND d.version_id = :version
             ORDER BY d.created_at LIMIT 1',
            ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'lang' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
        if ($row === false) {
            return ['addressKey' => null, 'address' => null, 'shippingMethod' => null];
        }
        $street = trim((string) $row['street']);
        if (\is_string($row['additional_address_line1']) && trim($row['additional_address_line1']) !== '') {
            $street .= ', ' . trim($row['additional_address_line1']);
        }

        return [
            'addressKey' => $row['address_id'] ?: null,
            'address' => $row['address_id'] ? [
                'name' => trim($row['first_name'] . ' ' . $row['last_name']),
                'company' => \is_string($row['company']) && trim($row['company']) !== '' ? trim($row['company']) : null,
                'street' => $street,
                'zipcode' => (string) $row['zipcode'],
                'city' => (string) $row['city'],
                'countryIso' => \is_string($row['iso']) && preg_match('/^[A-Z]{2}$/', $row['iso']) === 1 ? $row['iso'] : 'DE',
            ] : null,
            'shippingMethod' => $row['method_id'] ? ['id' => $row['method_id'], 'name' => (string) ($row['method_name'] ?? '')] : null,
        ];
    }

    /**
     * Abholung = order.customFields.ld_vectura_pickup (Vertrag 0.12). Vectura schreibt ein Objekt {schema: 1, address, hint,
     * hintKey, date} (Vectura-Vertrag „Abholung“, nur bei der Versandart Abholung); alte Bool-Werte bleiben gültig.
     */
    public static function pickup(mixed $customFields): bool
    {
        $fields = \is_string($customFields) ? json_decode($customFields, true) : $customFields;
        $value = \is_array($fields) ? ($fields['ld_vectura_pickup'] ?? null) : null;
        if (\is_array($value)) {
            return is_numeric($value['schema'] ?? null) && (int) $value['schema'] >= 1;
        }

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    /**
     * Darf der Benutzer an „Versand“ arbeiten (ld_opus.worker mit Zuordnung) bzw. planen?
     *
     * @return array{worker: bool, planner: bool}
     */
    public function rights(Context $context): array
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource) {
            return ['worker' => true, 'planner' => true];
        }
        $allowed = static fn (string $p): bool => $source->isAllowed($p);
        $station = $this->shippingStationId();
        $visible = $this->stationAccess->visibleStationIds($context);
        $assigned = $visible === null || ($station !== null && \in_array($station, $visible, true));

        return ['worker' => $allowed('ld_opus.worker') && $assigned, 'planner' => $allowed('ld_opus.planner')];
    }

    /**
     * @param array<string, mixed> $group
     * @param array<string, mixed> $delivery
     *
     * @return array<string, mixed>
     */
    private function format(array $group, array $delivery, array $rights): array
    {
        $actions = $this->groupActions($group, $rights);

        return [
            'id' => $group['id'],
            'orderId' => $group['orderId'],
            'groupKey' => $group['groupKey'],
            'label' => $group['label'],
            'origin' => $group['origin'],
            'status' => $group['status'],
            'dueDate' => $group['dueDate'],
            'pickup' => $group['pickup'],
            'address' => $group['pickup'] ? null : $delivery['address'],
            'shippingMethod' => $delivery['shippingMethod'],
            'arrived' => $group['arrived'],
            'total' => $group['total'],
            'jobs' => array_map(static fn (array $m) => [
                'jobId' => $m['jobId'],
                'jobNumber' => $m['jobNumber'],
                'kind' => $m['kind'] ?? null, // 0.14: Chip
                'lineItemId' => $m['lineItemId'],
                'lineItemLabel' => $m['lineItemLabel'],
                'quantity' => max(1, $m['quantity']),
                'groupQuantity' => $m['groupQuantity'],
                'shippedQuantity' => $m['shippedQuantity'],
                'jobStatus' => $m['jobStatus'],
                'stepId' => $m['stepId'],
                'arrived' => $m['arrived'],
                'currentStation' => $m['arrived'] || $m['jobStatus'] === JobStatus::CANCELLED ? null : $m['currentStation'],
                'blocked' => $m['jobStatus'] === JobStatus::CANCELLED ? null : $m['blocked'],
                'started' => $m['started'],
                'checklist' => null, // füllt ShipmentActionService (braucht den Job)
                'allowedActions' => self::stepActions($group, $m, $rights),
            ], $group['members']),
            'pendingPositions' => $group['pending'],
            'trackingCodes' => $group['trackingCodes'],
            'notifyCustomer' => $group['status'] === self::DONE ? $group['notifyCustomer'] : null,
            'vecturaShipmentId' => $group['vecturaShipmentId'],
            'release' => $group['release'],
            'fromGroupId' => $group['fromGroupId'],
            'finishedAt' => $group['finishedAt'],
            'finishedBy' => $group['finishedBy'],
            'revision' => $group['revision'],
            'allowedActions' => $actions,
        ];
    }

    /**
     * Aktionen der Gruppe (shipmentGroup.allowedActions, groupBrief.allowedActions).
     *
     * @param array<string, mixed>               $group
     * @param array{worker: bool, planner: bool} $rights
     *
     * @return list<string>
     */
    public function groupActions(array $group, array $rights): array
    {
        $actions = [];
        if ($group['status'] === self::DONE) {
            return $actions;
        }
        if ($rights['worker'] || $rights['planner']) {
            $actions[] = 'move';
        }
        if ($rights['planner'] && $group['status'] === self::COLLECTING && $group['arrived'] > 0) {
            $actions[] = 'release';
        }
        if ($rights['worker'] && $group['status'] === self::READY && $group['blocked'] === []) {
            if ($group['startable'] !== []) {
                $actions[] = 'start';
            }
            $actions[] = $group['pickup'] ? 'pickupReady' : 'finish';
        }

        return $actions;
    }

    /**
     * 0.13: Aktionen am Schritt der Sammelstation je Position (groupJob.allowedActions), wie step.allowedActions.
     *
     * @param array<string, mixed>               $group
     * @param array<string, mixed>               $m
     * @param array{worker: bool, planner: bool} $rights
     *
     * @return list<string>
     */
    private static function stepActions(array $group, array $m, array $rights): array
    {
        if (!$rights['worker'] || $group['status'] === self::DONE || $m['jobStatus'] === JobStatus::CANCELLED || $m['stepId'] === null || !$m['arrived']) {
            return [];
        }

        return match ($m['stepStatus']) {
            StepStatus::WAITING => $group['status'] === self::READY ? ['start', 'block'] : [],
            StepStatus::IN_PROGRESS => ['block'],
            StepStatus::BLOCKED => ['unblock'],
            default => [],
        };
    }

    /**
     * 0.13: fertige Teilsendungen je Bestellung (Gruppe, Zeit, Menge je Job).
     *
     * @param list<string> $orderIds
     *
     * @return array<string, list<array{groupId: string, finishedAt: ?string, quantities: array<string, mixed>}>>
     */
    private function shippedSnapshots(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(order_id)) AS order_id, finished_at, quantities FROM ld_opus_shipment_group
             WHERE order_id IN (:ids) AND status = :done AND quantities IS NOT NULL',
            ['ids' => Uuid::fromHexToBytesList($orderIds), 'done' => self::DONE],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['order_id']][] = ['groupId' => $row['id'], 'finishedAt' => $row['finished_at'] !== null ? (string) $row['finished_at'] : null, 'quantities' => self::jsonMap($row['quantities']) ?? []];
        }

        return $result;
    }

    /**
     * Jobs je Gruppe mit Versand-Schritt, „angekommen“, aktueller Station und Halt.
     *
     * @param list<string>                $groupIds
     * @param array<string, list<string>> $snapshots fertige Gruppen mit festgehaltenen Jobs (0.13)
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function members(array $groupIds, bool $german, array $snapshots = []): array
    {
        if ($groupIds === []) {
            return [];
        }
        $snapshotJobs = array_values(array_unique(array_merge([], ...array_values($snapshots))));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(j.id)) AS id, LOWER(HEX(j.shipment_group_id)) AS group_id, j.job_number, j.status, LOWER(HEX(j.order_line_item_id)) AS line_item_id,
                    j.label, j.quantity, oli.position, j.kind, LOWER(HEX(j.complaint_id)) AS complaint_id, j.replacement
             FROM ld_opus_job j
             LEFT JOIN order_line_item oli ON oli.id = j.order_line_item_id AND oli.version_id = :version
             WHERE j.shipment_group_id IN (:ids)' . ($snapshotJobs !== [] ? ' OR j.id IN (:jobs)' : ''),
            ['ids' => Uuid::fromHexToBytesList($groupIds), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'jobs' => Uuid::fromHexToBytesList($snapshotJobs)],
            ['ids' => ArrayParameterType::BINARY, 'jobs' => ArrayParameterType::BINARY],
        );
        if ($rows === []) {
            return [];
        }
        // ein Job je Gruppe: über seine aktuelle Gruppe und über jede fertige Teilsendung, die ihn festhält
        $jobs = [];
        foreach ($rows as $row) {
            $in = [];
            if ($row['group_id'] !== null && $row['group_id'] !== '' && \in_array($row['group_id'], $groupIds, true)) {
                $in[$row['group_id']] = true;
            }
            foreach ($snapshots as $gid => $ids) {
                if (\in_array($row['id'], $ids, true)) {
                    $in[$gid] = true;
                }
            }
            foreach (array_keys($in) as $gid) {
                $jobs[] = ['group_id' => (string) $gid] + $row;
            }
        }
        $steps = [];
        foreach ($this->stepRows(array_values(array_unique(array_column($jobs, 'id')))) as $row) {
            $steps[$row['job_id']][] = $row;
        }
        $result = [];
        foreach ($jobs as $job) {
            $state = self::state($steps[$job['id']] ?? [], $german);
            $result[$job['group_id']][] = [
                'jobId' => $job['id'],
                'jobNumber' => (string) $job['job_number'],
                'jobStatus' => (string) $job['status'],
                'lineItemId' => $job['line_item_id'],
                'lineItemLabel' => (string) $job['label'],
                'quantity' => (int) $job['quantity'],
                'position' => $job['position'] !== null ? (int) $job['position'] : \PHP_INT_MAX,
                // 0.14
                'kind' => $job['kind'],
                'complaintId' => $job['complaint_id'] ?: null,
                'complaintNumber' => (self::jsonMap($job['replacement'])['complaint']['complaintNumber'] ?? null),
            ] + $state;
        }
        foreach ($result as &$list) {
            usort($list, static fn (array $a, array $b) => [$a['position'], $a['jobNumber']] <=> [$b['position'], $b['jobNumber']]);
        }

        return $result;
    }

    /**
     * Schritte der Jobs (nach Position) mit Station.
     *
     * @param list<string> $jobIds
     *
     * @return list<array<string, mixed>>
     */
    public function stepRows(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }

        return $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.job_id)) AS job_id, LOWER(HEX(s.id)) AS id, s.position, s.status, s.block_reason_code, s.block_reason, s.status_key,
                    LOWER(HEX(st.id)) AS station_id, st.code, st.name, st.short_name, st.color, st.icon
             FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id
             WHERE s.job_id IN (:ids) ORDER BY s.position, s.id',
            ['ids' => Uuid::fromHexToBytesList($jobIds)],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    /**
     * Stand eines Jobs aus seinen Schritten (nach Position).
     *
     * @param list<array<string, mixed>> $steps
     *
     * @return array{stepId: ?string, stepStatus: ?string, stepStatusKey: ?string, arrived: bool, currentStation: ?array<string, mixed>, blocked: ?array{reasonCode: string, reason: string}}
     */
    public static function state(array $steps, bool $german = true): array
    {
        $shipping = null;
        foreach ($steps as $i => $s) {
            if ($s['code'] === StationCode::SHIPPING && $s['status'] !== StepStatus::SKIPPED) {
                $shipping = $i;
            }
        }
        $arrived = false;
        if ($shipping !== null) {
            $arrived = true;
            for ($i = 0; $i < $shipping; ++$i) {
                if (!\in_array($steps[$i]['status'], StepStatus::COMPLETED, true)) {
                    $arrived = false;
                    break;
                }
            }
        }
        // aktuelle Stelle: in Arbeit, sonst angehalten, sonst erster wartender, der dran ist
        $current = null;
        foreach ([StepStatus::IN_PROGRESS, StepStatus::BLOCKED] as $status) {
            foreach ($steps as $s) {
                if ($s['status'] === $status) {
                    $current ??= $s;
                }
            }
        }
        if ($current === null) {
            foreach ($steps as $s) {
                if (!\in_array($s['status'], StepStatus::COMPLETED, true)) {
                    $current = $s['status'] === StepStatus::WAITING ? $s : null;
                    break;
                }
            }
        }
        $blocked = null;
        if ($current !== null && $current['status'] === StepStatus::BLOCKED) {
            $code = \is_string($current['block_reason_code']) && $current['block_reason_code'] !== '' ? $current['block_reason_code'] : BlockReason::OTHER;
            $blocked = ['reasonCode' => $code, 'reason' => \is_string($current['block_reason']) && $current['block_reason'] !== '' ? $current['block_reason'] : BlockReason::label($code, $german)];
        }

        return [
            'stepId' => $shipping !== null ? $steps[$shipping]['id'] : null,
            'stepStatus' => $shipping !== null ? $steps[$shipping]['status'] : null,
            'stepStatusKey' => $shipping !== null ? $steps[$shipping]['status_key'] : null,
            'arrived' => $arrived,
            'currentStation' => $current !== null && $current['station_id'] ? [
                'id' => $current['station_id'],
                'name' => (string) $current['name'],
                'shortName' => (string) $current['short_name'],
                'color' => StationReader::color($current['color']),
                'icon' => StationReader::icon($current['icon']),
            ] : null,
            'blocked' => $blocked,
        ];
    }

    /**
     * 0.17: gespeicherte offene Druckpositionen (pendingPosition), unbrauchbare Einträge fallen weg.
     *
     * @return list<array{lineItemId: string, positionNumber: string, lineItemLabel: string, quantity: int}>
     */
    private static function pendingList(mixed $value): array
    {
        $list = \is_string($value) ? json_decode($value, true) : null;
        $result = [];
        foreach (\is_array($list) ? $list : [] as $p) {
            if (\is_array($p) && \is_string($p['lineItemId'] ?? null) && Uuid::isValid($p['lineItemId'])) {
                $result[] = [
                    'lineItemId' => $p['lineItemId'],
                    'positionNumber' => (string) ($p['positionNumber'] ?? ''),
                    'lineItemLabel' => (string) ($p['lineItemLabel'] ?? ''),
                    'quantity' => max(1, (int) ($p['quantity'] ?? 1)),
                ];
            }
        }

        return $result;
    }

    private static function keyNumber(string $key): int
    {
        return preg_match('/(\d+)$/', $key, $m) === 1 ? (int) $m[1] : 0;
    }

    /**
     * @return list<string>
     */
    private static function jsonList(mixed $value): array
    {
        $data = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($data) ? array_values(array_filter($data, 'is_string')) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function jsonMap(mixed $value): ?array
    {
        $data = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($data) && $data !== [] ? $data : null;
    }

    private static function time(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }

        return OpusTime::dateTime(new \DateTimeImmutable($value, new \DateTimeZone('UTC')));
    }
}
