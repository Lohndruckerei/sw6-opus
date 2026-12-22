<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.12 (README „Sammelversand“): hält die Sendungsgruppen nach jeder Änderung an einem Job aktuell.
 *
 * - Zuordnung: Job mit offenem Versand-Schritt kommt in die offene Gruppe seiner Bestellung mit gleichem Termin und
 *   gleicher Lieferadresse (sonst neue Gruppe „Sendung n“); ohne Versand-Schritt (übersprungen) verlässt er die Gruppe.
 * - Bewertung: alle (nicht abgebrochenen) Jobs angekommen → ready, sonst collecting. Wird die Gruppe ready, sind alle
 *   wartenden Versand-Schritte zugleich dran (opus.step.ready); wird sie wieder collecting, warten sie wieder.
 * - Kommt ein Job an und die Gruppe ist unvollständig: opus.step.collect_waiting, Stand collect_waiting am Schritt.
 *
 * Läuft immer in der Transaktion des Aufrufers (Sperre auf den Job); Ereignisse gibt es zurück, versendet nichts.
 *
 * 0.13.1 (R21-2): refreshOrder() passt offene Sendungen an, wenn Abholung, Versandart oder Lieferadresse wechseln
 * (eigene Transaktion, Protokoll shipment.regrouped, keine Ereignisse).
 *
 * 0.17 (R-OD-1 a): Die Gruppe wartet auch auf offene Druckpositionen ohne Job (PendingPositions) – sie gehören zu der
 * Gruppe, in die ihr Job käme (target()). Die Liste steht in pending_line_items; ändert sie sich, Protokoll
 * shipment.pending_changed an allen aktiven Jobs (nicht, wenn eine Position nur ihren Job bekommen hat).
 * In Gruppen mit origin release kommen keine Jobs mehr automatisch. reviewOrder() bewertet die offenen Gruppen einer
 * Bestellung neu (Ordo: Storno, Versand, Ziel geändert).
 *
 * 0.19 (Ausgangskorb): Sammelt Vecturas Ausgangskorb (OutboxProbe), bekommt ein Job ohne Gruppe keine: Sein
 * Verpackungs-Schritt ist ein gewöhnlicher Schritt (kein collect, kein collect_waiting, kein pickup_ready, kein Warten
 * auf Druckpositionen). Entschieden wird bei jeder Bewertung eines Jobs ohne Gruppe neu (an → aus: ein noch offener
 * Verpackungs-Schritt kommt dann in eine Gruppe); Jobs in einer offenen Gruppe laufen nach altem Weg zu Ende.
 */
class ShipmentGroupKeeper
{
    public const COLLECT_WAITING = ['key' => 'collect_waiting', 'label' => 'Wartet auf andere Positionen'];
    public const PICKUP_READY = ['key' => 'pickup_ready', 'label' => 'Abholbereit'];

    /** 0.14: eigene Gruppe für den Ersatz aus einer Reklamation */
    public const ORIGIN_COMPLAINT = 'complaint';
    public const ORIGIN_RELEASE = 'release';
    /** 0.17: in diese Gruppen kommt nichts automatisch (Jobs und offene Druckpositionen) */
    public const ORIGINS_CLOSED = [self::ORIGIN_RELEASE, self::ORIGIN_COMPLAINT];

    public function __construct(
        private readonly Connection $connection,
        private readonly ShipmentGroupReader $reader,
        private readonly JobReader $jobReader,
        private readonly StepEventBuilder $events,
        private readonly ?PendingPositions $pending = null,
        private readonly ?OutboxProbe $outbox = null,
    ) {
    }

