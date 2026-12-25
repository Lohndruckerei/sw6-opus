<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Service\Route\ReplacementToolbox;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\Process\RouteLevel;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationEntity;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\SettingCatalog;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Route\RouteAccess;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesedienst für den Arbeitsplatz: liefert Arrays genau in Vertragsform (docs/contract/schema).
 * Preise, EK und Marge kommen nie vor.
 */
class JobReader
{
    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly ActorResolver $actorResolver,
        private readonly StationReader $stationReader,
        private readonly Connection $connection,
        private readonly StationAccess $stationAccess,
        private readonly SettingCatalog $settingCatalog,
        private readonly ChecklistResolver $checklistResolver,
        private readonly ?GangReader $gangReader = null,
        private readonly ?RouteAccess $routeAccess = null,
        /** Ordos Lesedienst `ordo.move_info` (Ordo-Vertrag 1.52), nur über seine Methoden genutzt */
        private readonly ?object $ordoMoveInfo = null,
        ?CurrentConfiguration $currentConfiguration = null,
    ) {
        $this->current = $currentConfiguration ?? new CurrentConfiguration($connection, $settingCatalog);
    }

    /** 0.32: Kennwert der Karte eines Schritts (stepStart.expectedConfiguration) */
    public function configurationVersion(OpusJobEntity $job, OpusJobStepEntity $step): string
    {
        return $this->current->version($job, $step);
    }

    /** @var array<string, array<string, mixed>>|null 0.7: Einstellungsarten je Aufruf von format() */
    private ?array $types = null;
    /** @var array<string, array<string, mixed>>|null 0.7: Stationen (Kurzform) für die Maschinenwahl */
    private ?array $briefs = null;

    public const SEARCH_LIMIT = 25;
    /** 0.16: Einträge des Protokolls in der Akte und je „Mehr laden“ (Vorgabe), höchstens LOG_PAGE_MAX */
    private readonly CurrentConfiguration $current;

    public const LOG_PAGE = 50;
    public const LOG_PAGE_MAX = 200;
    /** 0.5: Aktionen, die nur an zugeordneten Stationen gehen (403 OPUS__STATION_NOT_ASSIGNED) */
    public const STATION_WORK_ACTIONS = ['start', 'finish', 'block', 'unblock', 'reroute'];
    public const QUEUE_LIMIT = 100;
    public const QUEUE_LIMIT_MAX = 200;

    /** Reihenfolge der Suche: laufende Jobs zuerst */
    private const SEARCH_STATUS_ORDER = [JobStatus::IN_PROGRESS, JobStatus::BLOCKED, JobStatus::WAITING, JobStatus::DONE, JobStatus::CANCELLED];

    /**
     * Liste einer Station (admin-queue.schema.json#/$defs/queueResponse).
     *
     * @param array<string, mixed> $request queueRequest: term, materials, doneSince, limit
     *
     * @return array<string, mixed>
     */
    public function queue(string $stationId, array $request, Context $context): array
    {
        $station = $this->stationReader->station($stationId, $context);
        if ($station === null) {
            throw OpusException::stationNotFound($stationId, $this->actorResolver->resolve($context)->german);
        }
        $stationId = $station['id'];
        $this->stationAccess->assertStation($stationId, $context, $this->actorResolver->resolve($context)->german);
        $term = \is_string($request['term'] ?? null) ? mb_strtolower(trim(mb_substr($request['term'], 0, 100))) : '';
        $materials = array_values(array_filter(\is_array($request['materials'] ?? null) ? $request['materials'] : [], 'is_string'));
        $limit = max(1, min(self::QUEUE_LIMIT_MAX, (int) ($request['limit'] ?? self::QUEUE_LIMIT)));
        $doneSince = self::parseDateTime($request['doneSince'] ?? null) ?? new \DateTimeImmutable('today', OpusTime::zone());

        // o26-2: Stufe 1 – Spalte, „dran“, Filter, Sortierung und Begrenzung aus einer schlanken Abfrage (nur die Felder dafür)
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.id)) AS step_id, LOWER(HEX(s.job_id)) AS job_id, s.status, s.ready_at, s.started_at, s.finished_at,
                    NOT EXISTS (
                        SELECT 1 FROM ld_opus_job_step p
                        WHERE p.job_id = s.job_id AND p.status NOT IN (:completed)
                          AND (p.position < s.position OR (p.position = s.position AND p.id < s.id))
                    ) AS is_ready,
                    j.job_number, j.label, j.due_at, j.priority, JSON_EXTRACT(j.configuration, \'$.material\') AS material,
                    s.settings, j.order_deviations,
                    o.order_number, o.order_date_time, oc.id AS customer_row, oc.first_name, oc.last_name, oc.company, oc.customer_number,
                    oli.label AS line_label, oli.position AS line_position, oli.quantity AS line_quantity
             FROM ld_opus_job_step s
             JOIN ld_opus_job j ON j.id = s.job_id
             LEFT JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id
             LEFT JOIN order_line_item oli ON oli.id = j.order_line_item_id AND oli.version_id = j.order_line_item_version_id
             WHERE s.station_id = :station AND j.status <> :cancelled
               AND (s.status IN (:open) OR (s.status = :done AND s.finished_at >= :doneSince))',
            [
                'station' => Uuid::fromHexToBytes($stationId),
                'cancelled' => JobStatus::CANCELLED,
                'completed' => StepStatus::COMPLETED,
                'open' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED],
                'done' => StepStatus::DONE,
                'doneSince' => $doneSince->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v'),
            ],
            ['open' => ArrayParameterType::STRING, 'completed' => ArrayParameterType::STRING],
        );

        $this->current->reset();
        $columns = ['waiting' => [], 'inProgress' => [], 'blocked' => [], 'done' => []];
        $upcoming = 0;
        foreach ($rows as $row) {
            if (!self::matches($this->filterBrief($row), $term, $materials)) {
                continue;
            }
            $ready = (bool) $row['is_ready'];
            if ($row['status'] === StepStatus::WAITING && !$ready) {
                ++$upcoming;
                continue;
            }
            $column = match ($row['status']) {
                StepStatus::WAITING => 'waiting',
                StepStatus::IN_PROGRESS => 'inProgress',
                StepStatus::BLOCKED => 'blocked',
                default => 'done',
            };
            $due = self::utc($row['due_at']);
            $columns[$column][] = [
                'stepId' => $row['step_id'],
                'jobId' => $row['job_id'],
                'job' => ['urgency' => OpusTime::urgency($due), 'priority' => (int) $row['priority'], 'dueDate' => OpusTime::date($due)],
                'waitingSince' => $ready ? OpusTime::dateTime(self::utc($row['ready_at'])) : null,
                'startedAt' => OpusTime::dateTime(self::utc($row['started_at'])),
                'finishedAt' => OpusTime::dateTime(self::utc($row['finished_at'])),
                'ref' => $row,
            ];
        }

        $rank = static fn (array $item) => ['overdue' => 0, 'today' => 1][$item['job']['urgency']] ?? 2;
        usort($columns['waiting'], static fn (array $a, array $b) => [$rank($a), -$a['job']['priority'], $a['job']['dueDate'] ?? '9999', $a['waitingSince'] ?? '9999']
            <=> [$rank($b), -$b['job']['priority'], $b['job']['dueDate'] ?? '9999', $b['waitingSince'] ?? '9999']);
        usort($columns['inProgress'], static fn (array $a, array $b) => [$a['startedAt'] ?? '', $a['stepId']] <=> [$b['startedAt'] ?? '', $b['stepId']]);
        usort($columns['blocked'], static fn (array $a, array $b) => [$a['waitingSince'] ?? '', $a['stepId']] <=> [$b['waitingSince'] ?? '', $b['stepId']]);
        usort($columns['done'], static fn (array $a, array $b) => [$b['finishedAt'] ?? '', $b['stepId']] <=> [$a['finishedAt'] ?? '', $a['stepId']]);
        $columns = array_map(static fn (array $list) => \array_slice($list, 0, $limit), $columns);

        // Stufe 2: nur die angezeigten Jobs laden, ohne Bestellung und Position (kommen aus Stufe 1)
        $jobIds = [];
        foreach ($columns as $list) {
            foreach ($list as $light) {
                $jobIds[$light['jobId']] = true;
            }
        }
        $jobs = $this->loadForQueue(array_keys($jobIds), $context);
        $briefs = [];
        // 0.21: Sammelformen der Jobs (aktive Mitgliedschaft), je Sammelform einmal aus Sicht dieser Maschine
        $gangs = $this->gangReader?->activeForJobs(array_keys($jobIds)) ?? [];
        $queueGangs = [];
        $moves = $this->ordoMoves($jobs->getElements(), $context);
        foreach ($columns as $name => $list) {
            $items = [];
            foreach ($list as $light) {
                $job = $jobs->get($light['jobId']);
                if ($job === null) {
                    continue;
                }
                $sorted = StepFlow::sorted($job->getSteps() ?? []);
                $index = null;
                foreach ($sorted as $i => $step) {
                    if ($step->getId() === $light['stepId']) {
                        $index = $i;
                        break;
                    }
                }
                if ($index === null) {
                    continue;
                }
                $step = $sorted[$index];
                $isReady = StepFlow::readiness($sorted)[$step->getId()];
                $brief = $briefs[$job->getId()] ??= $this->brief($job, $context, $light['ref']);
                $item = $this->queueItem($step, $sorted, $index, $isReady, $brief, $job->getStatus(), $job->getOffRoute() !== null, self::repeatMark($job->getRepeatOf()), $this->checklistResolver->mark($job, $step, $sorted))
                    + ['settings' => $this->stepSettings($step->getSettings(), $this->actorResolver->resolve($context)->german), // 0.28: z. B. Schnittart am Plotter
                        // 0.31: Anweisungen (für alle Stationen und für diesen Schritt), Kennzeichen „weicht von der Bestellung ab“
                        'instructions' => ['job' => $job->getInstruction(), 'step' => $step->getInstruction()],
                        'orderDeviation' => $job->getOrderDeviations() !== [],
                        // 0.32: Material, das an diesem Schritt gilt, und Kennwert dessen, was die Karte zeigt
                        'material' => $this->current->material($job, $step, $this->actorResolver->resolve($context)->german),
                        'configurationVersion' => $this->current->version($job, $step),
                        // 0.31: „von Produktion, Sepp: Material fehlt“ nur dort, wo der Job gerade liegt
                        // 0.31.1: dazu die Ordo-Position für „Verschieben“
                        'moveIn' => ($here = $job->getKind() === null && StepFlow::current($sorted)?->getId() === $step->getId() ? ($moves[$job->getOrderLineItemId() ?? ''] ?? null) : null)['moveIn'] ?? null,
                        'ordoPositionId' => $here['positionId'] ?? null]
                    // 0.33: Werkzeugkasten „Position bewegen“, wer die Position geholt hat, gedruckter Laufzettel noch gültig?
                    + $this->toolbox($job, $sorted, $here, StepFlow::current($sorted)?->getId() === $step->getId(), $context)
                    + ['ticketOutdated' => $this->ticketOutdated($job)];
                $gang = $gangs[$job->getId()] ?? null;
                if ($gang !== null && $this->gangReader !== null) {
                    $gang = ['share' => $gang['share']] + ($queueGangs[$gang['gangId']] ??= $this->gangReader->queueGang($gang, $stationId, $context));
                }
                $items[] = $item + ['gang' => $gang];
            }
            $columns[$name] = $items;
        }

        return [
            'station' => $station,
            'generatedAt' => OpusTime::dateTime(OpusTime::now()),
            'waiting' => $columns['waiting'],
            'inProgress' => $columns['inProgress'],
            'blocked' => $columns['blocked'],
            'done' => $columns['done'],
            'upcoming' => $upcoming,
        ];
    }

    /**
     * 0.31: Ordo-Position und Kennzeichen „hierher verschoben“ aus Ordo (5.34.4) je Bestellposition; ohne den Dienst leer.
     * Ersatz-Aufträge (ND, REKLA) lassen sich nicht über die Position verschieben und fehlen.
     *
     * @param array<OpusJobEntity> $jobs
     *
     * @return array<string, array<string, mixed>> positionId, moveIn, 0.33: moveButton, returnButton, moveOut
     */
    private function ordoMoves(array $jobs, Context $context): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (OpusJobEntity $j) => $j->getKind() === null ? $j->getOrderLineItemId() : null, $jobs))));
        if ($ids === [] || $this->ordoMoveInfo === null || !method_exists($this->ordoMoveInfo, 'forLineItems')) {
            return [];
        }
        $result = [];
        foreach ((array) $this->ordoMoveInfo->forLineItems($ids, $context) as $lineItemId => $info) {
            if (!\is_array($info)) {
                continue;
            }
            $move = $info['moveIn'] ?? null;
            $out = $info['moveOut'] ?? null;
            $result[(string) $lineItemId] = [
                'positionId' => \is_string($info['positionId'] ?? null) ? $info['positionId'] : null,
                'moveIn' => \is_array($move) && isset($move['moveId'], $move['at']) ? [
                    'moveId' => $move['moveId'], 'fromWorkspaceName' => $move['fromWorkspaceName'] ?? null, 'fromStationName' => $move['fromStationName'] ?? null,
                    'userName' => $move['userName'] ?? null, 'reason' => $move['reason'] ?? null, 'text' => $move['text'] ?? null, 'at' => $move['at'],
                    'canUndo' => (bool) ($move['canUndo'] ?? false), 'canReturn' => (bool) ($move['canReturn'] ?? false),
                ] : null,
                // 0.33: Werkzeugkasten von Ordo (1.53.7) unverändert, Texte sind übersetzt
                'moveButton' => \is_array($info['moveButton'] ?? null) ? $info['moveButton'] : null,
                'returnButton' => \is_array($info['returnButton'] ?? null) ? $info['returnButton'] : null,
                'moveOut' => \is_array($out) && isset($out['moveId']) ? [
                    'moveId' => $out['moveId'], 'kind' => $out['kind'] ?? null, 'byUserName' => $out['byUserName'] ?? null, 'workspaceName' => $out['workspaceName'] ?? null,
                    'toStationName' => $out['toStationName'] ?? null, 'reason' => $out['reason'] ?? null, 'at' => $out['at'] ?? null,
                ] : null,
            ];
        }

        return $result;
    }

    /**
     * 0.33: Felder für den Werkzeugkasten, nur wo der Auftrag gerade liegt. Mit Ordo-Position von Ordo, für Ersatz-Aufträge von Opus.
     *
     * @param list<OpusJobStepEntity>   $sorted
     * @param array<string, mixed>|null $ordo
     *
     * @return array{moveButton: ?array<string, mixed>, returnButton: ?array<string, mixed>, moveOut: ?array<string, mixed>}
     */
    private function toolbox(OpusJobEntity $job, array $sorted, ?array $ordo, bool $here, Context $context): array
    {
        if ($here && $job->getKind() !== null) {
            $stations = $this->stationAccess->workStationIds($context);
            $station = ReplacementToolbox::current($job, $sorted)?->getStationId();

            return ReplacementToolbox::buttons($job, $sorted, $stations === null || ($station !== null && \in_array(strtolower($station), $stations, true)),
                $this->actorResolver->resolve($context)->german) + ['moveOut' => null];
        }

        return ['moveButton' => $ordo['moveButton'] ?? null, 'returnButton' => $ordo['returnButton'] ?? null, 'moveOut' => $ordo['moveOut'] ?? null];
    }

    /** 0.33: Seit dem letzten Druck des Laufzettels hat sich etwas geändert (Drucke vor 0.33 kennen ihren Stand nicht). */
    private function ticketOutdated(OpusJobEntity $job): bool
    {
        $printed = $job->getTicket()['version'] ?? null;

        return \is_string($printed) && $printed !== $this->current->ticketVersion($job);
    }

    /** 0.33: Kennwert des Laufzettels, beim Drucken gemerkt */
    public function ticketVersion(OpusJobEntity $job): string
    {
        return $this->current->ticketVersion($job);
    }

    /**
     * Suche (admin-job.schema.json#/$defs/searchResponse): Bestellnummer findet alle Jobs der Bestellung,
     * Jobnummer genau diesen, eine 32-stellige ID (QR-Code) den Job. Höchstens 25, laufende zuerst.
     * 0.14: Grundnummer („270001 - 1“, „270001-1“, „REKLA2_270001 - 1-3_a“) findet alle Jobs der Position, die genau
     * passende Jobnummer zuerst.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    public function search(string $term, Context $context): array
    {
        $term = trim(mb_substr($term, 0, 100));
        if (mb_strlen($term) < 2) {
            return ['items' => []];
        }

        if (Uuid::isValid($term)) {
            $ids = [strtolower($term)];
        } else {
            // Teilabfragen je Index (UNION) statt OR über mehrere Tabellen, das keinen Index nutzen kann
            $parts = [
                'SELECT id FROM ld_opus_job WHERE job_number = :term',
                'SELECT j.id FROM `order` o JOIN ld_opus_job j ON j.order_id = o.id AND j.order_version_id = o.version_id WHERE o.order_number = :term',
            ];
            $params = ['term' => $term];
            // 0.14: Grundnummer mit und ohne Leerzeichen, Präfix und Suffix übergangen → alle Jobs der Position
            $base = JobNumber::searchBase($term);
            if ($base !== null) {
                $parts[] = 'SELECT id FROM ld_opus_job WHERE base_number = :base';
                $parts[] = 'SELECT j.id FROM `order` o JOIN ld_opus_job j ON j.order_id = o.id AND j.order_version_id = o.version_id
                    JOIN order_line_item oli ON oli.id = j.order_line_item_id AND oli.version_id = j.order_line_item_version_id
                    WHERE o.order_number = :orderNumber AND oli.position = :position';
                $params += ['base' => JobNumber::base($base['orderNumber'], $base['position']), 'orderNumber' => $base['orderNumber'], 'position' => $base['position']];
            }
            if (!str_contains($term, '-')) {
                // Bestellnummer: auch Jobs ohne passende Bestellnummer (alte Schreibweise)
                $parts[] = 'SELECT id FROM ld_opus_job WHERE job_number LIKE :prefix';
                $params['prefix'] = addcslashes($term, '%_\\') . '-%';
            }
            $sql = 'SELECT LOWER(HEX(j.id)) FROM (' . implode(' UNION ', $parts) . ') m
                    JOIN ld_opus_job j ON j.id = m.id
                    JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id';
            // genau passende Jobnummer zuerst, dann laufende
            $sql .= ' ORDER BY j.job_number = :term DESC, FIELD(j.status, :order), j.created_at DESC LIMIT ' . self::SEARCH_LIMIT;
            $params['order'] = self::SEARCH_STATUS_ORDER;
            $ids = $this->connection->fetchFirstColumn($sql, $params, ['order' => ArrayParameterType::STRING]);
        }

        $jobs = $this->loadMany($ids, $context);
        $items = [];
        foreach ($ids as $id) {
            $job = $jobs->get($id);
            if ($job !== null) {
                $items[] = $this->brief($job, $context);
            }
        }

        return ['items' => \array_slice($items, 0, self::SEARCH_LIMIT)];
    }

    /**
     * Kurzform eines Jobs für Liste und Suche (admin-job.schema.json#/$defs/jobBrief).
     * o26-2: $ref = Zeile der Warteschlangen-Abfrage; Bestellung, Kunde und Position kommen dann von dort statt aus den
     * Assoziationen (loadForQueue lädt sie nicht).
     *
     * @param array<string, mixed>|null $ref
     *
     * @return array<string, mixed>
     */
    public function brief(OpusJobEntity $job, Context $context, ?array $ref = null): array
    {
        $current = StepFlow::current(StepFlow::sorted($job->getSteps() ?? []));

        return [
            'id' => $job->getId(),
            'jobNumber' => $job->getJobNumber(),
            'status' => $job->getStatus(),
            'order' => $this->formatOrder($job, $context, $ref),
            'customer' => $this->formatCustomer($job, $ref),
            'lineItem' => $this->formatLineItem($job, $this->actorResolver->resolve($context)->german, $ref),
            'dueDate' => OpusTime::date($job->getDueAt()),
            'urgency' => OpusTime::urgency($job->getDueAt()),
            'express' => $job->isExpress(),
            'priority' => $job->getPriority(),
            'currentStation' => $current?->getStation() ? $this->stationBrief($current->getStation()) : null,
            // 0.14
            ...JobNumber::fields($job->getBaseNumber(), $job->getKind(), $job->getCounter(), $job->getComplaintId()),
            // 0.14.1: Hinweiszeile und Warnung „von Ordo zurückgenommen, läuft schon“ für Warteschlange und Suche
            'replacementSummary' => self::replacement($job->getReplacement(), $job->getBaseNumber(), $this->actorResolver->resolve($context)->german)['summary'] ?? null,
            'cancelRequested' => ($job->getReplacement()['cancelRequested']['result'] ?? null) === 'warning',
        ];
    }

    /**
     * 0.14: job.replacement in Vertragsform; summary in der Sprache des Benutzers.
     *
     * @param array<string, mixed>|null $snapshot
     *
     * @return array<string, mixed>|null
     */
    public static function replacement(?array $snapshot, ?string $baseNumber, bool $german): ?array
    {
        if ($snapshot === null || !isset($snapshot['source'])) {
            return null;
        }
        $quantity = max(1, (int) ($snapshot['quantity'] ?? 1));
        $original = \is_array($snapshot['originalJob'] ?? null) ? $snapshot['originalJob'] : null;
        $complaint = \is_array($snapshot['complaint'] ?? null) ? $snapshot['complaint'] : null;
        $cancel = \is_array($snapshot['cancelRequested'] ?? null) ? $snapshot['cancelRequested'] : null;
        $for = $original['jobNumber'] ?? $baseNumber ?? '';
        $reason = (string) ($snapshot['reason'] ?? '');

        return [
            'source' => (string) $snapshot['source'],
            'reason' => $reason,
            'quantity' => $quantity,
            'originalJob' => $original !== null ? ['jobId' => (string) $original['jobId'], 'jobNumber' => (string) $original['jobNumber'], 'status' => (string) $original['status']] : null,
            'complaint' => $complaint !== null ? [
                'complaintId' => (string) $complaint['complaintId'],
                'complaintNumber' => $complaint['complaintNumber'] ?? null,
                'problemType' => $complaint['problemType'] ?? null,
            ] : null,
            'requestedAt' => (string) ($snapshot['requestedAt'] ?? ''),
            'requestedBy' => \is_array($snapshot['requestedBy'] ?? null) ? $snapshot['requestedBy'] : ['type' => 'system', 'name' => 'Automatik', 'userId' => null],
            'summary' => $german
                ? \sprintf('Ersatz für %s: %s, %d Stück', $for, $reason, $quantity)
                : \sprintf('Replacement for %s: %s, %d pcs', $for, $reason, $quantity),
            'cancelRequested' => $cancel !== null ? [
                'at' => (string) $cancel['at'],
                'reason' => $cancel['reason'] ?? null,
                'result' => (string) $cancel['result'],
                'warning' => $cancel['result'] === 'warning'
                    ? ($german
                        ? 'Ordo hat den Ersatz zurückgenommen' . (($cancel['reason'] ?? null) ? ' (' . $cancel['reason'] . ')' : '') . ' – der Arbeitsauftrag läuft schon, bitte klären'
                        : 'Ordo has withdrawn the replacement' . (($cancel['reason'] ?? null) ? ' (' . $cancel['reason'] . ')' : '') . ' – the work order is already running, please clarify')
                    : null,
            ] : null,
        ];
    }

    /**
     * 0.31: Darf der Aufrufer den Produktionsweg ändern (Stufe open_steps oder full)?
     */
    private function mayEditRoute(OpusJobEntity $job, Context $context, bool $german): bool
    {
        return $this->routeAccess !== null && RouteLevel::atLeast($this->routeAccess->access($job, $context, $german)['level'], RouteLevel::OPEN_STEPS);
    }

    /**
     * 0.31 (README §12 E): Ersatz mit Hinweis, ob der Weg des ursprünglichen Jobs von Hand geändert war und der Ersatz das
     * nicht übernimmt: Schritte, Reihenfolge, Anweisungen, Einstellungen ohne „vom Vorauftrag übernehmen“.
     *
     * @return array<string, mixed>|null
     */
    private function replacementWithRoute(OpusJobEntity $job, bool $german): ?array
    {
        $replacement = self::replacement($job->getReplacement(), $job->getBaseNumber(), $german);
        if ($replacement === null) {
            return null;
        }
        $changed = false;
        $originalId = $replacement['originalJob']['jobId'] ?? null;
        if (\is_string($originalId) && Uuid::isValid($originalId)) {
            $id = Uuid::fromHexToBytes($originalId);
            $changed = (bool) $this->connection->fetchOne(
                "SELECT EXISTS (SELECT 1 FROM ld_opus_job WHERE id = :id AND JSON_TYPE(instruction) = 'OBJECT')
                     OR EXISTS (SELECT 1 FROM ld_opus_log WHERE job_id = :id AND action = 'route.changed' AND JSON_EXTRACT(new_value, '$.steps[*].position') IS NOT NULL)",
                ['id' => $id],
            );
            $types = $this->types ?? $this->settingCatalog->types();
            foreach ($changed ? [] : $this->connection->fetchAllAssociative('SELECT settings, instruction, manual FROM ld_opus_job_step WHERE job_id = :id', ['id' => $id]) as $row) {
                $manual = \is_string($row['manual']) ? json_decode($row['manual'], true) : null;
                $byHand = array_filter(\is_string($row['settings']) ? (json_decode($row['settings'], true) ?: []) : [],
                    static fn ($s) => \is_array($s) && ($s['origin']['type'] ?? null) === 'manual' && !($types[$s['key'] ?? '']['repeat'] ?? false));
                if (($manual ?? []) !== [] || $byHand !== [] || (\is_string($row['instruction']) && $row['instruction'] !== 'null')) {
                    $changed = true;
                    break;
                }
            }
        }

        return $replacement + ['originalRouteChanged' => $changed];
    }

    /**
     * Mehrere Jobs auf einmal, wie load() aber ohne Protokoll (für Listen und gesammelte Prüflisten).
     *
     * @param list<string> $jobIds
     */
    public function loadMany(array $jobIds, Context $context): OpusJobCollection
    {
        if ($jobIds === []) {
            return new OpusJobCollection();
        }
        $criteria = new Criteria($jobIds);
        $criteria->addAssociation('steps.station');
        $criteria->addAssociation('steps.process');
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');

        /** @var OpusJobCollection $jobs */
        $jobs = $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->getEntities());

        return $jobs;
    }

    /**
     * o26-2: Jobs für die Warteschlange – nur Schritte mit Station und Prozess; Bestellung, Kunde und Position kommen
     * aus der Abfrage der Liste (brief() mit $ref).
     *
     * @param list<string> $jobIds
     */
    private function loadForQueue(array $jobIds, Context $context): OpusJobCollection
    {
        if ($jobIds === []) {
            return new OpusJobCollection();
        }
        $criteria = new Criteria($jobIds);
        $criteria->addAssociation('steps.station');
        $criteria->addAssociation('steps.process');

        /** @var OpusJobCollection $jobs */
        $jobs = $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->getEntities());

        return $jobs;
    }

    /**
     * o26-2: Felder für matches() aus einer Zeile der Warteschlangen-Abfrage (wie brief(), nur was der Filter liest).
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function filterBrief(array $row): array
    {
        $json = static fn (string $key): ?array => \is_string($row[$key] ?? null) && \is_array($v = json_decode($row[$key], true)) ? $v : null;
        // 0.32: gefiltert und gesucht wird nach dem Material, das jetzt gilt
        $material = $this->current->materialOf($json('material'), $json('settings') ?? [], $json('order_deviations') ?? []);

        return [
            'jobNumber' => (string) $row['job_number'],
            'order' => ['orderNumber' => (string) $row['order_number']],
            'customer' => self::customerFromRow($row),
            'lineItem' => ['label' => $row['label'] ?? $row['line_label'] ?? '', 'material' => self::keyLabel($material)],
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{name: string, company: ?string, customerNumber: ?string}
     */
    private static function customerFromRow(array $row): array
    {
        if ($row['customer_row'] === null) {
            return ['name' => '', 'company' => null, 'customerNumber' => null];
        }

        return [
            'name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'company' => $row['company'] ?: null,
            'customerNumber' => $row['customer_number'] ?: null,
        ];
    }

    /** DATETIME(3) aus der Datenbank (UTC) wie die DAL */
    private static function utc(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) && $value !== '' ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     * @param array<string, mixed>    $brief
     *
     * @return array<string, mixed>
     */
    private function queueItem(OpusJobStepEntity $step, array $sorted, int $index, bool $ready, array $brief, string $jobStatus, bool $offRoute, ?array $repeatOf = null, ?array $checklist = null): array
    {
        // woher: letzter erledigter Schritt davor; wohin: nächster offener Schritt danach
        $previous = null;
        for ($i = $index - 1; $i >= 0; --$i) {
            if ($sorted[$i]->getStatus() === StepStatus::DONE) {
                $previous = $sorted[$i];
                break;
            }
        }
        $next = StepFlow::next($sorted, $step->getId());

        return [
            'stepId' => $step->getId(),
            'status' => $step->getStatus(),
            'ready' => $ready,
            'job' => $brief,
            'waitingSince' => $ready ? OpusTime::dateTime($step->getReadyAt()) : null,
            'startedAt' => OpusTime::dateTime($step->getStartedAt()),
            'startedBy' => self::actor($step->getStartedByType(), $step->getStartedByName(), $step->getStartedById()),
            'finishedAt' => OpusTime::dateTime($step->getFinishedAt()),
            'finishedBy' => self::actor($step->getFinishedByType(), $step->getFinishedByName(), $step->getFinishedById()),
            'note' => $step->getNote(),
            'blockReason' => $step->getBlockReason(), // 0.2: Grund des Anhaltens (Datentausch, Problem melden)
            'blockReasonCode' => $step->getBlockReasonCode(),
            'blockedAt' => OpusTime::dateTime($step->getBlockedAt()),
            'previousStation' => $previous?->getStation() ? $this->stationBrief($previous->getStation()) : null,
            'nextStation' => $next?->getStation() ? $this->stationBrief($next->getStation()) : null,
            'allowedActions' => StepFlow::allowedActions($step, $ready, $jobStatus),
            'offRoute' => $offRoute, // 0.8
            'repeatOf' => $repeatOf, // 0.9: Kennzeichen „wie Best.-Nr. … Pos. …“
            'checklist' => $checklist, // 0.11: Kennzeichen „Prüfliste (n)“
        ];
    }

    /**
     * 0.9: Kennzeichen am Listeneintrag (queueItem.repeatOf) aus dem Schnappschuss am Job.
     *
     * @param array<string, mixed>|null $repeatOf
     *
     * @return array{orderNumber: ?string, position: ?int, reference: ?string, jobNumber: ?string, found: bool}|null
     */
    private static function repeatMark(?array $repeatOf): ?array
    {
        if ($repeatOf === null) {
            return null;
        }
        $position = isset($repeatOf['position']) ? (int) $repeatOf['position'] : null;

        return [
            'orderNumber' => $repeatOf['orderNumber'] ?? null,
            'position' => $position,
            'reference' => self::reference($repeatOf['orderNumber'] ?? null, $position), // 0.15
            'jobNumber' => $repeatOf['jobNumber'] ?? null,
            'found' => (bool) ($repeatOf['found'] ?? false),
        ];
    }

    /**
     * Filter der Liste: Suchbegriff in Job-/Bestellnummer, Kunde, Material, Positionstext; Material-Schlüssel.
     *
     * @param array<string, mixed> $brief
     * @param list<string>         $materials
     */
    private static function matches(array $brief, string $term, array $materials): bool
    {
        if ($materials !== [] && !\in_array($brief['lineItem']['material']['key'] ?? null, $materials, true)) {
            return false;
        }
        if ($term === '') {
            return true;
        }
        $haystack = mb_strtolower(implode(' ', array_filter([
            $brief['jobNumber'], $brief['order']['orderNumber'], $brief['customer']['name'], $brief['customer']['company'],
            $brief['customer']['customerNumber'], $brief['lineItem']['label'],
            $brief['lineItem']['material']['label'] ?? null, $brief['lineItem']['material']['key'] ?? null,
        ])));

        return str_contains($haystack, $term);
    }

    private static function parseDateTime(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Job-Akte (admin-job.schema.json).
     *
     * @return array<string, mixed>
     */
    public function job(string $jobId, Context $context): array
    {
        $job = $this->load($jobId, $context);
        if ($job === null) {
            throw OpusException::jobNotFound($jobId, $this->actorResolver->resolve($context)->german);
        }

        return $this->format($job, $context);
    }

    /**
     * Job mit allem, was die Akte braucht. Ohne Rechteprüfung auf Entity-Ebene (die macht der Controller).
     */
    public function load(string $jobId, Context $context): ?OpusJobEntity
    {
        if (!Uuid::isValid($jobId)) {
            return null;
        }
        $criteria = new Criteria([$jobId]);
        $criteria->addAssociation('steps.station');
        $criteria->addAssociation('steps.process');
        $criteria->addAssociation('order.orderCustomer');
        $criteria->addAssociation('orderLineItem');
        $criteria->getAssociation('steps')->addSorting(new FieldSorting('position'));
        // 0.16: Protokoll nicht mehr als Assoziation, sondern seitenweise (logPage)

        return $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->first());
    }

    /**
     * @return array<string, mixed>
     */
    public function format(OpusJobEntity $job, Context $context): array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $ready = StepFlow::readiness($sorted);
        $current = StepFlow::current($sorted);

        // 0.5: an fremden Stationen (Zuordnung) keine Arbeitsaktionen; die Zuordnung ist Datenlage, kein Recht
        $visible = $this->stationAccess->workStationIds($context);
        $german = $this->actorResolver->resolve($context)->german;
        $this->types = $this->settingCatalog->types();
        $this->current->reset();
        $this->briefs = $this->stationBriefs();
        $steps = [];
        foreach ($sorted as $index => $step) {
            $formatted = $this->formatStep($step, $index + 1, $ready[$step->getId()], $job->getStatus(), $german);
            // 0.11: Prüfliste mit Sollwerten aus dem Job (nach den Einstellungen, wie im Vertrag)
            $formatted = \array_slice($formatted, 0, 5, true) + ['checklist' => $this->checklistResolver->forStep($job, $step, $sorted, $german)] + $formatted;
            $formatted['configurationVersion'] = $this->current->version($job, $step);
            if ($visible !== null && $step->getStationId() !== null && !\in_array(strtolower($step->getStationId()), $visible, true)) {
                $formatted['allowedActions'] = array_values(array_diff($formatted['allowedActions'], self::STATION_WORK_ACTIONS));
            }
            $steps[] = $formatted;
        }
        $repeatOf = $this->repeatOf($job->getRepeatOf(), $steps, $german);
        $this->types = null;
        $this->briefs = null;

        // 0.16 (o26-3): nur die neuesten LOG_PAGE Einträge, ältere über GET job/{jobId}/log
        $logs = $this->logPage($job->getId(), null, self::LOG_PAGE);

        return [
            'id' => $job->getId(),
            'jobNumber' => $job->getJobNumber(),
            'status' => $job->getStatus(),
            'order' => $this->formatOrder($job, $context),
            'customer' => $this->formatCustomer($job),
            'lineItem' => $this->formatLineItem($job, $german),
            'dueDate' => OpusTime::date($job->getDueAt()),
            'urgency' => OpusTime::urgency($job->getDueAt()),
            'express' => $job->isExpress(),
            'priority' => $job->getPriority(),
            'currentStation' => $current?->getStation() ? $this->stationBrief($current->getStation()) : null,
            'currentStepId' => $current?->getId(),
            'createdAt' => OpusTime::dateTime($job->getCreatedAt()),
            'finishedAt' => OpusTime::dateTime($job->getFinishedAt()),
            'revision' => $job->getRevision(),
            'allowedActions' => [...StepFlow::jobActions($job->getStatus()), ...($this->mayEditRoute($job, $context, $german) ? ['editRoute'] : [])],
            // 0.31: Anweisung für alle Stationen; Abweichungen von der Bestellung
            'instruction' => $job->getInstruction(),
            'orderDeviation' => $job->getOrderDeviations() !== [],
            'orderDeviations' => $job->getOrderDeviations(),
            // 0.32: was gerade gilt (Bestellung und Änderungen im Weg)
            'configuration' => $this->current->rows($job, $german),
            // 0.31.1: Ordo-Position für „Verschieben“ und Kennzeichen „hierher verschoben“ (Ersatz-Aufträge: null)
            'ordoPositionId' => ($ordo = $current !== null ? ($this->ordoMoves([$job], $context)[$job->getOrderLineItemId() ?? ''] ?? null) : null)['positionId'] ?? null,
            'moveIn' => $ordo['moveIn'] ?? null,
            ...$this->toolbox($job, $sorted, $ordo, $current !== null, $context),
            'ticket' => ($ticket = self::ticket($job->getTicket())) !== null ? $ticket + ['outdated' => $this->ticketOutdated($job)] : null,
            // 0.8: verlässt den geplanten Weg (ab dem ersten Umleiten)
            'offRoute' => $job->getOffRoute(),
            // 0.9: Folgeauftrag (Schnappschuss beim Anlegen); null = kein Bezug
            'repeatOf' => $repeatOf,
            // 0.14: Nummernschema, Datenversion, Ersatz
            ...JobNumber::fields($job->getBaseNumber(), $job->getKind(), $job->getCounter(), $job->getComplaintId()),
            'version' => $job->getVersion(),
            'replacement' => $this->replacementWithRoute($job, $german),
            // 0.21: Sammelform (aktiv, sonst die zuletzt verlassene)
            'gang' => ($gangId = $this->gangReader?->gangIdForJob($job->getId())) !== null ? $this->gangReader->format($gangId, $context) : null,
            'steps' => $steps,
            'log' => $logs['items'],
            'logTotal' => $logs['total'],
            'logCursor' => $logs['nextCursor'],
        ];
    }

    /**
     * 0.10: orderSource in Vertragsform (Schnappschuss am Schritt, nur bekannte Felder).
     *
     * @param array<string, mixed> $source
     *
     * @return array{type: string, group: ?string, groupLabel: ?string, key: string, label: ?string}
     */
    private static function orderSource(array $source): array
    {
        $text = static fn (mixed $v) => \is_string($v) ? $v : null;

        return [
            'type' => ($source['type'] ?? null) === 'material' ? 'material' : 'option',
            'group' => $text($source['group'] ?? null),
            'groupLabel' => $text($source['groupLabel'] ?? null),
            'key' => (string) ($source['key'] ?? ''),
            'label' => $text($source['label'] ?? null),
        ];
    }

    /**
     * 0.7: Einstellungen am Schritt lesbar (admin-setting.schema.json#/$defs/stepSetting).
     *
     * @param list<mixed> $settings gespeichert: [{key, value, origin}]
     *
     * @return list<array<string, mixed>>
     */
    public function stepSettings(array $settings, bool $german): array
    {
        $types = $this->types ?? $this->settingCatalog->types();
        $result = [];
        foreach ($settings as $s) {
            if (!\is_array($s) || !\is_string($s['key'] ?? null) || !\array_key_exists('value', $s)) {
                continue;
            }
            $type = $types[$s['key']] ?? null;
            $origin = \is_array($s['origin'] ?? null) ? $s['origin'] : [];
            $result[] = [
                'key' => $s['key'],
                'label' => SettingCatalog::label($type, $s['key'], $german),
                'value' => $s['value'],
                'valueLabel' => SettingCatalog::valueLabel($type, $s['value'], $german),
                'origin' => [
                    'type' => \in_array($origin['type'] ?? null, ['rule', 'default', 'manual', 'repeat'], true) ? $origin['type'] : 'rule',
                    'ruleId' => $origin['ruleId'] ?? null,
                    'ruleName' => $origin['ruleName'] ?? null,
                ] + (isset($origin['draft']) ? ['draft' => (bool) $origin['draft']] : [])
                  + (($origin['type'] ?? null) === 'repeat' ? ['repeatJobNumber' => \is_string($origin['repeatJobNumber'] ?? null) ? $origin['repeatJobNumber'] : null] : [])
                  + ((($origin['type'] ?? 'rule') === 'rule') && \is_array($origin['orderSource'] ?? null) ? ['orderSource' => self::orderSource($origin['orderSource'])] : [])
                  // 0.31: wer den Wert von Hand gesetzt hat
                  + (($origin['type'] ?? null) === 'manual' ? ['by' => \is_array($origin['by'] ?? null) ? $origin['by'] : null, 'at' => $origin['at'] ?? null] : []),
                'deviation' => \is_array($s['deviation'] ?? null) ? [
                    'ordered' => $s['deviation']['ordered'] ?? null,
                    'orderedLabel' => (string) ($s['deviation']['orderedLabel'][$german ? 'de-DE' : 'en-GB'] ?? ''),
                ] : null,
            ];
        }

        return $result;
    }

    /**
     * 0.7: Maschinenwahl (admin-process.schema.json#/$defs/machineChoice); gespeichert mit Stations-ID und Namen als
     * Schnappschuss, gezeigt mit dem aktuellen Stand der Station (gelöscht → Schnappschuss).
     *
     * @param array<string, mixed>|null $machine
     *
     * @return array<string, mixed>|null
     */
    public function machine(?array $machine, bool $german = true): ?array
    {
        if ($machine === null || !\is_string($machine['reason'] ?? null)) {
            return null;
        }
        $briefs = $this->briefs ?? $this->stationBriefs();
        $candidates = [];
        foreach (\is_array($machine['candidates'] ?? null) ? $machine['candidates'] : [] as $c) {
            if (!\is_array($c) || !\is_string($c['stationId'] ?? null)) {
                continue;
            }
            $candidates[] = [
                'station' => $briefs[$c['stationId']] ?? ['id' => $c['stationId'], 'name' => (string) ($c['name'] ?? ''), 'shortName' => (string) ($c['shortName'] ?? ''), 'color' => null, 'icon' => null],
                'result' => (string) ($c['result'] ?? 'candidate'),
                'settingKey' => $c['settingKey'] ?? null,
                'ruleId' => $c['ruleId'] ?? null,
                'ruleName' => $c['ruleName'] ?? null,
            ];
        }

        // 0.7.1: infoText hält beide Sprachen; Schnappschüsse von vor 0.7.1 haben nur den deutschen Text in info
        $text = \is_array($machine['infoText'] ?? null) ? $machine['infoText'] : [];
        $info = $text[$german ? 'de-DE' : 'en-GB'] ?? (\is_string($machine['info'] ?? null) ? $machine['info'] : null);

        return ['reason' => $machine['reason'], 'candidates' => $candidates, 'info' => \is_string($info) ? $info : null];
    }

    /**
     * 0.9: job.repeatOf in Vertragsform (admin-job.schema.json#/$defs/repeatOf): Namen und Texte in der Sprache des
     * Benutzers, Stationen mit aktuellem Stand (gelöscht → Name aus dem Schnappschuss).
     *
     * @param array<string, mixed>|null  $snapshot Spalte repeat_of
     * @param list<array<string, mixed>> $steps    formatierte Schritte des neuen Jobs
     *
     * @return array<string, mixed>|null
     */
    private function repeatOf(?array $snapshot, array $steps, bool $german): ?array
    {
        if ($snapshot === null) {
            return null;
        }
        $types = $this->types ?? $this->settingCatalog->types();
        $briefs = $this->briefs ?? $this->stationBriefs();
        $processes = array_column($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, name_en FROM ld_opus_process'), null, 'id');
        $processLabel = static fn (string $pid) => isset($processes[$pid]) ? RoutingEngine::processLabel($processes[$pid], $german) : '';

        $settings = [];
        foreach (\is_array($snapshot['settings'] ?? null) ? $snapshot['settings'] : [] as $s) {
            $type = $types[$s['key']] ?? null;
            $settings[] = [
                'processId' => (string) $s['processId'],
                'processLabel' => $processLabel((string) $s['processId']),
                'key' => (string) $s['key'],
                'label' => SettingCatalog::label($type, (string) $s['key'], $german),
                'value' => $s['value'],
                'valueLabel' => SettingCatalog::valueLabel($type, $s['value'], $german),
                'result' => (string) $s['result'],
            ];
        }
        $machines = [];
        foreach (\is_array($snapshot['machines'] ?? null) ? $snapshot['machines'] : [] as $m) {
            $machines[] = [
                'processId' => (string) $m['processId'],
                'processLabel' => $processLabel((string) $m['processId']),
                'station' => $briefs[$m['stationId']] ?? ['id' => (string) $m['stationId'], 'name' => (string) ($m['stationName'] ?? ''), 'shortName' => '', 'color' => null, 'icon' => null],
                'result' => (string) $m['result'],
            ];
        }

        $result = [
            'lineItemId' => (string) $snapshot['lineItemId'],
            'orderNumber' => $snapshot['orderNumber'] ?? null,
            'position' => isset($snapshot['position']) ? (int) $snapshot['position'] : null,
            'reference' => self::reference($snapshot['orderNumber'] ?? null, isset($snapshot['position']) ? (int) $snapshot['position'] : null), // 0.15
            'source' => ($snapshot['source'] ?? null) === 'reorder' ? 'reorder' : 'configurator',
            'filesReused' => (bool) ($snapshot['filesReused'] ?? false),
            'found' => (bool) ($snapshot['found'] ?? false),
            'jobId' => $snapshot['jobId'] ?? null,
            'jobNumber' => $snapshot['jobNumber'] ?? null,
            'jobStatus' => $snapshot['jobStatus'] ?? null,
            'lineItemLabel' => $snapshot['lineItemLabel'] ?? null,
            'settings' => $settings,
            'machines' => $machines,
            'files' => array_values(array_map(static fn (array $f) => [
                'name' => (string) ($f['name'] ?? ''),
                'versionNumber' => isset($f['versionNumber']) ? (int) $f['versionNumber'] : null,
                'pageCount' => isset($f['pageCount']) ? (int) $f['pageCount'] : null,
            ], array_filter(\is_array($snapshot['files'] ?? null) ? $snapshot['files'] : [], 'is_array'))),
        ];
        $result['info'] = self::repeatInfo($result, $steps, $german);

        return $result;
    }

    /**
     * 0.15: Bezug „<Best.-Nr.> - <Pos.>“ wie im Konfigurator, z. B. „10042 - 1“; null ohne Bestellnummer oder Position.
     */
    public static function reference(?string $orderNumber, ?int $position): ?string
    {
        return $orderNumber !== null && $orderNumber !== '' && $position !== null && $position > 0 ? JobNumber::base($orderNumber, $position) : null;
    }

    /**
     * Bezug für Sätze (info, Protokoll, Laufzettel): ab 0.15 „10042 - 1“, ohne Position wie bisher „Best.-Nr. 10042“.
     *
     * @param array<string, mixed> $repeatOf mit orderNumber, position
     */
    public static function repeatReference(array $repeatOf, bool $german): string
    {
        $position = isset($repeatOf['position']) ? (int) $repeatOf['position'] : null;

        return self::reference($repeatOf['orderNumber'] ?? null, $position)
            ?? ($german ? 'Best.-Nr. ' : 'order no. ') . ($repeatOf['orderNumber'] ?? '?') . ($position !== null ? ($german ? ' Pos. ' : ' item ') . $position : '');
    }

    /**
     * 0.9: Satz zu repeatOf, z. B. „Wie 10042 - 1 (Job 10042 - 1): Druckmodus und RIP-Vorlage übernommen,
     * Mimaki D wieder gewählt.“
     *
     * @param array<string, mixed>       $repeatOf
     * @param list<array<string, mixed>> $steps
     */
    public static function repeatInfo(array $repeatOf, array $steps, bool $german): string
    {
        $reference = self::repeatReference($repeatOf, $german);
        if (!$repeatOf['found']) {
            return $german
                ? 'Vorauftrag ' . $reference . ' nicht intern gefertigt – normales Routing.'
                : 'Previous ' . $reference . ' not produced in-house – normal routing.';
        }
        $list = static function (array $items) use ($german): string {
            $last = array_pop($items);

            return $items === [] ? (string) $last : implode(', ', $items) . ($german ? ' und ' : ' and ') . $last;
        };
        $labels = [];
        foreach ($repeatOf['settings'] as $s) {
            if ($s['result'] === 'applied') {
                $labels[$s['key']] ??= (string) $s['label'];
            }
        }
        $text = ($german ? 'Wie ' : 'As ') . $reference . ' (' . ($german ? 'Arbeitsauftrag ' : 'work order ') . $repeatOf['jobNumber'] . '): '
            . ($labels === [] ? ($german ? 'keine Einstellung übernommen' : 'no setting taken over') : $list(array_values($labels)) . ($german ? ' übernommen' : ' taken over'));
        foreach ($repeatOf['machines'] as $m) {
            $name = (string) $m['station']['name'];
            if ($m['result'] === 'chosen') {
                $text .= ', ' . $name . ($german ? ' wieder gewählt' : ' chosen again');
                continue;
            }
            $now = null;
            foreach ($steps as $step) {
                if (($step['process']['id'] ?? null) === $m['processId'] && $step['status'] !== 'skipped') {
                    $now = $step['station']['name'] ?? ($german ? 'ohne Maschine' : 'no machine');
                    break;
                }
            }
            $why = match ($m['result']) {
                'inactive' => $german ? 'ist inaktiv' : 'is inactive',
                'deleted' => $german ? 'ist gelöscht' : 'was deleted',
                'other_process' => $german ? 'gehört jetzt zu einem anderen Arbeitsgang' : 'now belongs to another operation',
                'capability' => $german ? 'kann die Einstellungen nicht' : 'cannot do the settings',
                'excluded' => $german ? 'per Regel ausgeschlossen' : 'excluded by a rule',
                default => $german ? 'per Regel festgelegt' : 'set by a rule',
            };
            $text .= '; ' . $name . ' ' . $why . ($german ? ', Maschine nach den Regeln' : ', machine by the rules') . ($now !== null ? ' (' . $now . ')' : '');
        }

        return $text . '.';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function stationBriefs(): array
    {
        return array_column(array_map(static fn (array $r) => [
            'id' => $r['id'], 'name' => (string) $r['name'], 'shortName' => (string) $r['short_name'],
            'color' => StationReader::color($r['color']), 'icon' => StationReader::icon($r['icon']),
        ], $this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, short_name, color, icon FROM ld_opus_station')), null, 'id');
    }

    /**
     * @return array{id: string, name: string, shortName: string, color: ?string, icon: ?string}
     */
    public function stationBrief(OpusStationEntity $station): array
    {
        return [
            'id' => $station->getId(),
            'name' => $station->getName(),
            'shortName' => $station->getShortName(),
            'color' => StationReader::color($station->getColor()),
            'icon' => StationReader::icon($station->getIcon()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStep(OpusJobStepEntity $step, int $position, bool $ready, string $jobStatus, bool $german = true): array
    {
        $station = $step->getStation();
        $process = $step->getProcess();

        return [
            'id' => $step->getId(),
            'position' => $position,
            // 0.7: null = Schritt ohne Maschine („Bitte in RIP wählen“)
            'station' => $step->getStationId() === null ? null : ($station ? $this->stationBrief($station) : ['id' => $step->getStationId(), 'name' => '', 'shortName' => '', 'color' => null, 'icon' => null]),
            'process' => $process !== null ? ['id' => $process->getId(), 'label' => $process->label($german)] : null,
            'settings' => $this->stepSettings($step->getSettings(), $german),
            'machine' => $this->machine($step->getMachine(), $german),
            'status' => $step->getStatus(),
            'ready' => $ready,
            'origin' => [
                'type' => $step->getOriginType(),
                'ruleId' => $step->getOriginRuleId(),
                'ruleName' => $step->getOriginRuleName(),
            ] + ($step->getOriginType() === StepOrigin::REROUTE ? ['fromStepId' => $step->getOriginFromStepId(), 'followUp' => (bool) $step->getOriginFollowUp()] : []),
            'waitingSince' => $ready ? OpusTime::dateTime($step->getReadyAt()) : null,
            'startedAt' => OpusTime::dateTime($step->getStartedAt()),
            'startedBy' => self::actor($step->getStartedByType(), $step->getStartedByName(), $step->getStartedById()),
            'finishedAt' => OpusTime::dateTime($step->getFinishedAt()),
            'finishedBy' => self::actor($step->getFinishedByType(), $step->getFinishedByName(), $step->getFinishedById()),
            'note' => $step->getNote(),
            'instruction' => $step->getInstruction(), // 0.31
            'blockReason' => $step->getBlockReason(),
            'blockReasonCode' => $step->getBlockReasonCode(),
            'blockedAt' => OpusTime::dateTime($step->getBlockedAt()),
            'blockedBy' => self::actor($step->getBlockedByType(), $step->getBlockedByName(), $step->getBlockedById()),
            'skipReason' => $step->getSkipReason(),
            // 0.8: von hier umgeleitet (wohin, Grund, wer, wann)
            'reroute' => $step->getReroute(),
            'allowedActions' => StepFlow::allowedActions($step, $ready, $jobStatus),
        ];
    }

    /** 0.16: gibt es den Job (ohne ihn zu laden)? */
    /** 0.18: Job eines Schritts (GET step/{stepId}) */
    public function jobIdOfStep(string $stepId): ?string
    {
        if (!Uuid::isValid($stepId)) {
            return null;
        }
        $jobId = $this->connection->fetchOne('SELECT LOWER(HEX(job_id)) FROM ld_opus_job_step WHERE id = :id', ['id' => Uuid::fromHexToBytes($stepId)]);

        return \is_string($jobId) ? $jobId : null;
    }

    public function exists(string $jobId): bool
    {
        return Uuid::isValid($jobId)
            && $this->connection->fetchOne('SELECT 1 FROM ld_opus_job WHERE id = :id', ['id' => Uuid::fromHexToBytes($jobId)]) !== false;
    }

    /**
     * 0.16 (admin-job.schema.json#/$defs/logPage): Protokoll eines Jobs seitenweise, neueste zuerst (Zeitpunkt, dann ID
     * absteigend). $cursor zeigt auf den letzten schon geladenen Eintrag (Keyset), deshalb verschieben neue Einträge nichts.
     * Ungültige oder fremde Marke → 400 FRAMEWORK__INVALID_REQUEST_PARAMETER.
     *
     * @return array{items: list<array<string, mixed>>, nextCursor: ?string, total: int}
     */
    public function logPage(string $jobId, ?string $cursor, int $limit = self::LOG_PAGE): array
    {
        $limit = max(1, min(self::LOG_PAGE_MAX, $limit));
        $params = ['job' => Uuid::fromHexToBytes($jobId), 'limit' => $limit + 1];
        $after = '';
        if ($cursor !== null) {
            [$at, $id] = self::decodeLogCursor($jobId, $cursor);
            $after = ' AND (created_at < :at OR (created_at = :at AND id < :id))';
            $params += ['at' => $at, 'id' => Uuid::fromHexToBytes($id)];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(job_step_id)) AS job_step_id, station_name, action, old_value, new_value,
                    reason, actor_type, LOWER(HEX(user_id)) AS user_id, actor_name, created_at
             FROM ld_opus_log WHERE job_id = :job' . $after . '
             ORDER BY created_at DESC, id DESC LIMIT :limit',
            $params,
            ['limit' => \Doctrine\DBAL\ParameterType::INTEGER],
        );
        $more = \count($rows) > $limit;
        $rows = \array_slice($rows, 0, $limit);
        $last = $rows === [] ? null : $rows[\count($rows) - 1];

        return [
            'items' => array_map(self::formatLogRow(...), $rows),
            'nextCursor' => $more && $last !== null ? self::encodeLogCursor($jobId, (string) $last['created_at'], (string) $last['id']) : null,
            'total' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ld_opus_log WHERE job_id = :job', ['job' => $params['job']]),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function formatLogRow(array $row): array
    {
        $json = static function (mixed $v): ?array {
            $d = \is_string($v) ? json_decode($v, true) : null;

            return \is_array($d) && $d !== [] ? $d : null;
        };

        return [
            'action' => (string) $row['action'],
            'stepId' => $row['job_step_id'] ?: null,
            'stationName' => $row['station_name'],
            'actor' => self::actor($row['actor_type'], $row['actor_name'], $row['user_id'] ?: null) ?? Actor::system()->toArray(),
            'oldValue' => $json($row['old_value']),
            'newValue' => $json($row['new_value']),
            'reason' => $row['reason'],
            'createdAt' => OpusTime::dateTime(new \DateTimeImmutable((string) $row['created_at'], new \DateTimeZone('UTC'))),
        ];
    }

    /** Marke: Job (16 Byte) + Zeitpunkt als Ziffern JJJJMMTThhmmssmmm (8 Byte) + Eintrag (16 Byte), base64url */
    private static function encodeLogCursor(string $jobId, string $createdAt, string $id): string
    {
        $digits = (int) preg_replace('/\D/', '', substr($createdAt, 0, 23));

        return rtrim(strtr(base64_encode(hex2bin($jobId) . pack('J', $digits) . hex2bin($id)), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string} created_at (Y-m-d H:i:s.v) und Eintrags-ID
     */
    private static function decodeLogCursor(string $jobId, string $cursor): array
    {
        $raw = preg_match('/^[A-Za-z0-9_-]{1,100}$/', $cursor) === 1 ? base64_decode(strtr($cursor, '-_', '+/'), true) : false;
        if (!\is_string($raw) || \strlen($raw) !== 40 || bin2hex(substr($raw, 0, 16)) !== $jobId) {
            throw RoutingException::invalidRequestParameter('cursor');
        }
        $digits = (string) unpack('J', substr($raw, 16, 8))[1];
        if (preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})(\d{3})$/', $digits, $m) !== 1) {
            throw RoutingException::invalidRequestParameter('cursor');
        }

        return [\sprintf('%s-%s-%s %s:%s:%s.%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6], $m[7]), bin2hex(substr($raw, 24, 16))];
    }

    /**
     * Zuletzt erzeugter Laufzettel in Vertragsform (0.3, job.ticket); ältere Einträge ohne Ersteller bleiben lesbar.
     *
     * @param array<string, mixed>|null $ticket
     *
     * @return array<string, mixed>|null
     */
    private static function ticket(?array $ticket): ?array
    {
        if ($ticket === null || !\is_string($ticket['documentId'] ?? null)) {
            return null;
        }
        $sheet = \is_array($ticket['jobSheet'] ?? null) ? $ticket['jobSheet'] : null;

        return [
            'documentId' => $ticket['documentId'],
            'documentNumber' => isset($ticket['documentNumber']) ? (string) $ticket['documentNumber'] : null,
            'deepLinkCode' => (string) ($ticket['deepLinkCode'] ?? ''),
            'createdAt' => (string) ($ticket['createdAt'] ?? $ticket['printedAt'] ?? ''),
            'createdBy' => \is_array($ticket['createdBy'] ?? null) ? $ticket['createdBy'] : null,
            'qr' => (bool) ($ticket['qr'] ?? false),
            'jobSheet' => $sheet !== null ? [
                'documentId' => (string) $sheet['documentId'],
                'documentNumber' => isset($sheet['documentNumber']) ? (string) $sheet['documentNumber'] : null,
                'deepLinkCode' => (string) ($sheet['deepLinkCode'] ?? ''),
                'fileName' => (string) ($sheet['fileName'] ?? ''),
            ] : null,
        ];
    }

    /**
     * @return array{type: string, name: string, userId: ?string}|null
     */
    private static function actor(?string $type, ?string $name, ?string $userId): ?array
    {
        if ($type === null) {
            return null;
        }

        return ['type' => $type, 'name' => $name ?? '', 'userId' => $userId];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOrder(OpusJobEntity $job, Context $context, ?array $ref = null): array
    {
        $order = $ref === null ? $job->getOrder() : null;
        $source = $context->getSource();
        $mayOpenOrder = !$source instanceof AdminApiSource || $source->isAllowed('order:read');

        return [
            'id' => $job->getOrderId(),
            'orderNumber' => $ref !== null ? (string) $ref['order_number'] : (string) $order?->getOrderNumber(),
            'orderDate' => OpusTime::dateTime($ref !== null ? self::utc($ref['order_date_time']) : $order?->getOrderDateTime()) ?? OpusTime::dateTime($job->getCreatedAt()),
            'adminUrl' => $mayOpenOrder ? '#/sw/order/detail/' . $job->getOrderId() : null,
        ];
    }

    /**
     * @return array{name: string, company: ?string, customerNumber: ?string}
     */
    private function formatCustomer(OpusJobEntity $job, ?array $ref = null): array
    {
        if ($ref !== null) {
            return self::customerFromRow($ref);
        }
        $customer = $job->getOrder()?->getOrderCustomer();

        return [
            'name' => $customer ? trim($customer->getFirstName() . ' ' . $customer->getLastName()) : '',
            'company' => $customer?->getCompany() ?: null,
            'customerNumber' => $customer?->getCustomerNumber() ?: null,
        ];
    }

    /**
     * Konfiguration aus dem Schnappschuss am Job (Form wie im Vertrag: calculation, material, format, motifs, options).
     *
     * @return array<string, mixed>
     */
    private function formatLineItem(OpusJobEntity $job, bool $german = true, ?array $ref = null): array
    {
        $lineItem = $ref === null ? $job->getOrderLineItem() : null;
        $config = $job->getConfiguration() ?? [];
        // o26-2: in der Warteschlange kommen Pos., Text und Menge der Position aus der Abfrage ($ref)
        $position = $ref !== null ? ($ref['line_position'] !== null ? (int) $ref['line_position'] : null) : $lineItem?->getPosition();
        $lineLabel = $ref !== null ? $ref['line_label'] : $lineItem?->getLabel();
        $lineQuantity = $ref !== null ? ($ref['line_quantity'] !== null ? (int) $ref['line_quantity'] : null) : $lineItem?->getQuantity();

        return [
            'id' => $job->getOrderLineItemId(),
            'position' => $position ?: null,
            'label' => $job->getLabel() ?? $lineLabel ?? '',
            'quantity' => max(1, $job->getQuantity() ?? $lineQuantity ?? 1),
            'calculation' => self::keyLabel($config['calculation'] ?? null),
            'material' => self::keyLabel($config['material'] ?? null),
            'format' => isset($config['format']['widthMm'], $config['format']['heightMm'])
                ? ['widthMm' => $config['format']['widthMm'], 'heightMm' => $config['format']['heightMm']]
                : null,
            'motifs' => isset($config['motifs']) && (int) $config['motifs'] >= 1 ? (int) $config['motifs'] : null,
            'print' => $print = PrintSpec::fromConfiguration($config), // 0.15
            'printLabel' => PrintSpec::label($print, $german),
            'options' => array_values(array_map(
                static fn (array $o) => [
                    'group' => (string) ($o['group'] ?? ''),
                    'value' => (string) ($o['value'] ?? ''),
                    'groupLabel' => (string) ($o['groupLabel'] ?? $o['group'] ?? ''),
                    'valueLabel' => (string) ($o['valueLabel'] ?? $o['value'] ?? ''),
                ],
                array_filter($config['options'] ?? [], 'is_array'),
            )),
        ];
    }

    /**
     * @return array{key: string, label: string}|null
     */
    private static function keyLabel(mixed $value): ?array
    {
        if (!\is_array($value) || !isset($value['key'])) {
            return null;
        }

        return ['key' => (string) $value['key'], 'label' => (string) ($value['label'] ?? $value['key'])];
    }
}
