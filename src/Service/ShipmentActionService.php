<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Psr\Container\ContainerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * 0.12 (README „Sammelversand“): Aktionen an „Versand“ je Sendungsgruppe – Verschieben, Trotzdem freigeben,
 * Versand fertig (mit Meldung an Vectura) und Abholbereit. Jede Änderung erhöht revision; Ereignisse nach dem Commit.
 *
 * Sperren: zuerst alle Jobs der Gruppe(n) (nach ID), dann die Gruppe – wie StepService (Job) → Sammelversand (Gruppe).
 */
class ShipmentActionService
{
    /** Nur für Shop-Tests (per Closure umgestellt): false = wie ohne Vectura, keine Meldung, keine echte Sendung */
    private bool $reportToVectura = true;

    public const VECTURA_SERVICE = 'Lohndruckerei\\Vectura\\Service\\ShipmentService';
    private const NOTE_LENGTH = 1000;
    private const RELEASE_REASONS = ['partial_delivery' => ['Teillieferung', 'Partial delivery'], 'other' => ['Sonstiges', 'Other']];

    public function __construct(
        private readonly Connection $connection,
        private readonly ShipmentGroupReader $reader,
        private readonly ShipmentGroupKeeper $keeper,
        private readonly StepService $stepService,
        private readonly ActorResolver $actorResolver,
        private readonly StepEventBuilder $events,
        private readonly JobReader $jobReader,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ContainerInterface $container,
    ) {
    }

    /**
     * GET shipping/order/{orderId}.
     *
     * @return array<string, mixed> shippingView
     */
    public function view(string $orderId, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $view = $this->reader->view(strtolower($orderId), $context, $german, $this->vecturaAvailable());
        if ($view === null) {
            throw OpusException::jobNotFound($orderId, $german);
        }

        return $view;
    }

    /**
     * Ist Vectura da und kennt es interne Sendungen (contract/sendung-intern)? Sonst meldet Opus nichts (wie ohne Vectura).
     */
    public function vecturaAvailable(): bool
    {
        return $this->reportToVectura && $this->container->has(self::VECTURA_SERVICE) && \defined(self::VECTURA_SERVICE . '::SOURCE_INTERNAL');
    }

