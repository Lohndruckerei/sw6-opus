<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Gang;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\OpusTime;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepFlow;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * 0.21 (README „Sammelformen“, E7): Sammelform bilden, erweitern, lösen, auflösen, gemeinsam starten und fertig melden.
 * Jeder Job bleibt ein eigener Job: Statuswechsel laufen über StepService (Protokoll und Ereignisse je Job), die
 * Sammelform ist nur die Gruppe. Gemeinsame Aktionen laufen in einer Transaktion; Ereignisse nach dem Commit.
 * 0.25: Jobs aus mehreren Bestellungen erlaubt (Leitbestellung = Bestellung des ersten Jobs, Nummer SF[n]_<Nr>+),
 * Termin-Warnung statt Verbot.
 */
class GangService
{
    public const MAX_JOBS = 20;
    private const TEXT_LENGTH = 1000;

    public function __construct(
        private readonly Connection $connection,
        private readonly GangReader $reader,
        private readonly StepService $stepService,
        private readonly StepEventBuilder $eventBuilder,
        private readonly ActorResolver $actorResolver,
        private readonly StationAccess $stationAccess,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    // ---------------------------------------------------------------- lesen

    /**
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function read(string $gangId, Context $context, array $warnings = []): array
    {
        $gang = $this->reader->format($gangId, $context);
        if ($gang === null) {
            throw OpusException::gangNotFound($gangId, $this->actorResolver->resolve($context)->german);
        }

        return ['gang' => $gang, 'warnings' => $warnings];
    }

    /**
     * Vorschläge an einer Maschine (admin-gang.schema.json#/$defs/candidates).
     *
     * @return array<string, mixed>
     */
    public function candidates(string $stationId, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $station = $this->station($stationId, $german);
        $this->stationAccess->assertStation($stationId, $context, $german);
        // 0.26: an einer Station ohne Sammelformen keine Vorschläge (leer statt Fehler, ältere Oberflächen scheitern nicht)
        if (!$station->hasGangs()) {
            return ['station' => GangReader::stationBrief($station), 'suggestions' => [], 'openGangs' => [], 'single' => []];
        }

        // Jobs, deren erster offener Schritt (nach Position) an dieser Maschine wartet; genau prüft eligible()
        $jobIds = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(s.job_id)) FROM ld_opus_job_step s INNER JOIN ld_opus_job j ON j.id = s.job_id
             WHERE s.station_id = :station AND s.status = :waiting AND j.status IN (:open)
               AND NOT EXISTS (SELECT 1 FROM ld_opus_gang_job m WHERE m.open_job_id = j.id)
             LIMIT 500',
            ['station' => Uuid::fromHexToBytes($stationId), 'waiting' => StepStatus::WAITING, 'open' => [JobStatus::WAITING, JobStatus::IN_PROGRESS]],
            ['open' => ArrayParameterType::STRING],
        );
        $jobs = $this->reader->loadJobs($jobIds, $context);
        $this->reader->resetConfiguration();
        // im Weg eingetragenes Material trägt keine ID: gleicher Name wie ein bestelltes → gleiche Gruppe
        $known = [];
        foreach ($jobs as $job) {
            $sheet = $this->reader->sheet($job);
            if ($sheet['match'] !== null && !str_starts_with($sheet['match'], 'text:')) {
                $known[mb_strtolower(trim($sheet['material']['label'] ?? ''))] ??= $sheet['match'];
            }
        }
        $groups = [];
        foreach ($jobs as $job) {
            $step = $this->eligibleStep($job, $stationId);
            if ($step === null) {
                continue;
            }
            ['material' => $material, 'match' => $match, 'laminate' => $laminate] = $this->reader->sheet($job);
            if ($match !== null && str_starts_with($match, 'text:')) {
                $match = $known[mb_strtolower(trim($material['label'] ?? ''))] ?? $match;
            }
            // Testtag 15.12. (A6): auch gleiche Weiterverarbeitung (Prozesse hinter diesem Schritt), sonst trennt sich der Bogen gleich wieder
            $finishing = GangReader::finishing($job, $german);
            // 0.25: über Bestellungen hinweg, Schlüssel Material|Laminat|Weiterverarbeitung
            // 0.27: Weiterverarbeitung nur noch Hinweis (trennt sich z. B. beim Schneiden), nicht mehr im Schlüssel
            $key = ($match ?? '') . '|' . ($laminate['key'] ?? '');
            $groups[$key] ??= ['material' => $material, 'match' => $match, 'laminate' => $laminate, 'jobs' => [], 'entities' => []];
            $groups[$key]['entities'][$job->getId()] = $job;
            $groups[$key]['jobs'][] = [
                'jobId' => $job->getId(),
                'jobNumber' => $job->getJobNumber(),
                'stepId' => $step->getId(),
                'lineItem' => GangReader::lineItem($job),
                'material' => $material,
                'laminate' => $laminate,
                'areaSqm' => GangReader::area($job),
                'dueDate' => OpusTime::date($job->getDueAt()),
                '_due' => $job->getDueAt()?->getTimestamp(),
            ];
        }
        // 0.25: in der Gruppe nach Fälligkeit (ohne Termin zuletzt), dann Jobnummer
        foreach ($groups as &$group) {
            usort($group['jobs'], static fn (array $a, array $b) => [$a['_due'] === null, $a['_due'] ?? 0] <=> [$b['_due'] === null, $b['_due'] ?? 0]
                ?: strnatcmp($a['jobNumber'], $b['jobNumber']));
            $group['jobs'] = array_map(static function (array $j): array {
                unset($j['_due']);

                return $j;
            }, $group['jobs']);
        }
        unset($group);