    /**
     * Nach einer Änderung am Job (in dessen Transaktion): Gruppe pflegen und Ereignisse anpassen.
     * opus.step.ready für den Versand-Schritt eines Jobs in einer offenen Gruppe vergibt nur der Sammelversand.
     *
     * @param list<OpusStepEvent> $events Ereignisse der Aktion
     *
     * @return list<OpusStepEvent>
     */
    public function afterChange(string $jobId, array $events, Actor $actor, Context $context): array
    {
        if ($this->reader->shippingStationId() === null) {
            return $events;
        }
        $added = $this->sync($jobId, $actor, $context);
        $info = $this->reader->forJobs([$jobId])[$jobId] ?? null;
        if ($info !== null && $info['open'] && $info['stepId'] !== null) {
            $stepId = $info['stepId'];
            $events = array_values(array_filter($events, static fn (OpusStepEvent $e) => !($e->getName() === OpusStepEvent::STEP_READY && $e->getStepId() === $stepId)));
        }

        return [...$events, ...$added];
    }

    /**
     * Gruppe des Jobs prüfen (Zuordnung, Bewertung).
     *
     * @return list<OpusStepEvent>
     */
    public function sync(string $jobId, Actor $actor, Context $context): array
    {
        $job = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, status, LOWER(HEX(order_id)) AS order_id, LOWER(HEX(order_version_id)) AS order_version_id, due_at,
                    LOWER(HEX(shipment_group_id)) AS group_id, kind, job_number FROM ld_opus_job WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($jobId)],
        );
        if ($job === false) {
            return [];
        }
        $state = ShipmentGroupReader::state($this->reader->stepRows([$jobId]), $actor->german);
        $groupId = $job['group_id'] ?: null;
        $group = $groupId !== null ? $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, status, group_key FROM ld_opus_shipment_group WHERE id = :id FOR UPDATE',
            ['id' => Uuid::fromHexToBytes($groupId)],
        ) : false;
        $open = $group !== false && $group['status'] !== ShipmentGroupReader::DONE;
        $now = OpusTime::now();

        if ($job['status'] === JobStatus::CANCELLED) {
            return $open ? $this->evaluate($groupId, $actor, $context, $jobId) : [];
        }
        if ($state['stepId'] === null) {
            // kein Versand-Schritt (mehr), z. B. übersprungen: raus aus der offenen Gruppe
            if ($open) {
                $this->connection->executeStatement('UPDATE ld_opus_job SET shipment_group_id = NULL WHERE id = :id', ['id' => Uuid::fromHexToBytes($jobId)]);
                $this->log($jobId, $state, 'shipment.removed', ['groupKey' => $group['group_key']], null, null, $actor, $now);
                $this->bumpGroup($groupId);

                return $this->evaluate($groupId, $actor, $context);
            }

            return [];
        }
        if ($state['stepStatus'] === StepStatus::DONE) {
            return [];
        }
        if ($open) {
            return $this->evaluate($groupId, $actor, $context, $jobId);
        }
        // 0.19: Ausgangskorb aktiv → keine Sendungsgruppe, Versand und Sammeln macht Vectura
        if ($this->outbox !== null && $this->outbox->activeForOrder($job['order_id'])) {
            return [];
        }

        // in eine offene Gruppe (gleicher Termin, gleiche Adresse) oder in eine neue
        $order = $this->orderData($job['order_id']);
        $dueDate = $job['due_at'] !== null ? OpusTime::date(new \DateTimeImmutable((string) $job['due_at'], new \DateTimeZone('UTC'))) : null;
        // 0.14: ein REKLA-Job bekommt immer eine eigene neue Gruppe (origin complaint); in Reklamationsgruppen kommt nichts automatisch
        // 0.17: auch nicht in eine freigegebene Gruppe (origin release)
        $target = $job['kind'] === JobNumber::REKLA ? null : $this->target($job['order_id'], $dueDate, $order['addressKey'], true);
        if ($target === null) {
            $target = $this->create($job['order_id'], $job['order_version_id'], $dueDate, $order['addressKey'], $order['pickup'], $job['kind'] === JobNumber::REKLA ? self::ORIGIN_COMPLAINT : 'rule', null, $job['job_number']);
        }
        $this->connection->executeStatement(
            'UPDATE ld_opus_job SET shipment_group_id = :g WHERE id = :id',
            ['g' => Uuid::fromHexToBytes($target), 'id' => Uuid::fromHexToBytes($jobId)],
        );
        $key = (string) $this->connection->fetchOne('SELECT group_key FROM ld_opus_shipment_group WHERE id = :id', ['id' => Uuid::fromHexToBytes($target)]);
        $this->log($jobId, $state, 'shipment.grouped', $group !== false ? ['groupKey' => $group['group_key']] : null, ['groupKey' => $key], null, $actor, $now);
        $this->bumpGroup($target);

        return $this->evaluate($target, $actor, $context, $jobId);
    }

    /**
     * Gruppe neu bewerten: Status, „dran“ der Versand-Schritte, Ereignisse. Leere Gruppen entfallen.
     *
     * @param string|null $arrivingJobId Job, dessen Änderung die Bewertung auslöst (collect_waiting bei Ankunft)
     *
     * @return list<OpusStepEvent>
     */
    public function evaluate(string $groupId, Actor $actor, Context $context, ?string $arrivingJobId = null): array
    {
        $row = $this->connection->fetchAssociative('SELECT status FROM ld_opus_shipment_group WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($groupId)]);
        if ($row === false || $row['status'] === ShipmentGroupReader::DONE) {
            return [];
        }
        $this->updatePending($groupId, $actor, $context);
        $group = $this->reader->group($groupId, $actor->german);
        if ($group === null) {
            return [];
        }
        $active = array_values(array_filter($group['members'], static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED));
        if ($active === []) {
            $this->connection->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = :id', ['id' => Uuid::fromHexToBytes($groupId)]);

            return [];
        }
        // 0.17: und keine offene Druckposition ohne Job
        $ready = \count(array_filter($active, static fn (array $m) => $m['arrived'])) === \count($active) && $group['pending'] === [];
        $status = $ready ? ShipmentGroupReader::READY : ShipmentGroupReader::COLLECTING;
        $old = $row['status'];
        $now = OpusTime::now();
        $events = [];
        if ($status !== $old) {
            $this->connection->executeStatement(
                'UPDATE ld_opus_shipment_group SET status = :s, revision = revision + 1, updated_at = :now WHERE id = :id',
                ['s' => $status, 'now' => self::storage($now), 'id' => Uuid::fromHexToBytes($groupId)],
            );
            $group = $this->reader->group($groupId, $actor->german) ?? $group;
        }
        $waiting = array_values(array_filter($active, static fn (array $m) => $m['stepId'] !== null && $m['stepStatus'] === StepStatus::WAITING && $m['arrived']));
        if ($status === ShipmentGroupReader::READY && $old !== ShipmentGroupReader::READY) {
            // alle zugleich dran
            foreach ($waiting as $m) {
                $this->connection->executeStatement('UPDATE ld_opus_job_step SET ready_at = :at WHERE id = :id', ['at' => self::storage($now), 'id' => Uuid::fromHexToBytes($m['stepId'])]);
                $event = $this->stepEvent(OpusStepEvent::STEP_READY, $m['jobId'], $m['stepId'], $actor, $now, $context, ['shipmentGroup' => ShipmentGroupReader::eventGroup($group)]);
                if ($event !== null) {
                    $events[] = $event;
                }
            }

            return $events;
        }
        if ($status === ShipmentGroupReader::COLLECTING) {
            foreach ($waiting as $m) {
                $this->connection->executeStatement('UPDATE ld_opus_job_step SET ready_at = NULL WHERE id = :id', ['id' => Uuid::fromHexToBytes($m['stepId'])]);
                if ($old === ShipmentGroupReader::READY && $m['jobId'] !== $arrivingJobId) {
                    $this->log($m['jobId'], $m, 'shipment.waiting', ['status' => ShipmentGroupReader::READY], ['status' => ShipmentGroupReader::COLLECTING, 'groupKey' => $group['groupKey'], 'pending' => array_column($group['pending'], 'positionNumber')], null, $actor, $now);
                }
            }
            if ($arrivingJobId !== null) {
                foreach ($waiting as $m) {
                    if ($m['jobId'] === $arrivingJobId && $m['stepStatusKey'] !== self::COLLECT_WAITING['key']) {
                        $this->connection->executeStatement(
                            'UPDATE ld_opus_job_step SET status_key = :k, status_label = :l, status_at = :at WHERE id = :id',
                            ['k' => self::COLLECT_WAITING['key'], 'l' => self::COLLECT_WAITING['label'], 'at' => self::storage($now), 'id' => Uuid::fromHexToBytes($m['stepId'])],
                        );
                        $this->log($m['jobId'], $m, 'shipment.collect_waiting', null, ['groupKey' => $group['groupKey'], 'arrived' => $group['arrived'], 'total' => $group['total']], null, $actor, $now);
                        $event = $this->stepEvent(OpusStepEvent::STEP_COLLECT_WAITING, $m['jobId'], $m['stepId'], $actor, $now, $context, [
                            'statusKey' => self::COLLECT_WAITING['key'], 'statusLabel' => self::COLLECT_WAITING['label'], 'shipmentGroup' => ShipmentGroupReader::eventGroup($group),
                        ]);
                        if ($event !== null) {
                            $events[] = $event;
                        }
                    }
                }
            }
        }

        return $events;
    }

    /**
     * 0.17: Gruppe, in die ein Job bzw. eine offene Druckposition der Bestellung mit diesem Termin und dieser Adresse
     * käme: die älteste offene, nicht release und nicht complaint.
     */
    public function target(string $orderId, ?string $dueDate, ?string $addressKey, bool $lock = false): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group
             WHERE order_id = :order AND status <> :done AND due_date <=> :due AND address_key <=> :address AND origin NOT IN (:closed)
             ORDER BY created_at, id LIMIT 1' . ($lock ? ' FOR UPDATE' : ''),
            ['order' => Uuid::fromHexToBytes($orderId), 'done' => ShipmentGroupReader::DONE, 'due' => $dueDate, 'address' => $addressKey, 'closed' => self::ORIGINS_CLOSED],
            ['closed' => ArrayParameterType::STRING],
        );

        return \is_string($id) ? $id : null;
    }

    /**
     * 0.17: offene Druckpositionen der Gruppe neu ermitteln und speichern (in der Transaktion des Aufrufers, Gruppe
     * gesperrt). Ändert sich die Liste, Protokoll shipment.pending_changed an allen aktiven Jobs – außer die Änderung
     * besteht nur darin, dass Positionen ihren Job bekommen haben (dafür shipment.grouped am neuen Job).
     */
    private function updatePending(string $groupId, Actor $actor, Context $context): void
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(order_id)) AS order_id, due_date, address_key, origin, group_key, status, pending_line_items FROM ld_opus_shipment_group WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($groupId)],
        );
        if ($row === false) {
            return;
        }
        $old = \is_string($row['pending_line_items']) ? (json_decode($row['pending_line_items'], true) ?: []) : [];
        $old = \is_array($old) ? array_values(array_filter($old, static fn ($p) => \is_array($p) && \is_string($p['lineItemId'] ?? null))) : [];
        $new = [];
        if ($this->pending !== null && !\in_array($row['origin'], self::ORIGINS_CLOSED, true)) {
            $due = $row['due_date'] !== null ? substr((string) $row['due_date'], 0, 10) : null;
            if ($this->target($row['order_id'], $due, $row['address_key']) === $groupId) {
                $address = $this->orderData($row['order_id'])['addressKey'];
                foreach ($this->pending->forOrder($row['order_id'], $context) as $p) {
                    if ($p['dueDate'] === $due && $address === $row['address_key']) {
                        unset($p['dueDate']);
                        $new[] = $p;
                    }
                }
            }
        }
        $oldIds = array_column($old, 'lineItemId');
        $newIds = array_column($new, 'lineItemId');
        if ($oldIds === $newIds && $old === $new) {
            return;
        }
        $this->connection->executeStatement(
            'UPDATE ld_opus_shipment_group SET pending_line_items = :p WHERE id = :id',
            ['p' => $new !== [] ? json_encode($new, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) : null, 'id' => Uuid::fromHexToBytes($groupId)],
        );
        $added = array_values(array_filter($new, static fn (array $p) => !\in_array($p['lineItemId'], $oldIds, true)));
        $removed = array_values(array_filter($old, static fn (array $p) => !\in_array($p['lineItemId'], $newIds, true)));
        $withJob = $removed !== [] && $this->pending !== null ? $this->pending->withJob(array_column($removed, 'lineItemId')) : [];
        $removed = array_values(array_filter($removed, static fn (array $p) => !\in_array($p['lineItemId'], $withJob, true)));
        if ($added === [] && $removed === []) {
            return; // nur Jobs angelegt bzw. Texte nachgeführt: kein Eintrag
        }
        $closed = $removed !== [] && $this->pending !== null ? $this->pending->closedReasons(array_column($removed, 'lineItemId')) : [];
        $de = $actor->german;
        $reasons = [];
        if ($added !== []) {
            $reasons[] = ($de ? 'Wartet auf Druckposition ohne Arbeitsauftrag: ' : 'Waiting for print item without work order: ') . implode(', ', array_column($added, 'positionNumber'));
        }
        foreach ($removed as $p) {
            $reasons[] = $p['positionNumber'] . ' ' . match ($closed[$p['lineItemId']] ?? null) {
                PendingPositions::CLOSED_CANCELLED => $de ? 'storniert' : 'cancelled',
                PendingPositions::CLOSED_SHIPPED => $de ? 'außerhalb von Opus versendet' : 'shipped outside Opus',
                default => $de ? 'nicht mehr intern (Ziel in Ordo geändert)' : 'no longer internal (target changed in Ordo)',
            };
        }
        $this->bumpGroup($groupId);
        $group = $this->reader->group($groupId, $actor->german);
        if ($group === null) {
            return;
        }
        // Status, wie er nach der Bewertung sein wird (evaluate setzt ihn gleich danach)
        $active = array_values(array_filter($group['members'], static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED));
        $status = $new === [] && \count(array_filter($active, static fn (array $m) => $m['arrived'])) === \count($active) ? ShipmentGroupReader::READY : ShipmentGroupReader::COLLECTING;
        $now = OpusTime::now();
        foreach ($active as $m) {
            $this->log($m['jobId'], $m, 'shipment.pending_changed',
                ['pending' => array_column($old, 'positionNumber')],
                ['pending' => array_column($new, 'positionNumber'), 'groupKey' => $group['groupKey'], 'status' => $status],
                implode('; ', $reasons), $actor, $now);
        }
    }

    /**
     * 0.17: offene Gruppen einer Bestellung neu bewerten (Ordo meldet Storno, Versand oder neues Ziel einer Position),
     * eigene Transaktion. Sperren wie refreshOrder: zuerst die Jobs (nach ID), dann die Gruppen.
     *
     * @return list<OpusStepEvent>
     */
    public function reviewOrder(string $orderId, Actor $actor, Context $context): array
    {
        $orderId = strtolower($orderId);
        if (!Uuid::isValid($orderId) || $this->reader->shippingStationId() === null) {
            return [];
        }

        return $this->connection->transactional(function () use ($orderId, $actor, $context): array {
            $groupIds = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = :id AND status <> :done ORDER BY id',
                ['id' => Uuid::fromHexToBytes($orderId), 'done' => ShipmentGroupReader::DONE],
            );
            if ($groupIds === []) {
                return [];
            }
            $jobIds = $this->connection->fetchFirstColumn(
                'SELECT id FROM ld_opus_job WHERE shipment_group_id IN (:ids) ORDER BY id',
                ['ids' => Uuid::fromHexToBytesList($groupIds)],
                ['ids' => ArrayParameterType::BINARY],
            );
            if ($jobIds !== []) {
                $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id IN (:ids) ORDER BY id FOR UPDATE', ['ids' => $jobIds], ['ids' => ArrayParameterType::BINARY]);
            }
            $events = [];
            foreach ($groupIds as $groupId) {
                $events = [...$events, ...$this->evaluate($groupId, $actor, $context)];
            }

            return $events;
        });
    }

    /**
     * Neue Gruppe „Sendung n“ (n = nächste freie Nummer der Bestellung).
     */
    public function create(string $orderId, string $orderVersionId, ?string $dueDate, ?string $addressKey, bool $pickup, string $origin, ?array $release, ?string $complaintJobNumber = null): string
    {
        $keys = $this->connection->fetchFirstColumn('SELECT group_key FROM ld_opus_shipment_group WHERE order_id = :id', ['id' => Uuid::fromHexToBytes($orderId)]);
        $complaint = $origin === self::ORIGIN_COMPLAINT;
        $max = 0;
        foreach ($keys as $key) {
            if (preg_match($complaint ? '/^opus-rekla-(\d+)$/' : '/^opus-(\d+)$/', (string) $key, $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }
        $id = Uuid::randomHex();
        $this->connection->insert('ld_opus_shipment_group', [
            'id' => Uuid::fromHexToBytes($id),
            'order_id' => Uuid::fromHexToBytes($orderId),
            'order_version_id' => Uuid::fromHexToBytes($orderVersionId),
            // 0.14: Reklamation „opus-rekla-n“, „Ersatz <Jobnummer>“
            'group_key' => ($complaint ? 'opus-rekla-' : 'opus-') . ($max + 1),
            'label' => $complaint ? mb_substr('Ersatz ' . ($complaintJobNumber ?? ''), 0, 255) : 'Sendung ' . ($max + 1),
            'origin' => $origin,
            'status' => ShipmentGroupReader::COLLECTING,
            'due_date' => $dueDate,
            'address_key' => $addressKey,
            'pickup' => $pickup ? 1 : 0,
            'release_info' => $release !== null ? json_encode($release, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) : null,
            // 0.13.1: Versandart beim Anlegen, um einen späteren Wechsel zu erkennen
            'shipping_method_id' => ($method = $this->reader->delivery($orderId)['shippingMethod']['id'] ?? null) !== null ? Uuid::fromHexToBytes($method) : null,
            'revision' => 1,
            'created_at' => self::storage(OpusTime::now()),
        ]);

        return $id;
    }

    /**
     * Alle offenen Jobs mit Versand-Schritt einordnen (z. B. nachdem eine Station „Versand“ geworden ist).
     *
     * @return list<OpusStepEvent>
     */
    public function groupAll(Actor $actor, Context $context): array
    {
        $station = $this->reader->shippingStationId();
        if ($station === null) {
            return [];
        }
        $jobIds = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(j.id)) FROM ld_opus_job j JOIN ld_opus_job_step s ON s.job_id = j.id
             WHERE j.status IN (:open) AND j.shipment_group_id IS NULL AND s.station_id = :station AND s.status IN (:stepOpen)
             ORDER BY j.job_number',
            ['open' => [JobStatus::WAITING, JobStatus::IN_PROGRESS, JobStatus::BLOCKED], 'station' => Uuid::fromHexToBytes($station), 'stepOpen' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED]],
            ['open' => ArrayParameterType::STRING, 'stepOpen' => ArrayParameterType::STRING],
        );
        $events = [];
        foreach ($jobIds as $jobId) {
            $events = [...$events, ...$this->connection->transactional(function () use ($jobId, $actor, $context): array {
                $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);

                return $this->sync($jobId, $actor, $context);
            })];
        }

        return $events;
    }

    public function bumpGroup(string $groupId): void
    {
        $this->connection->executeStatement(
            'UPDATE ld_opus_shipment_group SET revision = revision + 1, updated_at = :now WHERE id = :id',
            ['now' => self::storage(OpusTime::now()), 'id' => Uuid::fromHexToBytes($groupId)],
        );
    }

    /**
     * Protokolleintrag am Job (ld_opus_log), Schritt = Versand-Schritt.
     *
     * @param array<string, mixed>      $state stepId des Versand-Schritts
     * @param array<string, mixed>|null $oldValue
     * @param array<string, mixed>|null $newValue
     */
    public function log(string $jobId, array $state, string $action, ?array $oldValue, ?array $newValue, ?string $reason, Actor $actor, \DateTimeImmutable $at): void
    {
        $last = $this->connection->fetchOne('SELECT MAX(created_at) FROM ld_opus_log WHERE job_id = :id', ['id' => Uuid::fromHexToBytes($jobId)]);
        $at = max($at, OpusTime::after(\is_string($last) ? $last : null));
        $station = null;
        if (($state['stepId'] ?? null) !== null) {
            $station = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(st.id)) AS id, st.name FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id WHERE s.id = :id',
                ['id' => Uuid::fromHexToBytes($state['stepId'])],
            );
        }
        $this->connection->insert('ld_opus_log', [
            'id' => Uuid::randomBytes(),
            'job_id' => Uuid::fromHexToBytes($jobId),
            'job_step_id' => ($state['stepId'] ?? null) !== null ? Uuid::fromHexToBytes($state['stepId']) : null,
            'station_id' => \is_array($station) && $station['id'] ? Uuid::fromHexToBytes($station['id']) : null,
            'station_name' => \is_array($station) ? $station['name'] : null,
            'action' => $action,
            'old_value' => $oldValue !== null ? json_encode($oldValue, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) : null,
            'new_value' => $newValue !== null ? json_encode($newValue, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) : null,
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actor_type' => $actor->type,
            'user_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
            'actor_name' => $actor->name,
            'created_at' => self::storage($at),
        ]);
    }

    /**
     * Ereignis zu einem Schritt eines (anderen) Jobs.
     *
     * @param array<string, mixed> $extra
     */
    public function stepEvent(string $name, string $jobId, string $stepId, Actor $actor, \DateTimeImmutable $at, Context $context, array $extra = []): ?OpusStepEvent
    {
        $job = $this->jobReader->load($jobId, $context);
        $step = $job?->getSteps()?->get($stepId);
        if ($job === null || $step === null || \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true) && $name === OpusStepEvent::STEP_READY) {
            return null;
        }

        return $this->events->build($name, $job, $step, $context, $actor, $at, $extra);
    }

    /**
     * 0.13.1 (R21-2): offene Sendungen einer Bestellung an Abholung, Versandart und Lieferadresse anpassen. Sendungen
     * bleiben (Jobs, Schlüssel, Teilmengen); geändert werden pickup, address_key und shipping_method_id, revision + 1,
     * Protokoll shipment.regrouped je Job. Fertige Sendungen bleiben unberührt. Nichts geändert → kein Eintrag.
     *
     * @return int Zahl der angepassten Sendungen
     */
    public function refreshOrder(string $orderId, Actor $actor, Context $context): int
    {
        $orderId = strtolower($orderId);
        if (!Uuid::isValid($orderId)) {
            return 0;
        }

        return $this->connection->transactional(function () use ($orderId, $actor, $context): int {
            $groupIds = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = :id AND status <> :done ORDER BY id',
                ['id' => Uuid::fromHexToBytes($orderId), 'done' => ShipmentGroupReader::DONE],
            );
            if ($groupIds === []) {
                return 0;
            }
            // Sperren wie im Sammelversand: zuerst die Jobs (nach ID), dann die Gruppen
            $jobIds = $this->connection->fetchFirstColumn(
                'SELECT id FROM ld_opus_job WHERE shipment_group_id IN (:ids) ORDER BY id',
                ['ids' => Uuid::fromHexToBytesList($groupIds)],
                ['ids' => ArrayParameterType::BINARY],
            );
            if ($jobIds !== []) {
                $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id IN (:ids) ORDER BY id FOR UPDATE', ['ids' => $jobIds], ['ids' => ArrayParameterType::BINARY]);
            }
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(id)) AS id, status, pickup, address_key, LOWER(HEX(shipping_method_id)) AS method_id FROM ld_opus_shipment_group
                 WHERE id IN (:ids) AND status <> :done ORDER BY id FOR UPDATE',
                ['ids' => Uuid::fromHexToBytesList($groupIds), 'done' => ShipmentGroupReader::DONE],
                ['ids' => ArrayParameterType::BINARY],
            );
            $delivery = $this->reader->delivery($orderId);
            $now = $this->orderData($orderId);
            $method = $delivery['shippingMethod']['id'] ?? null;
            $changed = 0;
            foreach ($rows as $row) {
                $oldPickup = (bool) $row['pickup'];
                $oldMethod = $row['method_id'] ?: null;
                $pickupChanged = $oldPickup !== $now['pickup'];
                $addressChanged = $row['address_key'] !== $now['addressKey'];
                $methodChanged = $oldMethod !== null && $oldMethod !== $method;
                $this->connection->executeStatement(
                    'UPDATE ld_opus_shipment_group SET pickup = :pickup, address_key = :address, shipping_method_id = :method WHERE id = :id',
                    ['pickup' => $now['pickup'] ? 1 : 0, 'address' => $now['addressKey'], 'method' => $method !== null ? Uuid::fromHexToBytes($method) : null, 'id' => Uuid::fromHexToBytes($row['id'])],
                );
                if (!$pickupChanged && !$addressChanged && !$methodChanged) {
                    continue; // nichts Sichtbares geändert (z. B. zweites Ereignis zum selben Wechsel, Versandart nur nachgetragen)
                }
                $this->bumpGroup($row['id']);
                $group = $this->reader->group($row['id'], $actor->german);
                if ($group === null) {
                    continue;
                }
                $oldName = $oldMethod !== null ? $this->methodName($oldMethod) : null;
                $newName = $delivery['shippingMethod']['name'] ?? null;
                $reasons = [];
                $de = $actor->german;
                if ($methodChanged) {
                    $reasons[] = \sprintf($de ? 'Versandart geändert: %s → %s' : 'Shipping method changed: %s → %s', $oldName ?? '–', $newName ?? '–');
                } elseif ($pickupChanged) {
                    $reasons[] = match (true) {
                        $now['pickup'] && $de => 'Abholung statt Versand',
                        $now['pickup'] => 'Pickup instead of shipping',
                        $de => 'Versand statt Abholung',
                        default => 'Shipping instead of pickup',
                    };
                }
                if ($addressChanged) {
                    $reasons[] = $de ? 'Lieferadresse geändert' : 'Delivery address changed';
                }
                $at = OpusTime::now();
                foreach ($group['members'] as $m) {
                    if ($m['jobStatus'] === JobStatus::CANCELLED) {
                        continue;
                    }
                    $this->log($m['jobId'], $m, 'shipment.regrouped',
                        ['pickup' => $oldPickup, 'shippingMethod' => $oldName, 'groupKey' => $group['groupKey']],
                        ['pickup' => $now['pickup'], 'shippingMethod' => $newName, 'groupKey' => $group['groupKey']],
                        implode('; ', $reasons), $actor, $at);
                }
                // neu bewerten (Status bleibt in der Regel; Ereignisse gibt es dabei keine neuen Ankünfte)
                $this->evaluate($row['id'], $actor, $context);
                ++$changed;
            }

            return $changed;
        });
    }

    private function methodName(string $methodId): ?string
    {
        $name = $this->connection->fetchOne(
            'SELECT COALESCE(
                (SELECT name FROM shipping_method_translation WHERE shipping_method_id = :id AND language_id = :lang),
                (SELECT name FROM shipping_method_translation WHERE shipping_method_id = :id LIMIT 1))',
            ['id' => Uuid::fromHexToBytes($methodId), 'lang' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );

        return \is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * @return array{addressKey: ?string, pickup: bool}
     */
    public function orderData(string $orderId): array
    {
        $fields = $this->connection->fetchOne(
            'SELECT custom_fields FROM `order` WHERE id = :id AND version_id = :version',
            ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return ['addressKey' => $this->reader->delivery($orderId)['addressKey'], 'pickup' => ShipmentGroupReader::pickup($fields)];
    }

    public static function storage(\DateTimeInterface $at): string
    {
        return \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }
}