    /**
     * Jobs in eine andere offene Gruppe derselben Bestellung oder in eine neue verschieben (groupMove).
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> shippingView
     */
    public function move(string $groupId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $this->assertRight($context, false, $german);
        $jobIds = $body['jobIds'] ?? null;
        $errors = [];
        if (!\is_array($jobIds) || !array_is_list($jobIds) || $jobIds === [] || \count($jobIds) > 100 || \count(array_unique($jobIds)) !== \count($jobIds)
            || array_filter($jobIds, static fn ($id) => !\is_string($id) || !Uuid::isValid($id)) !== []) {
            $errors[] = ['path' => 'jobIds', 'message' => $german ? 'Mindestens einen Job der Sendung wählen.' : 'Choose at least one job of the shipment.'];
        }
        $to = $body['toGroupId'] ?? null;
        if ($to !== null && (!\is_string($to) || !Uuid::isValid($to))) {
            $errors[] = ['path' => 'toGroupId', 'message' => $german ? 'Zielsendung wählen oder leer für eine neue Sendung.' : 'Choose a target shipment or leave empty for a new one.'];
        }
        $note = $this->note($body, $errors, $german);
        $expected = $this->revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $jobIds = array_map('strtolower', $jobIds);
        $to = \is_string($to) ? strtolower($to) : null;

        [$orderId, $events] = $this->inGroup($groupId, $actor, $context, function (array $group) use ($jobIds, $to, $note, $expected, $actor, $context, $german): array {
            $this->assertOpen($group, $expected, $actor, $context);
            $members = array_column(array_filter($group['members'], static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED), null, 'jobId');
            $errors = [];
            foreach ($jobIds as $i => $jobId) {
                if (!isset($members[$jobId])) {
                    $errors[] = ['path' => 'jobIds/' . $i, 'message' => $german ? 'Dieser Job gehört nicht (mehr) zu dieser Sendung.' : 'This job does not belong to this shipment (any more).'];
                }
            }
            if ($to === $group['id']) {
                $errors[] = ['path' => 'toGroupId', 'message' => $german ? 'Die Jobs sind schon in dieser Sendung.' : 'The jobs are already in this shipment.'];
            }
            if ($errors !== []) {
                throw OpusException::validationFailed($errors, $german);
            }
            if ($to !== null) {
                $target = $this->connection->fetchAssociative(
                    'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(order_id)) AS order_id, status, revision, group_key FROM ld_opus_shipment_group WHERE id = :id FOR UPDATE',
                    ['id' => Uuid::fromHexToBytes($to)],
                );
                if ($target !== false && $target['order_id'] !== $group['orderId']) {
                    throw OpusException::validationFailed([['path' => 'toGroupId', 'message' => $german ? 'Die Zielsendung gehört zu einer anderen Bestellung.' : 'The target shipment belongs to another order.']], $german);
                }
                if ($target === false || $target['status'] === ShipmentGroupReader::DONE) {
                    // Ziel inzwischen versendet oder entfallen (README 0.12, Rückmeldung Arbeitsplatz)
                    throw OpusException::shipmentGroupChanged($group['id'], $group['label'], $expected, $group['revision'], $this->view($group['orderId'], $context), $german);
                }
                $targetKey = (string) $target['group_key'];
            } else {
                $to = $this->keeper->create($group['orderId'], $group['orderVersionId'], $group['dueDate'], $group['addressKey'], $group['pickup'], 'manual', null);
                $targetKey = (string) $this->connection->fetchOne('SELECT group_key FROM ld_opus_shipment_group WHERE id = :id', ['id' => Uuid::fromHexToBytes($to)]);
            }
            $now = OpusTime::now();
            foreach ($jobIds as $jobId) {
                $this->connection->executeStatement('UPDATE ld_opus_job SET shipment_group_id = :g WHERE id = :id', ['g' => Uuid::fromHexToBytes($to), 'id' => Uuid::fromHexToBytes($jobId)]);
                $this->keeper->log($jobId, $members[$jobId], 'shipment.moved', ['groupKey' => $group['groupKey']], ['groupKey' => $targetKey], $note, $actor, $now);
            }
            $this->keeper->bumpGroup($group['id']);
            $this->keeper->bumpGroup($to);

            return [
                ...$this->keeper->evaluate($to, $actor, $context),
                ...$this->keeper->evaluate($group['id'], $actor, $context),
            ];
        });
        $this->dispatch($events);

        return $this->view($orderId, $context);
    }

