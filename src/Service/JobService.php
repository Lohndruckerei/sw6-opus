<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Legt den Job einer Bestellposition an (KONZEPT 5, INTEGRATION „Proba → Opus“): Ordo beim Freigabe-Tor,
 * Proba bei proba.artwork.released mit Ziel opus.
 *
 * - Idempotent je Position: gibt es schon einen nicht abgebrochenen Job, kommt dessen ID zurück, nichts wird doppelt angelegt.
 * - Route aus RoutingEngine (0.7: Prozesse, Maschinenwahl, Einstellungen mit Herkunft; Schritt ohne Maschine möglich).
 * - Schnappschuss: Konfiguration aus dem Mensura-Payload in Vertragsform, dazu der Roh-Payload unter `mensura`
 *   (für die Regeln). Termin aus `ldDeliveryDate` bzw. dem Gesamttermin der Bestellung, Express aus der Lieferart.
 *   Spätere Änderungen an Regeln oder Position ändern den Job nicht.
 * - Ohne Mensura (anderes Produkt) entsteht der Job trotzdem, nur ohne Konfiguration.
 */
class JobService
{
    /** Lieferarten aus Mensura (technischer Name), die als Express gelten */
    public const EXPRESS_DELIVERY = ['express', 'overnight', 'sameday', 'same-day'];
    public const EXPRESS_PRIORITY = 10;

    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly RoutingEngine $routingEngine,
    ) {
    }

    /**
     * @param string|null $integrationName z. B. „Ordo“ oder „Proba“: dann steht der Aufrufer als Integration im Protokoll
     * @param string|null $reason          Grund fürs Protokoll, z. B. „Freigabe-Tor in Ordo: interne Produktion“
     *
     * @return string Job-ID (neu oder bestehend)
     */
    public function createForLineItem(string $orderLineItemId, Context $context, ?string $integrationName = null, ?string $reason = null): string
    {
        if (!Uuid::isValid($orderLineItemId)) {
            throw JobCreationException::lineItemNotFound($orderLineItemId);
        }
        $actor = $integrationName !== null
            ? new Actor(LogActor::INTEGRATION, $integrationName)
            : $this->actorResolver->resolve($context);

        $created = false;
        $createdAt = null;
        $jobId = $this->connection->transactional(function () use ($orderLineItemId, $actor, $reason, $context, &$created, &$createdAt): string {
            // Sperre auf die Position: zwei gleichzeitige Aufrufe (Ordo und Proba) legen nicht zwei Jobs an
            $item = $this->connection->fetchAssociative(
                'SELECT oli.id, oli.order_id, oli.label, oli.quantity, oli.position, oli.payload,
                        o.order_number, o.custom_fields AS order_custom_fields
                 FROM order_line_item oli
                 JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
                 WHERE oli.id = :id AND oli.version_id = :version
                 FOR UPDATE',
                ['id' => Uuid::fromHexToBytes($orderLineItemId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            if ($item === false) {
                throw JobCreationException::lineItemNotFound($orderLineItemId);
            }

            $existing = $this->connection->fetchOne(
                'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND order_line_item_version_id = :version AND status <> :cancelled ORDER BY created_at LIMIT 1',
                ['id' => $item['id'], 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => JobStatus::CANCELLED],
            );
            if (\is_string($existing)) {
                return $existing;
            }

            $payload = \is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
            $mensura = \is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : null;
            $configuration = $mensura !== null ? self::configuration($mensura) : null;
            $orderFields = \is_string($item['order_custom_fields']) ? (json_decode($item['order_custom_fields'], true) ?: []) : [];
            $express = self::isExpress($mensura);
            $quantity = max(1, (int) $item['quantity']);

            // Route aus Standard-Route und Routing-Regeln (Schnappschuss: spätere Regeländerungen ändern den Job nicht)
            $route = $this->routingEngine->route(RoutingInput::fromConfiguration($configuration, $quantity, $express));
            if ($route['steps'] === []) {
                throw JobCreationException::noActiveStation();
            }
            $now = OpusTime::now();
            $jobId = Uuid::randomHex();

            $steps = [];
            foreach ($route['steps'] as $index => $routeStep) {
                $steps[] = [
                    'id' => Uuid::randomHex(),
                    'stationId' => $routeStep['stationId'], // 0.7: null = Schritt ohne Maschine
                    'processId' => $routeStep['processId'],
                    'settings' => $routeStep['settings'],
                    'machine' => $routeStep['machine'],
                    'position' => $index + 1,
                    'status' => StepStatus::WAITING,
                    'originType' => $routeStep['origin']['type'],
                    'originRuleId' => $routeStep['origin']['ruleId'],
                    'originRuleName' => $routeStep['origin']['ruleName'] !== null ? mb_substr($routeStep['origin']['ruleName'], 0, 255) : null,
                    'note' => $routeStep['note'] !== null ? mb_substr($routeStep['note'], 0, 1000) : null,
                    'readyAt' => $index === 0 ? $now : null,
                ];
            }
            $ruleNames = array_map(static fn (array $r) => '„' . $r['name'] . '“', $route['rules']);
            $reason = trim(($reason ?? '') . ($ruleNames !== [] ? ($reason !== null ? '; ' : '') . 'Regeln ' . implode(', ', $ruleNames) : ''));
            $reason = $reason === '' ? null : $reason;

            // System-Scope: der Aufrufer (Ordo, Proba) braucht keine Entity-Rechte auf ld_opus_*; protokolliert wird er trotzdem
            $context->scope(Context::SYSTEM_SCOPE, fn () => $this->ldOpusJobRepository->create([[
                'id' => $jobId,
                'orderId' => Uuid::fromBytesToHex($item['order_id']),
                'orderLineItemId' => $orderLineItemId,
                'jobNumber' => $this->jobNumber((string) $item['order_number'], (int) $item['position']),
                'status' => JobStatus::WAITING,
                'label' => mb_substr((string) $item['label'], 0, 255),
                'quantity' => $quantity,
                'dueAt' => self::dueAt($payload['ldDeliveryDate'] ?? null) ?? self::dueAt($orderFields['ld_delivery_date'] ?? null),
                'priority' => $route['priority'],
                'express' => $express,
                'route' => [
                    'type' => $route['rules'] === [] ? 'standard' : 'rules',
                    'stations' => array_values(array_filter(array_column($route['steps'], 'stationId'))),
                    'processes' => array_column($route['steps'], 'processId'),
                    'rules' => $route['rules'],
                ],
                'configuration' => $configuration,
                'steps' => $steps,
                'logs' => [[
                    'action' => 'job.created',
                    'oldValue' => null,
                    'newValue' => ['status' => JobStatus::WAITING, 'route' => array_map(static fn (array $s) => $s['stationId'] !== null ? $s['shortName'] : $s['processName'] . ' (ohne Maschine)', $route['steps'])],
                    'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
                    'actorType' => $actor->type,
                    'userId' => $actor->userId,
                    'actorName' => $actor->name,
                    'createdAt' => $now,
                ]],
            ]], $context));
            $created = true;
            $createdAt = $now;

            return $jobId;
        });

        if ($created) {
            $job = $this->connection->fetchAssociative(
                'SELECT j.job_number, LOWER(HEX(j.order_id)) AS order_id, j.label, j.status, LOWER(HEX(o.sales_channel_id)) AS sales_channel_id,
                        oc.email, oc.first_name, oc.last_name
                 FROM ld_opus_job j
                 JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id
                 LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id
                 WHERE j.id = :id',
                ['id' => Uuid::fromHexToBytes($jobId)],
            );
            $details = [
                'occurredAt' => $createdAt,
                'actor' => $actor->toArray(),
                'lineItemLabel' => $job['label'],
                'jobStatus' => $job['status'],
                'salesChannelId' => $job['sales_channel_id'],
                'customerEmail' => $job['email'],
                'customerName' => trim(($job['first_name'] ?? '') . ' ' . ($job['last_name'] ?? '')),
            ];
            $this->eventDispatcher->dispatch(
                OpusStepEvent::create(OpusStepEvent::JOB_CREATED, $jobId, (string) $job['job_number'], (string) $job['order_id'], $orderLineItemId, null, null, $context, $details),
                OpusStepEvent::JOB_CREATED,
            );
            // 0.6: der erste Schritt ist dran
            $first = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(s.id)) AS id, LOWER(HEX(s.station_id)) AS station_id, st.name, s.note, LOWER(HEX(s.process_id)) AS process_id, p.name AS process_name
                 FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id LEFT JOIN ld_opus_process p ON p.id = s.process_id
                 WHERE s.job_id = :id ORDER BY s.position LIMIT 1',
                ['id' => Uuid::fromHexToBytes($jobId)],
            );
            if ($first !== false) {
                $this->eventDispatcher->dispatch(
                    OpusStepEvent::create(OpusStepEvent::STEP_READY, $jobId, (string) $job['job_number'], (string) $job['order_id'], $orderLineItemId, (string) $first['id'], $first['station_id'] ?: null, $context, [
                        'stationName' => $first['station_id'] ? (string) $first['name'] : null, 'note' => $first['note'],
                        'processId' => $first['process_id'] ?: null, 'processName' => $first['process_name'],
                    ] + $details),
                    OpusStepEvent::STEP_READY,
                );
            }
        }

        return $jobId;
    }

    /**
     * {Bestellnummer}-{Position}; ist die Nummer schon vergeben (Nachdruck), mit Zähler: 10061-1-2.
     */
    private function jobNumber(string $orderNumber, int $position): string
    {
        $base = $orderNumber . '-' . max(1, $position);
        $number = $base;
        for ($i = 2; $this->connection->fetchOne('SELECT 1 FROM ld_opus_job WHERE job_number = :n', ['n' => $number]) !== false; ++$i) {
            $number = $base . '-' . $i;
        }

        return $number;
    }

    /**
     * Mensura-Payload → Vertragsform (lineItem: calculation, material, format, motifs, options) plus Roh-Payload.
     *
     * @param array<string, mixed> $mensura
     *
     * @return array<string, mixed>
     */
    public static function configuration(array $mensura): array
    {
        $calculation = $mensura['calculation'] ?? null;
        $calculation = match (true) {
            \is_string($calculation) && $calculation !== '' => ['key' => $calculation, 'label' => $calculation],
            \is_array($calculation) && isset($calculation['key']) => ['key' => (string) $calculation['key'], 'label' => (string) ($calculation['name'] ?? $calculation['label'] ?? $calculation['key'])],
            default => null,
        };
        $material = $mensura['material'] ?? null;
        $material = \is_array($material) && !empty($material['key'])
            ? ['key' => (string) $material['key'], 'label' => (string) ($material['name'] ?? $material['key'])]
            : null;
        $format = $mensura['format'] ?? null;
        $format = \is_array($format) && isset($format['width'], $format['height'])
            ? ['widthMm' => $format['width'], 'heightMm' => $format['height']]
            : null;

        $options = [];
        foreach ($mensura['options'] ?? [] as $option) {
            if (!\is_array($option) || empty($option['group']) || !isset($option['value'])) {
                continue;
            }
            $options[] = [
                'group' => (string) $option['group'],
                'value' => (string) $option['value'],
                'groupLabel' => (string) ($option['groupName'] ?? $option['group']),
                'valueLabel' => (string) ($option['valueName'] ?? $option['value']),
            ];
        }

        return [
            'calculation' => $calculation,
            'material' => $material,
            'format' => $format,
            'motifs' => isset($mensura['motifs']) ? (int) $mensura['motifs'] : null,
            'options' => $options,
            'delivery' => $mensura['delivery'] ?? null,
            'mensura' => $mensura,
        ];
    }

    /**
     * @param array<string, mixed>|null $mensura
     */
    public static function isExpress(?array $mensura): bool
    {
        $delivery = $mensura['delivery'] ?? null;
        if (\is_string($delivery) && \in_array(strtolower($delivery), self::EXPRESS_DELIVERY, true)) {
            return true;
        }
        foreach ($mensura['options'] ?? [] as $option) {
            if (\is_array($option) && ($option['group'] ?? null) === 'express'
                && !\in_array(strtolower((string) ($option['value'] ?? '')), ['', 'nein', 'no', 'none', 'keine', 'standard'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Liefertermin (Datum oder Datum mit Zeit) → Tagesbeginn in der Zeitzone des Betriebs.
     */
    private static function dueAt(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value, OpusTime::zone());
        } catch (\Exception) {
            return null;
        }

        return $date->setTimezone(OpusTime::zone())->setTime(0, 0);
    }
}
