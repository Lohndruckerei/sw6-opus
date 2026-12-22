<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\JobFile\JobFileKind;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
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
 * - 0.14: Jobnummer „<Best.-Nr.> - <Pos.>“ (JobNumber); Ersatz-Jobs (ND, REKLA, eigene Arten) über createReplacement().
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
        private readonly ShipmentGroupKeeper $shipmentGroupKeeper,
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
        return $this->create($orderLineItemId, $context, $integrationName, $reason, false);
    }

    /**
     * Position ohne Druck (Zubehör ohne Mensura-Konfiguration und ohne Proba-Pflicht, z. B. Abstandshalter SW10501;
     * Benutzer 09.12.): wie createForLineItem() (idempotent, Protokoll job.created), aber Route nur bis zur Versand-Station
     * (RoutingEngine::routeWithoutPrint) und ohne eigenen Termin der Termin der Bestellung – der späteste Liefertermin
     * ihrer Positionen –, damit der Job in dieselbe Sendungsgruppe kommt wie die Druckjobs.
     *
     * @return string Job-ID (neu oder bestehend)
     */
    public function createWithoutPrint(string $orderLineItemId, Context $context, ?string $integrationName = null, ?string $reason = null): string
    {
        return $this->create($orderLineItemId, $context, $integrationName, $reason, true);
    }

    /**
     * 0.18 (Wareneingang aus Ordo, `ordo.position.goods_received`): Job mit je einem Schritt je Prozess aus $processIds plus
     * Verpackung (RoutingEngine::routeForProcesses); leere Liste = nur Verpackung. Sonst wie createWithoutPrint() (idempotent,
     * Termin, Sendungsgruppe).
     *
     * @param list<string> $processIds
     */
    public function createForGoodsIn(string $orderLineItemId, array $processIds, Context $context, string $integrationName, string $reason): string
    {
        return $this->create($orderLineItemId, $context, $integrationName, $reason, true, $processIds);
    }

    /**
     * @param list<string>|null $processIds 0.18: nur Wareneingang
     */
    private function create(string $orderLineItemId, Context $context, ?string $integrationName, ?string $reason, bool $withoutPrint, ?array $processIds = null): string
    {
        if (!Uuid::isValid($orderLineItemId)) {
            throw JobCreationException::lineItemNotFound($orderLineItemId);
        }
        $actor = $integrationName !== null
            ? new Actor(LogActor::INTEGRATION, $integrationName)
            : $this->actorResolver->resolve($context);

        $created = null;
        $jobId = $this->connection->transactional(function () use ($orderLineItemId, $actor, $reason, $context, $withoutPrint, $processIds, &$created): string {
            $item = $this->lockLineItem($orderLineItemId);

            // 0.14: nur der normale Job (ohne Art) zählt; Ersatz-Jobs (ND, REKLA) laufen daneben
            $existing = $this->connection->fetchOne(
                'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND order_line_item_version_id = :version AND status <> :cancelled AND kind IS NULL ORDER BY created_at LIMIT 1',
                ['id' => $item['id'], 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => JobStatus::CANCELLED],
            );
            if (\is_string($existing)) {
                return $existing;
            }

            $payload = self::payload($item);
            $mensura = \is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : null;
            $configuration = $mensura !== null ? self::configuration($mensura) : null;
            $express = self::isExpress($mensura);
            $quantity = max(1, (int) $item['quantity']);

            // 0.9: Folgeauftrag – Vorauftrag suchen (Mensura repeatOf); er wirkt nur auf Einstellungen und Maschinenwahl
            $previous = $this->previous($mensura['repeatOf'] ?? null);

            // Route aus Standard-Route und Routing-Regeln (Schnappschuss: spätere Regeländerungen ändern den Job nicht)
            $input = RoutingInput::fromConfiguration($configuration, $quantity, $express);
            $route = $withoutPrint
                ? $this->routingEngine->routeForProcesses($input, $processIds ?? [])
                : $this->routingEngine->route($input->withRepeat($previous['routing'] ?? null));
            $repeatOf = $previous !== null ? self::repeatSnapshot($previous, $route['repeat'] ?? null) : null;
            if ($route['steps'] === []) {
                throw JobCreationException::noActiveStation();
            }
            $now = OpusTime::now();
            $jobId = Uuid::randomHex();
            // 0.14: Grundnummer; eindeutig nur unter nicht abgebrochenen Jobs (ein zweiter normaler Job nach Abbruch bekommt sie wieder)
            $base = JobNumber::base((string) $item['order_number'], (int) $item['position']);

            $this->insertJob($context, [
                'id' => $jobId,
                'orderId' => Uuid::fromBytesToHex($item['order_id']),
                'orderLineItemId' => $orderLineItemId,
                'jobNumber' => $base,
                'baseNumber' => $base,
                'kind' => null,
                'counter' => null,
                'label' => mb_substr((string) $item['label'], 0, 255),
                'quantity' => $quantity,
                'dueAt' => $withoutPrint
                    ? self::dueAt($payload['ldDeliveryDate'] ?? null) ?? $this->orderDueAt($item) ?? $this->positionDueAt($item, $payload)
                    : $this->positionDueAt($item, $payload),
                'priority' => $route['priority'],
                'express' => $express,
                'configuration' => $configuration,
                'repeatOf' => $repeatOf,
            ], $route, self::withRules($reason, $route, $actor->german), ['status' => JobStatus::WAITING], $actor, $now, $repeatOf !== null ? [self::repeatLog($repeatOf, $actor, $now)] : []);
            $created = $now;

            return $jobId;
        });

        if ($created !== null) {
            $this->afterCreate($jobId, $orderLineItemId, $actor, $created, $context);
        }

        return $jobId;
    }

    /**
     * 0.14: Ersatz-Job derselben Position (README „Ersatz produzieren“ und „REKLA_-Job aus Ordo“).
     *
     * Route aus denselben Regeln mit Maschine und Farbeinstellungen des ursprünglichen Jobs (wie 0.9, Herkunft repeat),
     * ohne Schritte an Stationen mit Code data_check; Menge, Termin und Express aus $spec. Dateien übernimmt der Aufrufer
     * (ReplacementService), ebenso den Halt „Keine freigegebenen Druckdaten“.
     *
     * @param array{
     *     kind: string, reference?: ?string, quantity: int, dueAt?: ?\DateTimeImmutable, express?: bool|string|null, reason: string,
     *     source: string, originalJobId?: ?string, complaint?: ?array<string, mixed>, complaintId?: ?string,
     *     requestedAt?: ?\DateTimeImmutable, logReason?: ?string
     * } $spec
     *
     * @return array{jobId: string, created: bool, originalJobId: ?string, warnings: list<string>}
     */
    public function createReplacement(string $orderLineItemId, array $spec, Actor $actor, Context $context): array
    {
        if (!Uuid::isValid($orderLineItemId)) {
            throw JobCreationException::lineItemNotFound($orderLineItemId);
        }
        $orderLineItemId = strtolower($orderLineItemId);
        $warnings = [];
        $created = null;
        $original = null;
        $jobId = $this->connection->transactional(function () use ($orderLineItemId, $spec, $actor, $context, &$warnings, &$created, &$original): string {
            $item = $this->lockLineItem($orderLineItemId);
            $complaintId = isset($spec['complaintId']) && \is_string($spec['complaintId']) && Uuid::isValid($spec['complaintId']) ? strtolower($spec['complaintId']) : null;
            if ($complaintId !== null) {
                // genau ein Job je Reklamation und Position, auch nach Abbruch (idempotent)
                $existing = $this->connection->fetchOne(
                    'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE complaint_id = :c AND order_line_item_id = :li',
                    ['c' => Uuid::fromHexToBytes($complaintId), 'li' => $item['id']],
                );
                if (\is_string($existing)) {
                    return $existing;
                }
            }

            // ursprünglicher Job: von Hand der gewählte, sonst neuester nicht abgebrochener ohne Art, sonst der neueste
            $originalId = $spec['originalJobId'] ?? null;
            $original = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(id)) AS id, job_number, status, label, version, express FROM ld_opus_job
                 WHERE order_line_item_id = :li AND order_line_item_version_id = :version' . ($originalId !== null ? ' AND id = :job' : '') . '
                 ORDER BY kind IS NULL AND status <> :cancelled DESC, created_at DESC LIMIT 1',
                ['li' => $item['id'], 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => JobStatus::CANCELLED]
                    + ($originalId !== null ? ['job' => Uuid::fromHexToBytes($originalId)] : []),
            ) ?: null;

            $payload = self::payload($item);
            $mensura = \is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : null;
            $configuration = $mensura !== null ? self::configuration($mensura) : null;
            // Express: true/false ausdrücklich; 'position' = wie die Position; null = wie der ursprüngliche Job
            $express = match (true) {
                \is_bool($spec['express'] ?? null) => $spec['express'],
                ($spec['express'] ?? null) === 'position' || $original === null => self::isExpress($mensura),
                default => (bool) $original['express'],
            };
            $quantity = max(1, (int) $spec['quantity']);
            $routing = $original !== null ? $this->routingOf($original) : null;
            $route = $this->routingEngine->route(RoutingInput::fromConfiguration($configuration, $quantity, $express)->withRepeat($routing));
            // ohne Datenprüfung: die Daten sind schon freigegeben (bzw. der erste Schritt wartet auf sie)
            $checkStations = array_map('strtolower', $this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE code = :code', ['code' => StationCode::DATA_CHECK]));
            $route['steps'] = array_values(array_filter($route['steps'], static fn (array $s) => $s['stationId'] === null || !\in_array(strtolower((string) $s['stationId']), $checkStations, true)));
            if ($route['steps'] === []) {
                throw JobCreationException::noActiveStation();
            }

            // Datenversion der zuletzt freigegebenen Druckdaten der Position (gleiche Quelle wie die Dateiübernahme),
            // damit schon opus.job.created sie trägt; ohne freigegebene Daten null
            $source = $this->connection->fetchAssociative(
                'SELECT j.version, f.version_number FROM ld_opus_job_file f JOIN ld_opus_job j ON j.id = f.job_id
                 WHERE j.order_line_item_id = :li AND f.superseded_at IS NULL AND f.kind = :kind
                 ORDER BY f.version_number IS NULL, f.version_number DESC, f.created_at DESC LIMIT 1',
                ['li' => $item['id'], 'kind' => JobFileKind::ARTWORK],
            );
            $dataVersion = $source === false ? null : ((int) ($source['version'] ?? $source['version_number'] ?? 0) ?: null);

            $base = JobNumber::base((string) $item['order_number'], (int) $item['position']);
            $kind = $spec['kind'];
            [$number, $counter] = $this->replacementNumber($item['id'], $kind, $base, $spec['reference'] ?? null, $warnings);
            $now = OpusTime::now();
            $jobId = Uuid::randomHex();
            $originalJob = $original !== null ? ['jobId' => $original['id'], 'jobNumber' => (string) $original['job_number'], 'status' => (string) $original['status']] : null;
            $replacement = [
                'source' => $spec['source'],
                'reason' => mb_substr(trim($spec['reason']), 0, 1000),
                'quantity' => $quantity,
                'originalJob' => $originalJob,
                'complaint' => $spec['complaint'] ?? null,
                'requestedAt' => OpusTime::dateTime($spec['requestedAt'] ?? $now),
                'requestedBy' => $actor->toArray(),
                'cancelRequested' => null,
            ];

            $this->insertJob($context, [
                'id' => $jobId,
                'orderId' => Uuid::fromBytesToHex($item['order_id']),
                'orderLineItemId' => $orderLineItemId,
                'jobNumber' => $number,
                'baseNumber' => $base,
                'kind' => $kind,
                'counter' => $counter,
                'complaintId' => $complaintId,
                'replacement' => $replacement,
                'version' => $dataVersion,
                'label' => mb_substr((string) $item['label'], 0, 255),
                'quantity' => $quantity,
                // dueAt angegeben (auch null = kein Termin) gilt; fehlt es, der Termin der Position
                'dueAt' => \array_key_exists('dueAt', $spec) ? $spec['dueAt'] : $this->positionDueAt($item, $payload),
                'priority' => $route['priority'],
                'express' => $express,
                'configuration' => $configuration,
                'repeatOf' => null,
            ], $route, self::withRules($spec['logReason'] ?? $replacement['reason'], $route, $actor->german), [
                'status' => JobStatus::WAITING, 'kind' => $kind, 'counter' => $counter, 'replacement' => [
                    'source' => $replacement['source'], 'quantity' => $quantity, 'originalJobNumber' => $originalJob['jobNumber'] ?? null,
                    'complaintId' => $complaintId,
                ],
            ], $actor, $now);

            if ($original !== null) {
                $this->connection->insert('ld_opus_log', [
                    'id' => Uuid::randomBytes(),
                    'job_id' => Uuid::fromHexToBytes($original['id']),
                    'action' => 'job.replacement_created',
                    'new_value' => json_encode(['jobId' => $jobId, 'jobNumber' => $number, 'kind' => $kind, 'quantity' => $quantity, 'reason' => $replacement['reason']], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
                    'reason' => $replacement['reason'],
                    'actor_type' => $actor->type,
                    'user_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
                    'actor_name' => $actor->name,
                    'created_at' => ShipmentGroupKeeper::storage($now),
                ]);
                $this->connection->executeStatement('UPDATE ld_opus_job SET revision = revision + 1 WHERE id = :id', ['id' => Uuid::fromHexToBytes($original['id'])]);
            }
            $created = $now;

            return $jobId;
        });

        if ($created !== null) {
            $this->afterCreate($jobId, $orderLineItemId, $actor, $created, $context);
        }

        return ['jobId' => $jobId, 'created' => $created !== null, 'originalJobId' => $original['id'] ?? null, 'warnings' => $warnings];
    }

    /**
     * 0.14: Nummer eines Ersatz-Jobs. Opus zählt (ND, eigene Arten; abgebrochene zählen mit); bei REKLA gilt Ordos
     * reference, wenn sie zum Muster REKLA[n]_<Grundnummer> passt und frei ist – sonst nächster freier Zähler mit Hinweis.
     *
     * @param list<string> $warnings
     *
     * @return array{0: string, 1: ?int}
     */
    private function replacementNumber(string $lineItemIdBytes, string $kind, string $base, ?string $reference, array &$warnings): array
    {
        $taken = fn (string $number) => $this->connection->fetchOne('SELECT 1 FROM ld_opus_job WHERE job_number = :n', ['n' => $number]) !== false;
        if ($reference !== null && $reference !== '') {
            $parsed = JobNumber::parse($reference);
            if ($parsed !== null && $parsed['kind'] === $kind && $parsed['base'] === $base && !$taken($reference)) {
                return [$reference, $parsed['counter']];
            }
            $warnings[] = $parsed === null || $parsed['kind'] !== $kind || $parsed['base'] !== $base
                ? \sprintf('Nummer „%s“ passt nicht zu %s_%s', $reference, $kind, $base)
                : \sprintf('Nummer „%s“ ist schon vergeben', $reference);
        }
        $counters = $this->connection->fetchFirstColumn(
            'SELECT COALESCE(counter, 1) FROM ld_opus_job WHERE order_line_item_id = :li AND kind = :kind',
            ['li' => $lineItemIdBytes, 'kind' => $kind],
        );
        $next = $counters === [] ? 1 : max(array_map('intval', $counters)) + 1;
        for (;; ++$next) {
            $counter = $next >= 2 ? $next : null;
            $number = JobNumber::format($kind, $counter, $base);
            if (!$taken($number)) {
                return [$number, $counter];
            }
        }
    }

    /**
     * Position sperren und lesen: zwei gleichzeitige Aufrufe (Ordo und Proba) legen nicht zwei Jobs an.
     *
     * @return array<string, mixed>
     */
    private function lockLineItem(string $orderLineItemId): array
    {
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

        return $item;
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private static function payload(array $item): array
    {
        return \is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
    }

    /**
     * Termin der Position: Liefertermin der Position, sonst Gesamttermin der Bestellung.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $payload
     */
    private function positionDueAt(array $item, array $payload): ?\DateTimeImmutable
    {
        $orderFields = \is_string($item['order_custom_fields']) ? (json_decode($item['order_custom_fields'], true) ?: []) : [];

        return self::dueAt($payload['ldDeliveryDate'] ?? null) ?? self::dueAt($orderFields['ld_delivery_date'] ?? null);
    }

    /**
     * Position ohne Druck ohne eigenen Termin: der späteste Liefertermin der übrigen Positionen der Bestellung
     * (`payload.ldDeliveryDate`), damit der Job in die Sendungsgruppe der Druckjobs fällt (gleicher Termin). Null, wenn
     * keine Position einen Termin hat (z. B. Bestellung nur aus Artikeln ohne Druck); dann gilt der Gesamttermin.
     *
     * @param array<string, mixed> $item
     */
    private function orderDueAt(array $item): ?\DateTimeImmutable
    {
        $latest = null;
        foreach ($this->connection->fetchFirstColumn(
            'SELECT payload FROM order_line_item WHERE order_id = :order AND order_version_id = :version AND version_id = :version AND id <> :id',
            ['order' => $item['order_id'], 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'id' => $item['id']],
        ) as $payload) {
            $due = self::dueAt((\is_string($payload) ? (json_decode($payload, true) ?: []) : [])['ldDeliveryDate'] ?? null);
            if ($due !== null && ($latest === null || $due > $latest)) {
                $latest = $due;
            }
        }

        return $latest;
    }

    /**
     * @param array<string, mixed> $route
     */
    private static function withRules(?string $reason, array $route, bool $german = true): ?string
    {
        $ruleNames = array_map(static fn (array $r) => ($german ? '„' : '“') . $r['name'] . ($german ? '“' : '”'), $route['rules']);
        $reason = trim($reason ?? '');
        $reason = trim($reason . ($ruleNames !== [] ? ($reason !== '' ? '; ' : '') . ($german ? 'Regeln ' : 'Rules ') . implode(', ', $ruleNames) : ''));

        return $reason === '' ? null : mb_substr($reason, 0, 1000);
    }

    /**
     * Job mit Schritten und Protokoll job.created anlegen (System-Scope: der Aufrufer braucht keine Entity-Rechte).
     *
     * @param array<string, mixed>       $fields   Job-Felder ohne status, route, steps, logs
     * @param array<string, mixed>       $route    Ergebnis der RoutingEngine
     * @param array<string, mixed>       $newValue newValue von job.created (ohne route)
     * @param list<array<string, mixed>> $moreLogs weitere Protokolleinträge (z. B. job.repeat_of)
     */
    private function insertJob(Context $context, array $fields, array $route, ?string $reason, array $newValue, Actor $actor, \DateTimeImmutable $now, array $moreLogs = []): void
    {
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

        $context->scope(Context::SYSTEM_SCOPE, fn () => $this->ldOpusJobRepository->create([$fields + [
            'status' => JobStatus::WAITING,
            'route' => [
                'type' => $route['rules'] === [] ? 'standard' : 'rules',
                'stations' => array_values(array_filter(array_column($route['steps'], 'stationId'))),
                'processes' => array_column($route['steps'], 'processId'),
                'rules' => $route['rules'],
            ],
            'steps' => $steps,
            'logs' => [[
                'action' => 'job.created',
                'oldValue' => null,
                'newValue' => $newValue + ['route' => array_map(static fn (array $s) => $s['stationId'] !== null ? $s['shortName'] : $s['processName'] . ' (ohne Maschine)', $route['steps'])],
                'reason' => $reason,
                'actorType' => $actor->type,
                'userId' => $actor->userId,
                'actorName' => $actor->name,
                'createdAt' => $now,
            ], ...$moreLogs],
        ]], $context));
    }

    /**
     * Nach dem Anlegen: opus.job.created, opus.step.ready des ersten Schritts, Sendungsgruppe (0.12).
     */
    private function afterCreate(string $jobId, string $orderLineItemId, Actor $actor, \DateTimeImmutable $createdAt, Context $context): void
    {
        $job = $this->connection->fetchAssociative(
            'SELECT j.job_number, LOWER(HEX(j.order_id)) AS order_id, j.label, j.status, LOWER(HEX(o.sales_channel_id)) AS sales_channel_id,
                    j.base_number, j.kind, j.counter, LOWER(HEX(j.complaint_id)) AS complaint_id, j.version, j.quantity,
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
            // 0.14
            ...JobNumber::fields($job['base_number'], $job['kind'], $job['counter'] !== null ? (int) $job['counter'] : null, $job['complaint_id']),
            'version' => $job['version'] !== null ? (int) $job['version'] : null,
            // 0.20: Stückzahl des neuen Jobs (Ordos Nachkalkulation von „Ersatz produzieren“)
            'quantity' => $job['quantity'] !== null ? (int) $job['quantity'] : null,
        ];
        $this->eventDispatcher->dispatch(
            OpusStepEvent::create(OpusStepEvent::JOB_CREATED, $jobId, (string) $job['job_number'], (string) $job['order_id'], $orderLineItemId, null, null, $context, $details),
            OpusStepEvent::JOB_CREATED,
        );
        // 0.12: Job mit Versand-Schritt in seine Sendungsgruppe (macht eine vollständige Gruppe wieder unvollständig)
        $groupEvents = $this->connection->transactional(function () use ($jobId, $actor, $context): array {
            $this->connection->executeQuery('SELECT id FROM ld_opus_job WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($jobId)]);

            return $context->scope(Context::SYSTEM_SCOPE, fn () => $this->shipmentGroupKeeper->afterChange($jobId, [], $actor, $context));
        });
        // 0.6: der erste Schritt ist dran
        $first = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(s.id)) AS id, LOWER(HEX(s.station_id)) AS station_id, st.name, s.note, LOWER(HEX(s.process_id)) AS process_id, p.name AS process_name
             FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id LEFT JOIN ld_opus_process p ON p.id = s.process_id
             WHERE s.job_id = :id ORDER BY s.position LIMIT 1',
            ['id' => Uuid::fromHexToBytes($jobId)],
        );
        // 0.17: Ist der erste Schritt schon der Versand-Schritt (Job ohne Druck), entscheidet die Sendungsgruppe: wartet sie,
        // kein opus.step.ready (nur collect_waiting); wird sie gerade vollständig, kommt step.ready von ihr (nicht doppelt)
        $firstHandled = $first !== false && array_filter($groupEvents, static fn (OpusStepEvent $e) => $e->getStepId() === $first['id']
            && \in_array($e->getName(), [OpusStepEvent::STEP_READY, OpusStepEvent::STEP_COLLECT_WAITING], true)) !== [];
        if ($first !== false && !$firstHandled) {
            $this->eventDispatcher->dispatch(
                OpusStepEvent::create(OpusStepEvent::STEP_READY, $jobId, (string) $job['job_number'], (string) $job['order_id'], $orderLineItemId, (string) $first['id'], $first['station_id'] ?: null, $context, [
                    'stationName' => $first['station_id'] ? (string) $first['name'] : null, 'note' => $first['note'],
                    'processId' => $first['process_id'] ?: null, 'processName' => $first['process_name'],
                    'quantity' => null, // 0.20: nur bei opus.job.created
                ] + $details),
                OpusStepEvent::STEP_READY,
            );
        }
        foreach ($groupEvents as $event) {
            $this->eventDispatcher->dispatch($event, $event->getName());
        }
    }

    /**
     * 0.9: Vorauftrag zur Position aus Mensura repeatOf (README 0.9 „Vorauftrag finden“).
     *
     * Job: der neueste nicht abgebrochene, sonst der neueste abgebrochene. Je Prozess zählt der letzte erledigte Schritt,
     * sonst der letzte nicht übersprungene (Station und Einstellungen). Ohne gültiges repeatOf: null (kein Bezug).
     *
     * @return array{input: array<string, mixed>, job: array<string, mixed>|null, files: list<array<string, mixed>>, routing: array<string, mixed>|null}|null
     */
    private function previous(mixed $repeatOf): ?array
    {
        // Uuid::isValid lehnt Großbuchstaben ab: erst klein schreiben (Mensura schreibt sie ohnehin klein)
        $lineItemId = \is_array($repeatOf) && \is_string($repeatOf['lineItemId'] ?? null) ? strtolower($repeatOf['lineItemId']) : null;
        if ($lineItemId === null || !Uuid::isValid($lineItemId)) {
            return null;
        }
        $item = $this->connection->fetchAssociative(
            'SELECT oli.position, oli.label, o.order_number FROM order_line_item oli
             JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             WHERE oli.id = :id AND oli.version_id = :version',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        $orderNumber = \is_string($repeatOf['orderNumber'] ?? null) && $repeatOf['orderNumber'] !== '' ? $repeatOf['orderNumber']
            : ($item !== false ? (string) $item['order_number'] : null);
        $input = [
            'lineItemId' => $lineItemId,
            'orderNumber' => $orderNumber,
            // 0.15: Position aus der Bestellung, sonst Mensuras repeatOf.position
            'position' => $item !== false && (int) $item['position'] > 0 ? (int) $item['position']
                : (\is_int($repeatOf['position'] ?? null) && $repeatOf['position'] > 0 ? $repeatOf['position'] : null),
            'source' => ($repeatOf['source'] ?? null) === 'reorder' ? 'reorder' : 'configurator',
            'filesReused' => ($repeatOf['filesReused'] ?? false) === true,
            'lineItemLabel' => $item !== false && $item['label'] !== null ? (string) $item['label'] : null,
        ];

        $job = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, job_number, status, label FROM ld_opus_job
             WHERE order_line_item_id = :id AND order_line_item_version_id = :version
             ORDER BY status = :cancelled, created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => JobStatus::CANCELLED],
        );
        if ($job === false) {
            return ['input' => $input, 'job' => null, 'files' => [], 'routing' => null];
        }
        $input['lineItemLabel'] ??= $job['label'] !== null ? (string) $job['label'] : null;

        $routing = $this->routingOf($job);

        $files = array_map(static fn (array $f) => [
            'name' => (string) $f['name'],
            'versionNumber' => $f['version_number'] !== null ? (int) $f['version_number'] : null,
            'pageCount' => $f['page_count'] !== null ? (int) $f['page_count'] : null,
        ], $this->connection->fetchAllAssociative(
            'SELECT name, version_number, page_count FROM ld_opus_job_file WHERE job_id = :job AND superseded_at IS NULL AND kind = :kind ORDER BY name',
            ['job' => Uuid::fromHexToBytes($job['id']), 'kind' => JobFileKind::ARTWORK],
        ));

        return [
            'input' => $input,
            'job' => $job,
            'files' => $files,
            'routing' => $routing,
        ];
    }

    /**
     * 0.9: Einstellungen und Station je Prozess eines Jobs (für RoutingInput::withRepeat). Je Prozess zählt der letzte
     * erledigte Schritt, sonst der letzte nicht übersprungene.
     *
     * @param array<string, mixed> $job mit id, job_number
     *
     * @return array{jobNumber: string, processes: array<string, array<string, mixed>>}
     */
    private function routingOf(array $job): array
    {
        $processes = [];
        $done = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.process_id)) AS process_id, LOWER(HEX(s.station_id)) AS station_id, st.name AS station_name, s.machine, s.settings, s.status
             FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id
             WHERE s.job_id = :job AND s.process_id IS NOT NULL ORDER BY s.position',
            ['job' => Uuid::fromHexToBytes($job['id'])],
        ) as $step) {
            $pid = (string) $step['process_id'];
            if ($step['status'] === StepStatus::SKIPPED || (isset($done[$pid]) && $step['status'] !== StepStatus::DONE)) {
                continue;
            }
            $settings = [];
            foreach (\is_string($step['settings']) ? (json_decode($step['settings'], true) ?: []) : [] as $setting) {
                if (\is_array($setting) && \is_string($setting['key'] ?? null) && \array_key_exists('value', $setting)) {
                    $settings[$setting['key']] = $setting['value'];
                }
            }
            $sid = $step['station_id'] ?: null;
            $machine = \is_string($step['machine']) ? (json_decode($step['machine'], true) ?: []) : [];
            $snapshotName = null;
            foreach (\is_array($machine['candidates'] ?? null) ? $machine['candidates'] : [] as $candidate) {
                if (\is_array($candidate) && ($candidate['stationId'] ?? null) === $sid) {
                    $snapshotName = $candidate['name'] ?? null;
                }
            }
            $processes[$pid] = ['stationId' => $sid, 'stationName' => $step['station_name'] ?? $snapshotName, 'settings' => $settings];
            if ($step['status'] === StepStatus::DONE) {
                $done[$pid] = true;
            }
        }

        return ['jobNumber' => (string) $job['job_number'], 'processes' => $processes];
    }

    /**
     * 0.9: Schnappschuss job.repeatOf (Spalte repeat_of); Texte und Namen ergänzt JobReader beim Lesen.
     *
     * @param array<string, mixed>      $previous aus previous()
     * @param array<string, mixed>|null $repeat   Ergebnis der RoutingEngine (settings, machines)
     *
     * @return array<string, mixed>
     */
    private static function repeatSnapshot(array $previous, ?array $repeat): array
    {
        $job = $previous['job'];

        return $previous['input'] + [
            'found' => $job !== null,
            'jobId' => $job['id'] ?? null,
            'jobNumber' => $job !== null ? (string) $job['job_number'] : null,
            'jobStatus' => $job !== null ? (string) $job['status'] : null,
            'settings' => $job !== null ? ($repeat['settings'] ?? []) : [],
            'machines' => $job !== null ? ($repeat['machines'] ?? []) : [],
            'files' => $previous['files'],
        ];
    }

    /**
     * 0.9: Protokoll job.repeat_of direkt nach job.created (README 0.9 „Protokoll“).
     *
     * @param array<string, mixed> $repeatOf
     *
     * @return array<string, mixed>
     */
    private static function repeatLog(array $repeatOf, Actor $actor, \DateTimeImmutable $now): array
    {
        $reference = JobReader::repeatReference($repeatOf, $actor->german); // 0.15: „10042 - 1“
        $chosen = array_values(array_filter($repeatOf['machines'], static fn (array $m) => $m['result'] === 'chosen'));

        return [
            'action' => 'job.repeat_of',
            'oldValue' => null,
            'newValue' => [
                'found' => $repeatOf['found'],
                'jobNumber' => $repeatOf['jobNumber'],
                'orderNumber' => $repeatOf['orderNumber'],
                'position' => $repeatOf['position'],
                'applied' => array_values(array_unique(array_column(array_filter($repeatOf['settings'], static fn (array $s) => $s['result'] === 'applied'), 'key'))),
                'preferredStation' => $chosen !== [] ? $chosen[0]['stationName'] : null,
            ],
            'reason' => match (true) {
                $repeatOf['found'] && $actor->german => 'Einstellungen wie ' . $reference . ' (Arbeitsauftrag ' . $repeatOf['jobNumber'] . ')',
                $repeatOf['found'] => 'Settings as in ' . $reference . ' (work order ' . $repeatOf['jobNumber'] . ')',
                $actor->german => 'Vorauftrag ' . $reference . ' nicht intern gefertigt – normales Routing',
                default => 'Previous ' . $reference . ' not produced in-house – normal routing',
            },
            'actorType' => $actor->type,
            'userId' => $actor->userId,
            'actorName' => $actor->name,
            'createdAt' => $now->modify('+1 millisecond'), // gleich nach job.created
        ];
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
            'print' => PrintSpec::normalize($mensura['print'] ?? null), // 0.15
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