    /**
     * Unvollständige Gruppe trotzdem freigeben (groupRelease, nur Planer): Angekommene bilden eine neue Gruppe (ready).
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> shippingView
     */
    public function release(string $groupId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $this->assertRight($context, true, $german);
        $errors = [];
        $code = $body['reasonCode'] ?? null;
        if (!\is_string($code) || !isset(self::RELEASE_REASONS[$code])) {
            $errors[] = ['path' => 'reasonCode', 'message' => $german ? 'Grund wählen: Teillieferung oder Sonstiges.' : 'Choose a reason: partial delivery or other.'];
        }
        $note = $this->note($body, $errors, $german);
        if ($code === 'other' && $note === null) {
            $errors[] = ['path' => 'note', 'message' => $german ? 'Bei „Sonstiges“ bitte kurz begründen, warum trotzdem freigegeben wird.' : 'For “other”, please explain briefly why it is released anyway.'];
        }
        $expected = $this->revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        [$orderId, $events] = $this->inGroup($groupId, $actor, $context, function (array $group) use ($code, $note, $expected, $actor, $context, $german): array {
            $this->assertOpen($group, $expected, $actor, $context);
            if ($group['status'] !== ShipmentGroupReader::COLLECTING) {
                throw OpusException::shipmentGroupChanged($group['id'], $group['label'], $expected, $group['revision'], $this->view($group['orderId'], $context), $german);
            }
            $arrived = array_values(array_filter($group['members'], static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED && $m['arrived']));
            if ($arrived === []) {
                throw OpusException::shipmentGroupIncomplete($group['id'], $german
                    ? \sprintf('In %s ist noch kein Job an „Versand“ angekommen – es gibt nichts freizugeben.', $group['label'])
                    : \sprintf('No job of %s has arrived at shipping yet – there is nothing to release.', $group['label']), $this->view($group['orderId'], $context), $german);
            }
            $now = OpusTime::now();
            $reason = self::RELEASE_REASONS[$code][$german ? 0 : 1] . ($note !== null ? ': ' . $note : '');
            $new = $this->keeper->create($group['orderId'], $group['orderVersionId'], $group['dueDate'], $group['addressKey'], $group['pickup'], 'release', [
                'reasonCode' => $code, 'reason' => $reason, 'at' => OpusTime::dateTime($now), 'by' => $actor->toArray(), 'fromGroupId' => $group['id'],
            ]);
            $newKey = (string) $this->connection->fetchOne('SELECT group_key FROM ld_opus_shipment_group WHERE id = :id', ['id' => Uuid::fromHexToBytes($new)]);
            foreach ($arrived as $m) {
                $this->connection->executeStatement('UPDATE ld_opus_job SET shipment_group_id = :g WHERE id = :id', ['g' => Uuid::fromHexToBytes($new), 'id' => Uuid::fromHexToBytes($m['jobId'])]);
                $this->keeper->log($m['jobId'], $m, 'shipment.released', ['groupKey' => $group['groupKey']], ['groupKey' => $newKey, 'reasonCode' => $code], $reason, $actor, $now);
            }
            $this->keeper->bumpGroup($group['id']);

            return [
                ...$this->keeper->evaluate($new, $actor, $context),
                ...$this->keeper->evaluate($group['id'], $actor, $context),
            ];
        });
        $this->dispatch($events);

        return $this->view($orderId, $context);
    }