        // offene Sammelformen, die an dieser Maschine stehen (oder hier gebildet wurden)
        $openGangs = [];
        $gangRows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(g.id)) AS id, LOWER(HEX(g.order_id)) AS order_id, g.material_match, g.material_label, g.laminate_key FROM ld_opus_gang g WHERE g.status = :open
               AND (g.station_id = :station OR EXISTS (SELECT 1 FROM ld_opus_gang_job m INNER JOIN ld_opus_job_step s ON s.job_id = m.job_id
                    WHERE m.gang_id = g.id AND m.left_at IS NULL AND s.station_id = :station AND s.status IN (:active)))',
            ['open' => GangReader::OPEN, 'station' => Uuid::fromHexToBytes($stationId), 'active' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED]],
            ['active' => ArrayParameterType::STRING],
        );
        foreach ($gangRows as $g) {
            $addable = [];
            foreach ($groups as $group) {
                if (!GangReader::sameMaterial($group['match'] ?? null, $group['material']['label'] ?? null, $g['material_match'], $g['material_label']) || !self::sameValue($group['laminate']['key'] ?? null, $g['laminate_key'])) {
                    continue;
                }
                foreach ($group['jobs'] as $j) {
                    $addable[] = $j['jobId'];
                }
            }
            $formatted = $this->reader->format($g['id'], $context);
            if ($formatted === null) {
                continue;
            }
            $active = $this->reader->activeForJobs(array_column(array_filter($formatted['members'], static fn ($m) => $m['leftAt'] === null), 'jobId'));
            $first = reset($active);
            $openGangs[] = [
                'gang' => $first !== false ? $this->reader->queueGang($first, $stationId, $context) : [
                    'id' => $formatted['id'], 'number' => $formatted['number'], 'status' => $formatted['status'], 'revision' => $formatted['revision'],
                    'jobCount' => 1, 'here' => 0, 'share' => 1.0, 'allowedActions' => [],
                ],
                'order' => $formatted['order'],
                ...(isset($formatted['orders']) ? ['orders' => $formatted['orders']] : []),
                'material' => $formatted['material'],
                'laminate' => $formatted['laminate'],
                'addableJobIds' => $addable,
            ];
        }

        $suggestions = [];
        $single = [];
        foreach ($groups as $key => $group) {
            if (\count($group['jobs']) < 2) {
                $single = [...$single, ...$group['jobs']];
                continue;
            }
            $areas = array_column($group['jobs'], 'areaSqm');
            $jobsOut = \array_slice($group['jobs'], 0, self::MAX_JOBS);
            // 0.25: Leitbestellung = Bestellung des ersten Jobs der Gruppe
            $lead = $group['entities'][$jobsOut[0]['jobId']];
            $suggestions[] = [
                'key' => $key,
                'order' => ['id' => $lead->getOrderId(), 'orderNumber' => $this->reader->orderNumber($lead->getOrderId(), $lead->getOrderVersionId())],
                'orders' => $this->reader->orders($lead->getOrderId(), array_map(static fn (array $j) => $group['entities'][$j['jobId']], $jobsOut)),
                'material' => $group['material'],
                'laminate' => $group['laminate'],
                'areaSqm' => \in_array(null, $areas, true) ? null : round(array_sum($areas), 4),
                'jobs' => $jobsOut,
            ];
        }

        return ['station' => GangReader::stationBrief($station), 'suggestions' => $suggestions, 'openGangs' => $openGangs, 'single' => $single];
    }

    // ---------------------------------------------------------------- bilden, erweitern, lösen, auflösen

    /**
     * @param array<string, mixed> $body gangCreate {stationId, jobIds, note?}
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function create(array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $errors = [];
        $stationId = $body['stationId'] ?? null;
        if (!\is_string($stationId) || !Uuid::isValid($stationId)) {
            $errors[] = ['path' => 'stationId', 'message' => $german ? 'Maschine wählen.' : 'Choose a machine.'];
        }
        $jobIds = self::ids($body['jobIds'] ?? null, 2, $errors, $german);
        $note = self::text($body['note'] ?? null, 'note', false, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $stationId = strtolower((string) $stationId);
        $station = $this->station($stationId, $german);
        $this->stationAccess->assertStation($stationId, $context, $german, true);
        if ($station->getCode() === StationCode::SHIPPING) {
            throw OpusException::validationFailed([['path' => 'stationId', 'message' => $german
                ? 'An der Verpackung gibt es keine Sammelform – dort wird je Position gearbeitet.'
                : 'There is no gang form at packing – work is done per position there.']], $german);
        }
        $this->assertGangs($station, $german);

        $warnings = [];
        $gangId = Uuid::randomHex();
        $this->connection->transactional(function () use ($jobIds, $stationId, $note, $actor, $context, $german, $gangId, &$warnings): void {
            $this->lockJobs($jobIds);
            $jobs = $this->reader->loadJobs($jobIds, $context);
            [$first] = $this->validateJobs($jobIds, $jobs, $stationId, null, $warnings, $german);
            ['material' => $material, 'match' => $match, 'laminate' => $laminate] = $this->sheetOf([$first, ...array_values($jobs->getElements())]);

            // 0.25: Leitbestellung = Bestellung des ersten Jobs; mehrere Bestellungen → SF[n]_<Leit-Nr>+, Zähler je Leitbestellung
            $orderId = $first->getOrderId();
            $multiple = \count(array_unique(array_map(static fn (OpusJobEntity $j) => $j->getOrderId(), array_values($jobs->getElements())))) > 1;
            $counter = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(counter), 0) + 1 FROM ld_opus_gang WHERE order_id = :o FOR UPDATE', ['o' => Uuid::fromHexToBytes($orderId)]);
            $orderNumber = $this->reader->orderNumber($orderId, $first->getOrderVersionId()) ?? substr($orderId, 0, 8);
            $number = 'SF' . ($counter > 1 ? (string) $counter : '') . '_' . $orderNumber . ($multiple ? '+' : '');
            $warnings = [...$warnings, ...$this->reader->dueWarnings($jobs, $german)];
            $now = OpusTime::now();
            $this->connection->insert('ld_opus_gang', [
                'id' => Uuid::fromHexToBytes($gangId),
                'order_id' => Uuid::fromHexToBytes($orderId),
                'order_version_id' => Uuid::fromHexToBytes($first->getOrderVersionId()),
                'number' => $number,
                'counter' => $counter,
                'status' => GangReader::OPEN,
                'station_id' => Uuid::fromHexToBytes($stationId),
                'material_key' => $material['key'] ?? null,
                'material_match' => $match,
                'material_label' => $material['label'] ?? null,
                'laminate_key' => $laminate['key'] ?? null,
                'laminate_label' => $laminate['label'] ?? null,
                'note' => $note,
                'revision' => 1,
                'created_by_type' => $actor->type,
                'created_by_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
                'created_by_name' => $actor->name,
                'created_at' => self::db($now),
            ]);
            $areas = [];
            foreach ($jobIds as $jobId) {
                $areas[$jobId] = GangReader::area($jobs->get($jobId));
            }
            $shares = GangReader::shares($areas);
            $numbers = array_map(static fn (string $id) => $jobs->get($id)->getJobNumber(), $jobIds);
            foreach ($jobIds as $jobId) {
                $this->insertMember($gangId, $jobId, $areas[$jobId], $shares[$jobId], $now);
                $job = $jobs->get($jobId);
                $step = StepFlow::current(StepFlow::sorted($job->getSteps() ?? []));
                $this->log($jobId, $step, 'gang.joined', null, ['gangId' => $gangId, 'number' => $number, 'share' => $shares[$jobId], 'jobNumbers' => $numbers], $note, $actor, $now);
            }
        });

        return $this->read($gangId, $context, $warnings);
    }

    /**
     * @param array<string, mixed> $body gangAdd {jobIds, expectedRevision}
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function add(string $gangId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $errors = [];
        $jobIds = self::ids($body['jobIds'] ?? null, 1, $errors, $german);
        $expected = self::revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $warnings = [];
        $this->connection->transactional(function () use ($gangId, $jobIds, $expected, $actor, $context, $german, &$warnings): void {
            $gang = $this->openGang($gangId, $expected, $context, $german);
            $members = array_values(array_filter($this->reader->memberRows($gangId), static fn ($m) => $m['left_at'] === null));
            if (\count($members) + \count($jobIds) > self::MAX_JOBS) {
                throw OpusException::validationFailed([['path' => 'jobIds', 'message' => $german
                    ? \sprintf('Höchstens %d Arbeitsaufträge je Sammelform.', self::MAX_JOBS) : \sprintf('At most %d work orders per gang form.', self::MAX_JOBS)]], $german);
            }
            $this->lockJobs($jobIds);
            $jobs = $this->reader->loadJobs([...$jobIds, ...array_column($members, 'job_id')], $context);
            // Maschine: wo die Mitglieder gerade stehen (erste), sonst die, an der die Sammelform gebildet wurde
            $stationId = $gang['station_id'];
            foreach ($members as $m) {
                $current = ($job = $jobs->get($m['job_id'])) !== null ? StepFlow::current(StepFlow::sorted($job->getSteps() ?? [])) : null;
                if ($current?->getStationId() !== null) {
                    $stationId = $current->getStationId();
                    break;
                }
            }
            $this->stationAccess->assertStation((string) $stationId, $context, $german, true);
            $this->assertGangs($this->station((string) $stationId, $german), $german);
            $gang['finishing'] = $this->membersFinishing(array_column($members, 'job_id'), $jobs, (string) $stationId, $german);
            $newJobs = new OpusJobCollection(array_filter(array_map(static fn ($id) => $jobs->get($id), $jobIds)));
            $this->validateJobs($jobIds, $newJobs, (string) $stationId, $gang, $warnings, $german);
            // 0.25: Termine über alle aktiven Mitglieder und die neuen Jobs
            $warnings = [...$warnings, ...$this->reader->dueWarnings($jobs, $german)];

            $now = OpusTime::now();
            foreach ($jobIds as $jobId) {
                $this->insertMember($gangId, $jobId, GangReader::area($jobs->get($jobId)), 0.0, $now);
            }
            $shares = $this->recomputeShares($gangId, $jobs);
            $numbers = array_map(static fn (string $id) => $jobs->get($id)?->getJobNumber() ?? '', [...array_column($members, 'job_id'), ...$jobIds]);
            foreach ($jobIds as $jobId) {
                $step = StepFlow::current(StepFlow::sorted($jobs->get($jobId)->getSteps() ?? []));
                $this->log($jobId, $step, 'gang.joined', null, ['gangId' => $gangId, 'number' => $gang['number'], 'share' => $shares[$jobId] ?? 0.0, 'jobNumbers' => $numbers], null, $actor, $now);
            }
            $this->bump($gangId);
        });

        return $this->read($gangId, $context, $warnings);
    }

    /**
     * „Aus Sammelform lösen“ (gangLeave {jobId, reason, expectedRevision}).
     *
     * @param array<string, mixed> $body
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function leave(string $gangId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $errors = [];
        $jobId = $body['jobId'] ?? null;
        if (!\is_string($jobId) || !Uuid::isValid($jobId)) {
            $errors[] = ['path' => 'jobId', 'message' => $german ? 'Arbeitsauftrag der Sammelform wählen.' : 'Choose a work order of the gang form.'];
        }
        $reason = self::text($body['reason'] ?? null, 'reason', true, $errors, $german);
        $expected = self::revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $jobId = strtolower((string) $jobId);
        $this->connection->transactional(function () use ($gangId, $jobId, $reason, $expected, $actor, $context, $german): void {
            $gang = $this->openGang($gangId, $expected, $context, $german);
            $this->assertMemberStation($jobId, $context, $german);
            if (!$this->removeMember($gang, $jobId, (string) $reason, $actor, $context)) {
                throw OpusException::validationFailed([['path' => 'jobId', 'message' => $german
                    ? 'Dieser Arbeitsauftrag ist nicht (mehr) in der Sammelform.' : 'This work order is no longer in the gang form.']], $german);
            }
        });

        return $this->read($gangId, $context);
    }

    /**
     * @param array<string, mixed> $body gangDissolve {reason, expectedRevision}
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function dissolve(string $gangId, array $body, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $errors = [];
        $reason = self::text($body['reason'] ?? null, 'reason', true, $errors, $german);
        $expected = self::revision($body, $errors, $german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $this->connection->transactional(function () use ($gangId, $reason, $expected, $actor, $context, $german): void {
            $gang = $this->openGang($gangId, $expected, $context, $german);
            $this->finishGang($gang, GangReader::DISSOLVED, 'gang.dissolved', (string) $reason, $actor, OpusTime::now());
        });

        return $this->read($gangId, $context);
    }

    // ---------------------------------------------------------------- gemeinsamer Lauf

    /**
     * @param array<string, mixed> $body gangStart {stationId, expectedRevision, note?}
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function start(string $gangId, array $body, Context $context): array
    {
        return $this->joint($gangId, $body, $context, false);
    }

    /**
     * @param array<string, mixed> $body gangFinish {stationId, expectedRevision, note?, checklists?}
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    public function finish(string $gangId, array $body, Context $context): array
    {
        return $this->joint($gangId, $body, $context, true);
    }

    /**
     * Ordos `forward` (0.18 §2) an einem Mitglied: ganze Sammelform an dieser Maschine fertig, wenn dort weitere aktive
     * Mitglieder offen und keine angehalten sind. Das Ereignis der Position, an der Ordo gehandelt hat, trägt Ordos eventId.
     *
     * @return bool false = keine gemeinsame Aktion möglich (der Aufrufer meldet die Position einzeln fertig)
     */
    public function forwardFromOrdo(OpusJobEntity $job, OpusJobStepEntity $step, ?string $reason, ?string $eventId, Context $context): bool
    {
        $active = $this->reader->activeForJobs([$job->getId()])[$job->getId()] ?? null;
        if ($active === null || $active['jobCount'] < 2 || $step->getStationId() === null) {
            return false;
        }
        $gang = $this->reader->format($active['gangId'], $context);
        foreach ($gang['stations'] ?? [] as $station) {
            if ($station['station']['id'] === $step->getStationId()) {
                if (\count($station['jobIds']) < 2 || $station['blockedJobIds'] !== [] || !\in_array('gangFinish', $station['allowedActions'], true)) {
                    return false;
                }
                $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::STEP_FINISHED]);
                $this->joint($active['gangId'], ['stationId' => $step->getStationId(), 'expectedRevision' => $gang['revision'], 'note' => $reason], $context, true, $job->getId(), $job->getOrderLineItemId());

                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{gang: array<string, mixed>, warnings: list<string>}
     */
    private function joint(string $gangId, array $body, Context $context, bool $finish, ?string $firstJobId = null, ?string $triggeredBy = null): array
    {
        $actor = $this->actorResolver->resolve($context);
        $german = $actor->german;
        $errors = [];
        $stationId = $body['stationId'] ?? null;
        if (!\is_string($stationId) || !Uuid::isValid($stationId)) {
            $errors[] = ['path' => 'stationId', 'message' => $german ? 'Maschine wählen.' : 'Choose a machine.'];
        }
        $expected = self::revision($body, $errors, $german);
        $note = self::text($body['note'] ?? null, 'note', false, $errors, $german);
        $checklists = $finish ? self::checklists($body['checklists'] ?? [], $errors, $german) : [];
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $stationId = strtolower((string) $stationId);
        $station = $this->station($stationId, $german);
        $this->stationAccess->assertStation($stationId, $context, $german, true);
        if ($station->getCode() === StationCode::SHIPPING) {
            throw OpusException::validationFailed([['path' => 'stationId', 'message' => $german
                ? 'An der Verpackung wird je Position gearbeitet, nicht als Sammelform.' : 'Packing works per position, not as a gang form.']], $german);
        }

        $events = [];
        $this->eventBuilder->jointGang($gangId, $triggeredBy);
        try {
            $events = $this->connection->transactional(function () use ($gangId, $expected, $stationId, $station, $note, $checklists, $finish, $firstJobId, $actor, $context, $german): array {
                $gang = $this->openGang($gangId, $expected, $context, $german);
                $members = array_values(array_filter($this->reader->memberRows($gangId), static fn ($m) => $m['left_at'] === null));
                $this->lockJobs(array_column($members, 'job_id'));
                $jobs = $this->reader->loadJobs(array_column($members, 'job_id'), $context);
                $targets = [];
                $blocked = [];
                foreach ($members as $m) {
                    $job = $jobs->get($m['job_id']);
                    if ($job === null || \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true)) {
                        continue;
                    }
                    $sorted = StepFlow::sorted($job->getSteps() ?? []);
                    $current = StepFlow::current($sorted);
                    if ($current === null || $current->getStationId() !== $stationId) {
                        continue;
                    }
                    $ready = StepFlow::readiness($sorted)[$current->getId()] ?? false;
                    if ($current->getStatus() === StepStatus::BLOCKED) {
                        $blocked[] = $job;
                    } elseif ($current->getStatus() === StepStatus::WAITING && $ready) {
                        $targets[] = [$job, $current];
                    } elseif ($finish && $current->getStatus() === StepStatus::IN_PROGRESS) {
                        $targets[] = [$job, $current];
                    }
                }
                if ($blocked !== []) {
                    throw OpusException::gangMemberBlocked(
                        array_map(static fn (OpusJobEntity $j) => $j->getId(), $blocked),
                        array_map(static fn (OpusJobEntity $j) => $j->getJobNumber(), $blocked),
                        $station->getName(),
                        $this->reader->format($gangId, $context) ?? [],
                        $german,
                    );
                }
                if ($targets === []) {
                    throw OpusException::gangChanged($german
                        ? \sprintf('An „%s“ ist für %s nichts mehr zu %s. Die Ansicht ist aktualisiert.', $station->getName(), $gang['number'], $finish ? 'melden' : 'starten')
                        : \sprintf('Nothing left to %s for %s at “%s”. The view is updated.', $finish ? 'finish' : 'start', $gang['number'], $station->getName()), $this->reader->format($gangId, $context) ?? [], $german);
                }
                if ($firstJobId !== null) {
                    // Ordos Position zuerst: ihr step.finished trägt Ordos eventId
                    usort($targets, static fn (array $a, array $b) => ($b[0]->getId() === $firstJobId) <=> ($a[0]->getId() === $firstJobId));
                }
                $reason = ($german ? 'Sammelform ' : 'Gang form ') . $gang['number'] . ($note !== null && !$finish ? ' – ' . $note : '');
                $events = [];
                foreach ($targets as [$job, $step]) {
                    $events = [...$events, ...($finish
                        ? $this->stepService->finishForGang($step->getId(), $step->getStatus(), $note, $reason,
                            isset($checklists[$step->getId()]) ? array_map(static fn (string $k) => ['key' => $k, 'ok' => true], $checklists[$step->getId()]) : null,
                            $actor, $context)
                        : $this->stepService->startForGroup($step->getId(), $reason, $actor, $context))];
                }
                $this->bump($gangId);

                return $events;
            });
        } finally {
            $this->eventBuilder->jointGang(null);
        }
        foreach ($events as $event) {
            $this->eventDispatcher->dispatch($event, $event->getName());
        }
        $this->closeIfDone($gangId);

        return $this->read($gangId, $context);
    }

    // ---------------------------------------------------------------- automatisch (GangSubscriber)

    /**
     * Job verlässt seine offene Sammelform (Abbruch, Umleiten, Datentausch …). Nichts, wenn er in keiner ist.
     */
    public function leaveAutomatically(string $jobId, string $reason, Actor $actor, Context $context): void
    {
        $active = $this->reader->activeForJobs([$jobId])[strtolower($jobId)] ?? null;
        if ($active === null) {
            return;
        }
        $this->connection->transactional(function () use ($active, $jobId, $reason, $actor, $context): void {
            $gang = $this->reader->row($active['gangId'], true);
            if ($gang === null || $gang['status'] !== GangReader::OPEN) {
                return;
            }
            $this->removeMember($gang, strtolower($jobId), $reason, $actor, $context);
        });
    }

    /**
     * 0.31: Sammelform für eine Änderung am Produktionsweg sperren (Stand prüfen) und ihre aktiven Mitglieder nennen; in der
     * Transaktion des Aufrufers. Jobs werden mitgesperrt.
     *
     * @return array{gang: array<string, mixed>, jobIds: list<string>}
     */
    public function lockForRoute(string $gangId, int $expected, Context $context, bool $german): array
    {
        $gang = $this->openGang($gangId, $expected, $context, $german);
        $jobIds = array_column(array_filter($this->reader->memberRows($gangId), static fn ($m) => $m['left_at'] === null), 'job_id');
        $this->lockJobs($jobIds);

        return ['gang' => $gang, 'jobIds' => array_values($jobIds)];
    }

    /**
     * 0.31: Job vor der Änderung seines Wegs aus der gesperrten Sammelform lösen.
     *
     * @param array<string, mixed> $gang aus lockForRoute()
     */
    public function leaveForRoute(array $gang, string $jobId, Actor $actor, Context $context): void
    {
        $this->removeMember($gang, $jobId, $actor->german ? 'Produktionsweg allein geändert' : 'Production route changed separately', $actor, $context);
    }

    /** 0.31: Stand der Sammelform erhöhen, nachdem alle Mitglieder gemeinsam geändert wurden */
    public function touch(string $gangId): void
    {
        $this->bump($gangId);
    }

    /** 0.32: Material und Laminat der Sammelform nach einer gemeinsamen Änderung am Weg neu aus den aktiven Mitgliedern */
    public function refreshMaterial(string $gangId, Context $context): void
    {
        $ids = array_column(array_filter($this->reader->memberRows($gangId), static fn ($m) => $m['left_at'] === null), 'job_id');
        $jobs = array_values($this->reader->loadJobs(array_values($ids), $context)->getElements());
        if ($jobs === []) {
            return;
        }
        $this->reader->resetConfiguration();
        ['material' => $material, 'match' => $match, 'laminate' => $laminate] = $this->sheetOf($jobs);
        $this->connection->update('ld_opus_gang', [
            'material_key' => $material['key'] ?? null, 'material_match' => $match, 'material_label' => $material['label'] ?? null,
            'laminate_key' => $laminate['key'] ?? null, 'laminate_label' => $laminate['label'] ?? null,
        ], ['id' => Uuid::fromHexToBytes($gangId)]);
    }

    /**
     * Material und Laminat des ersten Auftrags, der sie kennt.
     *
     * @param list<OpusJobEntity> $jobs
     *
     * @return array{material: array{key: string, label: string}|null, match: ?string, laminate: array{key: string, label: string}|null}
     */
    private function sheetOf(array $jobs): array
    {
        $result = ['material' => null, 'match' => null, 'laminate' => null];
        foreach ($jobs as $job) {
            foreach ($this->reader->sheet($job) as $key => $value) {
                $result[$key] ??= $value;
            }
        }

        return $result;
    }

    /**
     * Sind alle aktiven Mitglieder fertig oder abgebrochen, wird die Sammelform `closed`.
     */
    public function closeIfDone(string $gangId): void
    {
        $this->connection->transactional(function () use ($gangId): void {
            $gang = $this->reader->row($gangId, true);
            if ($gang === null || $gang['status'] !== GangReader::OPEN) {
                return;
            }
            $open = (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM ld_opus_gang_job m INNER JOIN ld_opus_job j ON j.id = m.job_id
                 WHERE m.gang_id = :g AND m.left_at IS NULL AND j.status NOT IN (:closed)',
                ['g' => Uuid::fromHexToBytes($gangId), 'closed' => [JobStatus::DONE, JobStatus::CANCELLED]],
                ['closed' => ArrayParameterType::STRING],
            );
            if ($open === 0) {
                $this->finishGang($gang, GangReader::CLOSED, 'gang.closed', null, Actor::system(), OpusTime::now());
            }
        });
    }

    /**
     * Offene Sammelform eines Jobs (für den Subscriber nach opus.job.finished).
     */
    public function openGangOfJob(string $jobId): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT LOWER(HEX(m.gang_id)) FROM ld_opus_gang_job m INNER JOIN ld_opus_gang g ON g.id = m.gang_id
             WHERE m.job_id = :j AND m.left_at IS NULL AND g.status = :open LIMIT 1',
            ['j' => Uuid::fromHexToBytes($jobId), 'open' => GangReader::OPEN],
        );

        return \is_string($id) ? $id : null;
    }

    // ---------------------------------------------------------------- intern

    /**
     * Bedingungen 0.21 §2: Material und Laminat (wenn bekannt), 0.24 Weiterverarbeitung, aktueller Schritt an der Maschine
     * wartend und dran, nicht in einer offenen Sammelform. Die Bedingung „gleiche Bestellung“ entfällt ab 0.25.
     *
     * @param list<string>              $jobIds
     * @param array<string, mixed>|null $gang   beim Hinzufügen: die Sammelform (Material, Laminat, Weiterverarbeitung)
     * @param list<string>              $warnings
     *
     * @return array{0: OpusJobEntity}
     */
    private function validateJobs(array $jobIds, OpusJobCollection $jobs, string $stationId, ?array $gang, array &$warnings, bool $german): array
    {
        $errors = [];
        $active = $this->reader->activeForJobs($jobIds);
        $first = null;
        $this->reader->resetConfiguration();
        $material = $gang['material_match'] ?? null;
        $materialLabel = $gang['material_label'] ?? null;
        $laminate = $gang['laminate_key'] ?? null;
        $finishing = $gang['finishing'] ?? null;
        foreach ($jobIds as $i => $jobId) {
            $job = $jobs->get($jobId);
            $path = 'jobIds/' . $i;
            if ($job === null) {
                $errors[] = ['path' => $path, 'message' => $german ? 'Arbeitsauftrag nicht gefunden.' : 'Work order not found.'];
                continue;
            }
            $first ??= $job;
            $n = $job->getJobNumber();
            // 0.32: verglichen wird, was jetzt gilt, nicht was bestellt war
            ['material' => $m, 'match' => $mm, 'laminate' => $l] = $this->reader->sheet($job);
            if ($m === null || $mm === null) {
                $warnings[] = $german ? \sprintf('Material unbekannt bei %s – bitte am Auftrag prüfen.', $n) : \sprintf('Material unknown for %s – please check the order.', $n);
            } elseif (!GangReader::sameMaterial($material, $materialLabel, $mm, $m['label'])) {
                $errors[] = ['path' => $path, 'message' => $german
                    ? \sprintf('%s hat ein anderes Material (%s). Auf einen Bogen nur gleiche Folie.', $n, $m['label'])
                    : \sprintf('%s has a different material (%s). One sheet needs the same film.', $n, $m['label'])];
                continue;
            } else {
                $material = $mm;
                $materialLabel = $m['label'];
            }
            if ($l === null) {
                $warnings[] = $german ? \sprintf('Laminat unbekannt bei %s – bitte am Auftrag prüfen.', $n) : \sprintf('Laminate unknown for %s – please check the order.', $n);
            } elseif ($laminate !== null && $l['key'] !== $laminate) {
                $errors[] = ['path' => $path, 'message' => $german
                    ? \sprintf('%s hat ein anderes Laminat (%s). Auf einen Bogen nur gleiches Laminat.', $n, $l['label'])
                    : \sprintf('%s has a different laminate (%s). One sheet needs the same laminate.', $n, $l['label'])];
                continue;
            } else {
                $laminate = $l['key'];
            }
            if (isset($active[$jobId])) {
                $errors[] = ['path' => $path, 'message' => $german
                    ? \sprintf('%s ist schon in %s.', $n, $active[$jobId]['number']) : \sprintf('%s is already in %s.', $n, $active[$jobId]['number'])];
                continue;
            }
            if ($this->eligibleStep($job, $stationId) === null) {
                $errors[] = ['path' => $path, 'message' => $german
                    ? \sprintf('%s wartet nicht an dieser Maschine (schon begonnen, angehalten oder woanders).', $n)
                    : \sprintf('%s is not waiting at this machine (started, on hold or elsewhere).', $n)];
                continue;
            }
            // 0.27 (Benutzer 16.12.): andere Weiterverarbeitung ist erlaubt, nur ein Hinweis – die Sammelform trennt sich danach
            $f = GangReader::finishing($job, $german);
            if ($f !== null && $finishing !== null && $f['key'] !== $finishing['key']) {
                $warnings[] = $german
                    ? \sprintf('%s wird anders weiterverarbeitet (%s statt %s) – die Sammelform trennt sich danach, bitte Laufzettel beachten.', $n, $f['label'], $finishing['label'])
                    : \sprintf('%s is finished differently (%s instead of %s) – the gang form splits afterwards, please check the job tickets.', $n, $f['label'], $finishing['label']);
            } else {
                $finishing ??= $f;
            }
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        return [$first];
    }

    /**
     * Weiterverarbeitung einer Sammelform: die des ersten aktiven Mitglieds, dessen aktueller Schritt an dieser Maschine
     * liegt (dort vergleichen die Kandidaten); steht keines hier, null (dann kein Vergleich).
     *
     * @param list<string> $memberJobIds
     *
     * @return array{key: string, label: string}|null
     */
    private function membersFinishing(array $memberJobIds, OpusJobCollection $jobs, string $stationId, bool $german): ?array
    {
        foreach ($memberJobIds as $jobId) {
            $job = $jobs->get($jobId);
            $current = $job !== null ? StepFlow::current(StepFlow::sorted($job->getSteps() ?? [])) : null;
            if ($current !== null && $current->getStationId() === strtolower($stationId)) {
                return GangReader::finishing($job, $german);
            }
        }

        return null;
    }


    /**
     * Aktueller Schritt an der Maschine, wartend und dran, Job offen – sonst null.
     */
    private function eligibleStep(OpusJobEntity $job, string $stationId): ?OpusJobStepEntity
    {
        if (\in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true)) {
            return null;
        }
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $current = StepFlow::current($sorted);
        if ($current === null || $current->getStationId() !== strtolower($stationId) || $current->getStatus() !== StepStatus::WAITING
            || !(StepFlow::readiness($sorted)[$current->getId()] ?? false)) {
            return null;
        }

        return $current;
    }

    /**
     * Mitglied austragen, Anteile neu; bleibt weniger als zwei aktive, wird die Sammelform aufgelöst.
     *
     * @param array<string, mixed> $gang
     */
    private function removeMember(array $gang, string $jobId, string $reason, Actor $actor, Context $context): bool
    {
        $now = OpusTime::now();
        $changed = $this->connection->executeStatement(
            'UPDATE ld_opus_gang_job SET left_at = :now, left_reason = :reason, open_job_id = NULL, updated_at = :now
             WHERE gang_id = :g AND job_id = :j AND left_at IS NULL',
            ['now' => self::db($now), 'reason' => mb_substr($reason, 0, self::TEXT_LENGTH), 'g' => Uuid::fromHexToBytes($gang['id']), 'j' => Uuid::fromHexToBytes($jobId)],
        );
        if ($changed === 0) {
            return false;
        }
        $jobs = $this->reader->loadJobs([$jobId], $context);
        $step = ($job = $jobs->get($jobId)) !== null ? StepFlow::current(StepFlow::sorted($job->getSteps() ?? [])) : null;
        $this->log($jobId, $step, 'gang.left', ['gangId' => $gang['id'], 'number' => $gang['number']], null, $reason, $actor, $now);

        $remaining = array_values(array_filter($this->reader->memberRows($gang['id']), static fn ($m) => $m['left_at'] === null));
        if (\count($remaining) < 2) {
            $this->finishGang($gang, GangReader::DISSOLVED, 'gang.dissolved', $actor->german
                ? \sprintf('Nur noch ein Arbeitsauftrag übrig (%s verlassen)', $job?->getJobNumber() ?? '')
                : \sprintf('Only one work order left (%s left)', $job?->getJobNumber() ?? ''), $actor, $now->modify('+1 millisecond'));
        } else {
            $this->recomputeShares($gang['id'], $this->reader->loadJobs(array_column($remaining, 'job_id'), $context));
            $this->bump($gang['id']);
        }

        return true;
    }

    /**
     * Sammelform schließen bzw. auflösen: alle aktiven Mitglieder austragen (Geschichte bleibt), Protokoll je Job.
     *
     * @param array<string, mixed> $gang
     */
    private function finishGang(array $gang, string $status, string $action, ?string $reason, Actor $actor, \DateTimeImmutable $now): void
    {
        $remaining = array_values(array_filter($this->reader->memberRows($gang['id']), static fn ($m) => $m['left_at'] === null));
        $this->connection->executeStatement(
            'UPDATE ld_opus_gang SET status = :s, closed_at = :now, revision = revision + 1, updated_at = :now WHERE id = :id',
            ['s' => $status, 'now' => self::db($now), 'id' => Uuid::fromHexToBytes($gang['id'])],
        );
        // closed: Mitglieder bleiben aktiv (ohne Austritt), nur der offene Eintrag fällt weg; dissolved: Austritt mit Grund
        $this->connection->executeStatement(
            'UPDATE ld_opus_gang_job SET open_job_id = NULL' . ($status === GangReader::DISSOLVED ? ', left_at = :now, left_reason = :reason' : '') . ', updated_at = :now
             WHERE gang_id = :g AND left_at IS NULL',
            ['now' => self::db($now), 'reason' => $reason !== null ? mb_substr($reason, 0, self::TEXT_LENGTH) : null, 'g' => Uuid::fromHexToBytes($gang['id'])],
        );
        foreach ($remaining as $m) {
            $this->log($m['job_id'], null, $action, ['gangId' => $gang['id'], 'number' => $gang['number']], ['status' => $status], $reason, $actor, $now);
        }
    }

    /**
     * Anteile der aktiven Mitglieder neu (Fläche, Summe 1).
     *
     * @return array<string, float>
     */
    private function recomputeShares(string $gangId, OpusJobCollection $jobs): array
    {
        $areas = [];
        foreach ($this->reader->memberRows($gangId) as $m) {
            if ($m['left_at'] === null) {
                $areas[$m['job_id']] = $m['area_sqm'] !== null ? (float) $m['area_sqm'] : (($job = $jobs->get($m['job_id'])) !== null ? GangReader::area($job) : null);
            }
        }
        $shares = GangReader::shares($areas);
        foreach ($shares as $jobId => $share) {
            $this->connection->executeStatement(
                'UPDATE ld_opus_gang_job SET share = :s, updated_at = :now WHERE gang_id = :g AND job_id = :j AND left_at IS NULL',
                ['s' => $share, 'now' => self::db(OpusTime::now()), 'g' => Uuid::fromHexToBytes($gangId), 'j' => Uuid::fromHexToBytes($jobId)],
            );
        }

        return $shares;
    }

    private function insertMember(string $gangId, string $jobId, ?float $area, float $share, \DateTimeImmutable $now): void
    {
        $this->connection->insert('ld_opus_gang_job', [
            'id' => Uuid::randomBytes(),
            'gang_id' => Uuid::fromHexToBytes($gangId),
            'job_id' => Uuid::fromHexToBytes($jobId),
            'open_job_id' => Uuid::fromHexToBytes($jobId),
            'area_sqm' => $area,
            'share' => $share,
            'joined_at' => self::db($now),
            'created_at' => self::db($now),
        ]);
    }

    /**
     * Offene Sammelform mit Sperre; Revision veraltet bzw. nicht offen → 409 GANG_CHANGED.
     *
     * @return array<string, mixed>
     */
    private function openGang(string $gangId, int $expected, Context $context, bool $german): array
    {
        $gang = $this->reader->row($gangId, true);
        if ($gang === null) {
            throw OpusException::gangNotFound($gangId, $german);
        }
        if ($gang['status'] !== GangReader::OPEN || (int) $gang['revision'] !== $expected) {
            throw OpusException::gangChanged($german
                ? \sprintf('%s wurde inzwischen geändert%s. Die Ansicht ist aktualisiert – bitte prüfen und erneut versuchen.', $gang['number'], $gang['status'] !== GangReader::OPEN ? ' (nicht mehr offen)' : '')
                : \sprintf('%s has been changed in the meantime%s. The view is updated – please check and try again.', $gang['number'], $gang['status'] !== GangReader::OPEN ? ' (no longer open)' : ''),
                $this->reader->format($gangId, $context) ?? [], $german);
        }

        return $gang;
    }

    /**
     * Lösen: der Benutzer muss der Maschine zugeordnet sein, an der der Job gerade steht (0.5).
     */
    private function assertMemberStation(string $jobId, Context $context, bool $german): void
    {
        $job = $this->reader->loadJobs([$jobId], $context)->get($jobId);
        $current = $job !== null ? StepFlow::current(StepFlow::sorted($job->getSteps() ?? [])) : null;
        if ($current?->getStationId() !== null) {
            $this->stationAccess->assertStation($current->getStationId(), $context, $german, true);
        }
    }

    /**
     * @param list<string> $jobIds
     */
    private function lockJobs(array $jobIds): void
    {
        if ($jobIds === []) {
            return;
        }
        $this->connection->fetchFirstColumn(
            'SELECT id FROM ld_opus_job WHERE id IN (:ids) ORDER BY id FOR UPDATE',
            ['ids' => Uuid::fromHexToBytesList($jobIds)],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    private function bump(string $gangId): void
    {
        $this->connection->executeStatement(
            'UPDATE ld_opus_gang SET revision = revision + 1, updated_at = :now WHERE id = :id',
            ['now' => self::db(OpusTime::now()), 'id' => Uuid::fromHexToBytes($gangId)],
        );
    }

    private function station(string $stationId, bool $german): object
    {
        $row = Uuid::isValid($stationId) ? $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, code, color, icon, gangs FROM ld_opus_station WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($stationId)],
        ) : false;
        if ($row === false) {
            throw OpusException::stationNotFound($stationId, $german);
        }

        return new class($row) {
            /** @param array<string, mixed> $r */
            public function __construct(private readonly array $r)
            {
            }

            public function getId(): string { return (string) $this->r['id']; }
            public function getName(): string { return (string) $this->r['name']; }
            public function getShortName(): string { return (string) $this->r['short_name']; }
            public function getCode(): ?string { return $this->r['code']; }
            public function getColor(): ?string { return $this->r['color']; }
            public function getIcon(): ?string { return $this->r['icon']; }
            public function hasGangs(): bool { return (bool) $this->r['gangs']; }
        };
    }

    /**
     * 0.26: Sammelformen bilden und erweitern nur an Stationen mit gangs (RIP, Drucker); Start, Fertig, Lösen und
     * Auflösen bestehender Sammelformen bleiben an jeder Maschine erlaubt.
     */
    private function assertGangs(object $station, bool $german): void
    {
        if (!$station->hasGangs()) {
            throw OpusException::validationFailed([['path' => 'stationId', 'message' => $german
                ? \sprintf('An %s werden keine Sammelformen gebildet – bitte am RIP oder Drucker zusammenfassen.', $station->getName())
                : \sprintf('No gang forms are built at %s – please combine at the RIP or a printer.', $station->getName())]], $german);
        }
    }

    /**
     * @param array<string, mixed>|null $oldValue
     * @param array<string, mixed>|null $newValue
     */
    private function log(string $jobId, ?OpusJobStepEntity $step, string $action, ?array $oldValue, ?array $newValue, ?string $reason, Actor $actor, \DateTimeImmutable $at): void
    {
        $this->connection->insert('ld_opus_log', [
            'id' => Uuid::randomBytes(),
            'job_id' => Uuid::fromHexToBytes($jobId),
            'job_step_id' => $step !== null ? Uuid::fromHexToBytes($step->getId()) : null,
            'station_id' => $step?->getStationId() !== null ? Uuid::fromHexToBytes($step->getStationId()) : null,
            'station_name' => $step?->getStation()?->getName(),
            'action' => $action,
            'old_value' => $oldValue !== null ? json_encode($oldValue, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE) : null,
            'new_value' => $newValue !== null ? json_encode($newValue, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE) : null,
            'reason' => $reason !== null ? mb_substr($reason, 0, self::TEXT_LENGTH) : null,
            'actor_type' => $actor->type,
            'user_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
            'actor_name' => $actor->name,
            'created_at' => self::db($at),
        ]);
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     *
     * @return list<string>
     */
    private static function ids(mixed $raw, int $min, array &$errors, bool $german): array
    {
        if (!\is_array($raw) || !array_is_list($raw) || \count($raw) < $min || \count($raw) > self::MAX_JOBS
            || array_filter($raw, static fn ($id) => !\is_string($id) || !Uuid::isValid($id)) !== []
            || \count(array_unique(array_map('strtolower', $raw))) !== \count($raw)) {
            $errors[] = ['path' => 'jobIds', 'message' => $german
                ? \sprintf('%d bis %d verschiedene Arbeitsaufträge wählen.', $min, self::MAX_JOBS)
                : \sprintf('Choose %d to %d different work orders.', $min, self::MAX_JOBS)];

            return [];
        }

        return array_map('strtolower', $raw);
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     */
    private static function text(mixed $raw, string $path, bool $required, array &$errors, bool $german): ?string
    {
        $value = \is_string($raw) ? trim($raw) : null;
        if ($raw !== null && !\is_string($raw) || $value !== null && mb_strlen($value) > self::TEXT_LENGTH || $required && ($value === null || $value === '')) {
            $errors[] = ['path' => $path, 'message' => $german
                ? ($required ? 'Grund angeben (bis 1000 Zeichen).' : 'Höchstens 1000 Zeichen.')
                : ($required ? 'Enter a reason (up to 1000 characters).' : 'At most 1000 characters.')];

            return null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed>                       $body
     * @param list<array{path: string, message: string}> $errors
     */
    private static function revision(array $body, array &$errors, bool $german): int
    {
        $r = $body['expectedRevision'] ?? null;
        if (!\is_int($r) || $r < 0) {
            $errors[] = ['path' => 'expectedRevision', 'message' => $german ? 'Stand der Sammelform fehlt – Ansicht neu laden.' : 'Gang form revision missing – reload the view.'];

            return -1;
        }

        return $r;
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     *
     * @return array<string, list<string>> stepId → abgehakte Schlüssel
     */
    private static function checklists(mixed $raw, array &$errors, bool $german): array
    {
        if (!\is_array($raw) || !array_is_list($raw) || \count($raw) > self::MAX_JOBS) {
            $errors[] = ['path' => 'checklists', 'message' => $german ? 'Prüflisten als Liste je Schritt.' : 'Checklists as a list per step.'];

            return [];
        }
        $result = [];
        foreach ($raw as $i => $entry) {
            $stepId = \is_array($entry) ? ($entry['stepId'] ?? null) : null;
            $keys = \is_array($entry) ? ($entry['keys'] ?? null) : null;
            if (!\is_string($stepId) || !Uuid::isValid($stepId) || !\is_array($keys) || array_filter($keys, static fn ($k) => !\is_string($k)) !== []) {
                $errors[] = ['path' => 'checklists/' . $i, 'message' => $german ? 'Schritt und abgehakte Punkte angeben.' : 'Give the step and the ticked items.'];
                continue;
            }
            $result[strtolower($stepId)] = array_values($keys);
        }

        return $result;
    }

    private static function sameValue(?string $a, ?string $b): bool
    {
        return $a === null || $b === null || $a === $b;
    }

    private static function db(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