    /**
     * „Versand fertig“ (groupFinish): meldet die Sendung an Vectura (wenn da), dann alle Versand-Schritte erledigt.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> shippingView (bei Warnungen von Vectura mit warnings)
     */
    public function finish(string $groupId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $this->assertRight($context, false, $german, true);
        $errors = [];
        $codes = $body['trackingCodes'] ?? [];
        if (!\is_array($codes) || !array_is_list($codes) || \count($codes) > 20) {
            $errors[] = ['path' => 'trackingCodes', 'message' => $german ? 'Sendungsnummern: höchstens 20.' : 'Tracking numbers: at most 20.'];
            $codes = [];
        }
        $clean = [];
        foreach ($codes as $i => $code) {
            $code = \is_string($code) ? trim($code) : null;
            if ($code === null || $code === '' || mb_strlen($code) > 64 || preg_match('/\s/u', $code) === 1) {
                $errors[] = ['path' => 'trackingCodes/' . $i, 'message' => $german ? 'Sendungsnummer wie auf dem Paketschein, ohne Leerzeichen (bis 64 Zeichen).' : 'Tracking number as on the label, without spaces (up to 64 characters).'];
            } elseif (\in_array($code, $clean, true)) {
                $errors[] = ['path' => 'trackingCodes/' . $i, 'message' => $german ? 'Diese Sendungsnummer steht schon in der Liste.' : 'This tracking number is already in the list.'];
            } else {
                $clean[] = $code;
            }
        }
        $notify = $body['notifyCustomer'] ?? true;
        if (!\is_bool($notify)) {
            $errors[] = ['path' => 'notifyCustomer', 'message' => $german ? 'Ja oder nein.' : 'Yes or no.'];
        }
        $note = $this->note($body, $errors, $german);
        $expected = $this->revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        $warnings = [];
        [$orderId, $events] = $this->inGroup($groupId, $actor, $context, function (array $group) use ($clean, $notify, $note, $expected, $actor, $context, $german, &$warnings): array {
            $this->assertFinishable($group, $expected, false, $actor, $context);
            $now = OpusTime::now();
            $shipmentId = null;
            if ($this->vecturaAvailable()) {
                // zuerst Vectura; lehnt es ab, ändert Opus nichts (README 0.12 „Meldung an Vectura“)
                [$shipmentId, $warnings] = $this->report($group, $clean, (bool) $notify, $actor, $now, $context);
            }
            $this->connection->executeStatement(
                'UPDATE ld_opus_shipment_group SET status = :done, tracking_codes = :codes, notify_customer = :notify, vectura_shipment_id = :shipment,
                        finished_at = :at, finished_by_type = :type, finished_by_id = :uid, finished_by_name = :name, revision = revision + 1, updated_at = :at
                 WHERE id = :id',
                [
                    'done' => ShipmentGroupReader::DONE, 'codes' => json_encode($clean, \JSON_THROW_ON_ERROR), 'notify' => $notify ? 1 : 0,
                    'shipment' => $shipmentId !== null ? Uuid::fromHexToBytes($shipmentId) : null, 'at' => ShipmentGroupKeeper::storage($now),
                    'type' => $actor->type, 'uid' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null, 'name' => $actor->name,
                    'id' => Uuid::fromHexToBytes($group['id']),
                ],
            );

            return $this->finishSteps($group, $note, $actor, $context, 'shipment.finished', [
                'groupKey' => $group['groupKey'], 'trackingCodes' => $clean, 'notifyCustomer' => $notify, 'vecturaShipmentId' => $shipmentId,
            ]);
        });
        $this->dispatch($events);

        $view = $this->view($orderId, $context);
        if ($warnings !== []) {
            $view['warnings'] = $warnings;
        }

        return $view;
    }

    /**
     * „Abholbereit“ (groupPickupReady): wie „Versand fertig“, aber ohne Meldung an Vectura; opus.shipment.pickup_ready.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> shippingView
     */
    public function pickupReady(string $groupId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $this->assertRight($context, false, $german, true);
        $errors = [];
        $note = $this->note($body, $errors, $german);
        $expected = $this->revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        [$orderId, $events] = $this->inGroup($groupId, $actor, $context, function (array $group) use ($note, $expected, $actor, $context): array {
            $this->assertFinishable($group, $expected, true, $actor, $context);
            $now = OpusTime::now();
            $this->connection->executeStatement(
                'UPDATE ld_opus_shipment_group SET status = :done, finished_at = :at, finished_by_type = :type, finished_by_id = :uid, finished_by_name = :name,
                        revision = revision + 1, updated_at = :at WHERE id = :id',
                [
                    'done' => ShipmentGroupReader::DONE, 'at' => ShipmentGroupKeeper::storage($now), 'type' => $actor->type,
                    'uid' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null, 'name' => $actor->name, 'id' => Uuid::fromHexToBytes($group['id']),
                ],
            );
            $events = $this->finishSteps($group, $note, $actor, $context, 'shipment.pickup_ready', ['groupKey' => $group['groupKey']]);

            // Stand „Abholbereit“ an allen Versand-Schritten, ein Ereignis je Gruppe (erster Job)
            $done = $this->reader->group($group['id'], $actor->german) ?? $group;
            $at = OpusTime::now();
            $first = null;
            foreach ($done['members'] as $m) {
                if ($m['jobStatus'] === JobStatus::CANCELLED || $m['stepId'] === null) {
                    continue;
                }
                $this->connection->executeStatement(
                    'UPDATE ld_opus_job_step SET status_key = :k, status_label = :l, status_at = :at WHERE id = :id',
                    ['k' => ShipmentGroupKeeper::PICKUP_READY['key'], 'l' => ShipmentGroupKeeper::PICKUP_READY['label'], 'at' => ShipmentGroupKeeper::storage($at), 'id' => Uuid::fromHexToBytes($m['stepId'])],
                );
                $first ??= $m;
            }
            if ($first !== null) {
                $job = $this->jobReader->load($first['jobId'], $context);
                $step = $job?->getSteps()?->get($first['stepId']);
                if ($job !== null && $step !== null) {
                    $events[] = $this->events->build(OpusStepEvent::SHIPMENT_PICKUP_READY, $job, $step, $context, $actor, $at, [
                        'statusKey' => ShipmentGroupKeeper::PICKUP_READY['key'], 'statusLabel' => ShipmentGroupKeeper::PICKUP_READY['label'],
                        'shipmentGroup' => ShipmentGroupReader::eventGroup($done), 'note' => $note,
                    ]);
                }
            }

            return $events;
        });
        $this->dispatch($events);

        return $this->view($orderId, $context);
    }

    /**
     * Versand-Schritte aller (nicht abgebrochenen) Jobs der Gruppe erledigen, Protokoll je Job.
     *
     * @param array<string, mixed> $group
     * @param array<string, mixed> $logValue
     *
     * @return list<OpusStepEvent>
     */
    private function finishSteps(array $group, ?string $note, Actor $actor, Context $context, string $action, array $logValue): array
    {
        $events = [];
        foreach ($group['members'] as $m) {
            if ($m['jobStatus'] === JobStatus::CANCELLED || $m['stepId'] === null) {
                continue;
            }
            $this->keeper->log($m['jobId'], $m, $action, ['status' => $group['status']], ['status' => ShipmentGroupReader::DONE] + $logValue, $note, $actor, OpusTime::now());
            $events = [...$events, ...$this->stepService->finishForGroup($m['stepId'], $note, $actor, $context)];
        }

        return $events;
    }

    /**
     * Meldung an Vectura (registerExternal); Ablehnung → 422 OPUS__SHIPMENT_REPORT_FAILED (Transaktion wird zurückgerollt).
     *
     * @param array<string, mixed> $group
     * @param list<string>         $codes
     *
     * @return array{0: ?string, 1: list<array{code: string, detail: string}>}
     */
    private function report(array $group, array $codes, bool $notify, Actor $actor, \DateTimeImmutable $at, Context $context): array
    {
        $lineItems = [];
        foreach ($group['members'] as $m) {
            if ($m['jobStatus'] !== JobStatus::CANCELLED) {
                $lineItems[] = ['orderLineItemId' => $m['lineItemId'], 'quantity' => max(1, $m['quantity'])];
            }
        }
        $service = $this->container->get(self::VECTURA_SERVICE);
        try {
            /** @var array<string, mixed> $result */
            $result = $service->registerExternal([
                'source' => 'internal', // → origin internal bei Vectura (sendungen.md §6)
                'externalId' => 'opus:' . $group['id'],
                'groupKey' => $group['groupKey'],
                'orderId' => $group['orderId'],
                'lineItems' => $lineItems,
                'trackingCodes' => $codes,
                'notifyCustomer' => $notify,
                'actor' => ['type' => $actor->userId !== null ? 'user' : $actor->type, 'userId' => $actor->userId, 'name' => $actor->name],
                'occurredAt' => OpusTime::dateTime($at),
            ], $context);
        } catch (\RuntimeException $e) {
            $code = method_exists($e, 'getErrorCode') ? (string) $e->getErrorCode() : 'unknown';
            throw OpusException::shipmentReportFailed($group['id'], [['code' => $code !== '' ? $code : 'unknown', 'detail' => $e->getMessage()]], $actor->german);
        }
        $warnings = [];
        foreach (\is_array($result['warnings'] ?? null) ? $result['warnings'] : [] as $warning) {
            if (\is_array($warning)) {
                $warnings[] = ['code' => (string) ($warning['code'] ?? 'warning'), 'detail' => (string) ($warning['detail'] ?? $warning['message'] ?? '')];
            } elseif (\is_string($warning)) {
                $warnings[] = ['code' => 'warning', 'detail' => $warning];
            }
        }
        $shipmentId = \is_string($result['shipmentId'] ?? null) && Uuid::isValid($result['shipmentId']) ? strtolower($result['shipmentId']) : null;

        return [$shipmentId, $warnings];
    }

    /**
     * @param array<string, mixed> $group
     */
    private function assertOpen(array $group, int $expected, Actor $actor, Context $context): void
    {
        if ($group['status'] === ShipmentGroupReader::DONE || $group['revision'] !== $expected) {
            throw OpusException::shipmentGroupChanged($group['id'], $group['label'], $expected, $group['revision'], $this->view($group['orderId'], $context), $actor->german);
        }
    }

    /**
     * @param array<string, mixed> $group
     */
    private function assertFinishable(array $group, int $expected, bool $pickup, Actor $actor, Context $context): void
    {
        $german = $actor->german;
        $this->assertOpen($group, $expected, $actor, $context);
        if ($group['pickup'] !== $pickup) {
            throw OpusException::validationFailed([['path' => '', 'message' => $pickup
                ? ($german ? 'Die Bestellung wird nicht abgeholt – bitte „Versand fertig“ wählen.' : 'The order is not picked up – please choose “Shipped”.')
                : ($german ? 'Die Bestellung wird abgeholt – bitte „Abholbereit“ wählen.' : 'The order is picked up – please choose “Ready for pickup”.')]], $german);
        }
        if ($group['status'] !== ShipmentGroupReader::READY) {
            $missing = array_values(array_filter($group['members'], static fn (array $m) => $m['jobStatus'] !== JobStatus::CANCELLED && !$m['arrived']));
            $parts = array_map(static fn (array $m) => $m['jobNumber'] . ($m['currentStation'] !== null ? ($german ? ' (gerade an ' : ' (currently at ') . $m['currentStation']['name'] . ')' : ''), $missing);
            throw OpusException::shipmentGroupIncomplete($group['id'], $german
                ? \sprintf('Für %s fehlt noch %s. Bitte warten oder – als Planer – „Trotzdem freigeben“.', $group['label'], implode(', ', $parts))
                : \sprintf('%s is still missing %s. Please wait or – as planner – “Release anyway”.', $group['label'], implode(', ', $parts)), $this->view($group['orderId'], $context), $german);
        }
        if ($group['blocked'] !== []) {
            $parts = array_map(static fn (array $m) => $m['jobNumber'] . ' (' . ($m['blocked']['reason'] ?? '') . ')', $group['blocked']);
            throw OpusException::shipmentGroupIncomplete($group['id'], $german
                ? \sprintf('In %s ist an „Versand“ noch etwas angehalten: %s. Erst das Problem lösen.', $group['label'], implode(', ', $parts))
                : \sprintf('Something in %s is still blocked at shipping: %s. Solve the problem first.', $group['label'], implode(', ', $parts)), $this->view($group['orderId'], $context), $german);
        }
    }

    /**
     * Gruppe und ihre Jobs sperren und die Aktion in einer Transaktion ausführen.
     *
     * @param callable(array<string, mixed>): list<OpusStepEvent> $action
     *
     * @return array{0: string, 1: list<OpusStepEvent>} Bestellung, Ereignisse
     */
    private function inGroup(string $groupId, Actor $actor, Context $context, callable $action): array
    {
        $groupId = strtolower($groupId);
        $orderId = Uuid::isValid($groupId) ? $this->connection->fetchOne('SELECT LOWER(HEX(order_id)) FROM ld_opus_shipment_group WHERE id = :id', ['id' => Uuid::fromHexToBytes($groupId)]) : false;
        if (!\is_string($orderId)) {
            throw OpusException::shipmentGroupNotFound($groupId, $actor->german);
        }

        $events = $this->connection->transactional(function () use ($groupId, $actor, $context, $action): array {
            // zuerst die Jobs der Bestellung (feste Reihenfolge), dann die Gruppe – wie StepService
            $jobIds = $this->connection->fetchFirstColumn(
                'SELECT id FROM ld_opus_job WHERE shipment_group_id = :id ORDER BY id',
                ['id' => Uuid::fromHexToBytes($groupId)],
            );
            if ($jobIds !== []) {
                $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id IN (:ids) ORDER BY id FOR UPDATE', ['ids' => $jobIds], ['ids' => ArrayParameterType::BINARY]);
            }
            $row = $this->connection->fetchOne('SELECT 1 FROM ld_opus_shipment_group WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($groupId)]);
            $group = $row !== false ? $this->reader->group($groupId, $actor->german) : null;
            if ($group === null) {
                throw OpusException::shipmentGroupNotFound($groupId, $actor->german);
            }

            return $context->scope(Context::SYSTEM_SCOPE, fn () => $action($group));
        });

        return [$orderId, $events];
    }

    /**
     * Rechte: worker an „Versand“ (Zuordnung) oder Planer; $plannerOnly nur Planer; $workerOnly nur worker an „Versand“.
     */
    private function assertRight(Context $context, bool $plannerOnly, bool $german, bool $workerOnly = false): void
    {
        $rights = $this->reader->rights($context);
        $ok = match (true) {
            $plannerOnly => $rights['planner'],
            $workerOnly => $rights['worker'],
            default => $rights['worker'] || $rights['planner'],
        };
        if ($ok) {
            return;
        }
        $station = $this->reader->shippingStationId();
        if (!$plannerOnly && $station !== null) {
            $name = (string) $this->connection->fetchOne('SELECT name FROM ld_opus_station WHERE id = :id', ['id' => Uuid::fromHexToBytes($station)]);
            throw OpusException::stationNotAssigned($station, $name, $german);
        }
        throw OpusException::validationFailed([['path' => '', 'message' => $german ? 'Dafür fehlt das Recht (Planer).' : 'You lack the permission (planner).']], $german);
    }

    /**
     * @param array<string, mixed>                          $body
     * @param list<array{path: string, message: string}> $errors
     */
    private function note(array $body, array &$errors, bool $german): ?string
    {
        $note = $body['note'] ?? null;
        if ($note !== null && !\is_string($note)) {
            $errors[] = ['path' => 'note', 'message' => $german ? 'Hinweis als Text.' : 'Note as text.'];

            return null;
        }
        $note = $note !== null ? trim($note) : null;
        if ($note !== null && mb_strlen($note) > self::NOTE_LENGTH) {
            $errors[] = ['path' => 'note', 'message' => $german ? 'Hinweis: höchstens 1000 Zeichen.' : 'Note: at most 1000 characters.'];
        }

        return $note === '' ? null : $note;
    }

    /**
     * @param array<string, mixed>                          $body
     * @param list<array{path: string, message: string}> $errors
     */
    private function revision(array $body, array &$errors, bool $german): int
    {
        $value = $body['expectedRevision'] ?? null;
        if (!\is_int($value) || $value < 1) {
            $errors[] = ['path' => 'expectedRevision', 'message' => $german ? 'Stand der Sendung fehlt – bitte die Ansicht neu laden.' : 'Shipment revision missing – please reload the view.'];

            return 0;
        }

        return $value;
    }

    /**
     * @param list<OpusStepEvent> $events
     */
    private function dispatch(array $events): void
    {
        foreach ($events as $event) {
            $this->eventDispatcher->dispatch($event, $event->getName());
        }
    }
}
