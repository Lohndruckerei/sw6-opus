<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Gang;

use Lohndruckerei\Opus\Routing\SettingCatalog;
use Lohndruckerei\Opus\Service\CurrentConfiguration;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Service\OpusTime;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepFlow;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.21 (README „Sammelformen“, E7): liest Sammelformen (ld_opus_gang, ld_opus_gang_job) und formt sie in Vertragsform
 * (admin-gang.schema.json). Ändert nichts. Material und Laminat kommen aus dem Mensura-Schnappschuss am Job
 * (configuration.material, Optionsgruppe „laminat“), die Fläche aus configuration.mensura.area.total.
 */
class GangReader
{
    public const OPEN = 'open';
    public const CLOSED = 'closed';
    public const DISSOLVED = 'dissolved';

    /** Optionsgruppen, die Laminat bzw. Veredelung tragen (Mensura: Folien „laminat“, Platten „veredelung“) */
    public const LAMINATE_GROUPS = ['laminat', 'veredelung'];

    /** Schlüssel für „ohne Laminat/Veredelung“ (fehlende Gruppe oder Wert wie kein-laminat, keine, ohne) */
    public const NO_LAMINATE = 'none';

    private readonly CurrentConfiguration $current;

    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly StationAccess $stationAccess,
        ?CurrentConfiguration $current = null,
    ) {
        $this->current = $current ?? new CurrentConfiguration($connection, new SettingCatalog($connection));
    }

    /**
     * Aktive Mitgliedschaften (offene Sammelform, nicht verlassen) je Job.
     *
     * @param list<string> $jobIds
     *
     * @return array<string, array{gangId: string, number: string, status: string, revision: int, share: float, areaSqm: ?float, jobCount: int}>
     */
    public function activeForJobs(array $jobIds): array
    {
        $jobIds = array_values(array_filter($jobIds, [Uuid::class, 'isValid']));
        if ($jobIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(m.job_id)) AS job_id, LOWER(HEX(g.id)) AS gang_id, g.number, g.status, g.revision, m.share, m.area_sqm,
                    (SELECT COUNT(*) FROM ld_opus_gang_job x WHERE x.gang_id = g.id AND x.left_at IS NULL) AS job_count
             FROM ld_opus_gang_job m INNER JOIN ld_opus_gang g ON g.id = m.gang_id
             WHERE m.open_job_id IN (:ids) AND g.status = :open',
            ['ids' => Uuid::fromHexToBytesList($jobIds), 'open' => self::OPEN],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['job_id']] = [
                'gangId' => $row['gang_id'],
                'number' => (string) $row['number'],
                'status' => (string) $row['status'],
                'revision' => (int) $row['revision'],
                'share' => round((float) $row['share'], 4),
                'areaSqm' => $row['area_sqm'] !== null ? round((float) $row['area_sqm'], 4) : null,
                'jobCount' => (int) $row['job_count'],
            ];
        }

        return $result;
    }

    /**
     * Jobnummern der übrigen aktiven Mitglieder (für Hinweise).
     *
     * @return list<string>
     */
    public function otherJobNumbers(string $gangId, string $jobId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT j.job_number FROM ld_opus_gang_job m INNER JOIN ld_opus_job j ON j.id = m.job_id
             WHERE m.gang_id = :g AND m.left_at IS NULL AND m.job_id <> :j ORDER BY j.job_number',
            ['g' => Uuid::fromHexToBytes($gangId), 'j' => Uuid::fromHexToBytes($jobId)],
        ));
    }

    /**
     * Sammelform des Jobs für die Akte: die aktive, sonst die zuletzt verlassene.
     */
    public function gangIdForJob(string $jobId): ?string
    {
        if (!Uuid::isValid($jobId)) {
            return null;
        }
        $id = $this->connection->fetchOne(
            'SELECT LOWER(HEX(gang_id)) FROM ld_opus_gang_job WHERE job_id = :id ORDER BY (left_at IS NULL) DESC, joined_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes($jobId)],
        );

        return \is_string($id) ? $id : null;
    }

    /**
     * @return array<string, mixed>|null Zeile aus ld_opus_gang (IDs hex)
     */
    public function row(string $gangId, bool $forUpdate = false): ?array
    {
        if (!Uuid::isValid($gangId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(order_id)) AS order_id, LOWER(HEX(order_version_id)) AS order_version_id, number, counter,
                    status, LOWER(HEX(station_id)) AS station_id, material_key, material_match, material_label, laminate_key, laminate_label, note, revision,
                    created_by_type, LOWER(HEX(created_by_id)) AS created_by_id, created_by_name, closed_at, created_at
             FROM ld_opus_gang WHERE id = :id' . ($forUpdate ? ' FOR UPDATE' : ''),
            ['id' => Uuid::fromHexToBytes($gangId)],
        );

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>> Mitglieder (auch verlassene), nach Beitritt
     */
    public function memberRows(string $gangId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(job_id)) AS job_id, area_sqm, share, joined_at, left_at, left_reason
             FROM ld_opus_gang_job WHERE gang_id = :id ORDER BY joined_at, created_at',
            ['id' => Uuid::fromHexToBytes($gangId)],
        );
    }

    /**
     * @param list<string> $jobIds
     */
    public function loadJobs(array $jobIds, Context $context): OpusJobCollection
    {
        if ($jobIds === []) {
            return new OpusJobCollection();
        }
        $criteria = new Criteria(array_values(array_unique($jobIds)));
        $criteria->addAssociation('steps.station');
        $criteria->addAssociation('steps.process');
        $criteria->addAssociation('orderLineItem');

        /** @var OpusJobCollection $jobs */
        $jobs = $context->scope(Context::SYSTEM_SCOPE, fn (Context $ctx) => $this->ldOpusJobRepository->search($criteria, $ctx)->getEntities());

        return $jobs;
    }

    /**
     * Sammelform in Vertragsform (admin-gang.schema.json#/$defs/gang).
     *
     * @return array<string, mixed>|null
     */
    public function format(string $gangId, Context $context): ?array
    {
        $gang = $this->row($gangId);
        if ($gang === null) {
            return null;
        }
        $members = $this->memberRows($gangId);
        $jobs = $this->loadJobs(array_column($members, 'job_id'), $context);
        $visible = $this->stationAccess->workStationIds($context);

        $formatted = [];
        $active = [];
        $area = 0.0;
        $areaKnown = true;
        foreach ($members as $m) {
            $job = $jobs->get($m['job_id']);
            if ($job === null) {
                continue;
            }
            $isActive = $m['left_at'] === null;
            $sorted = StepFlow::sorted($job->getSteps() ?? []);
            $current = \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true) ? null : StepFlow::current($sorted);
            $ready = StepFlow::readiness($sorted);
            $formatted[] = [
                'jobId' => $job->getId(),
                'jobNumber' => $job->getJobNumber(),
                'baseNumber' => $job->getBaseNumber(),
                'lineItem' => self::lineItem($job),
                'areaSqm' => $m['area_sqm'] !== null ? round((float) $m['area_sqm'], 4) : null,
                'share' => round((float) $m['share'], 4),
                'joinedAt' => OpusTime::dateTime(self::utc($m['joined_at'])),
                'leftAt' => OpusTime::dateTime(self::utc($m['left_at'])),
                'leftReason' => $m['left_reason'],
                'jobStatus' => $job->getStatus(),
                'currentStation' => $current?->getStation() ? self::stationBrief($current->getStation()) : null,
                'currentStepId' => $current?->getId(),
                'currentStepStatus' => $current?->getStatus(),
                'currentStepReady' => $current !== null && ($ready[$current->getId()] ?? false),
            ];
            if ($isActive) {
                $active[] = ['job' => $job, 'current' => $current, 'ready' => $current !== null && ($ready[$current->getId()] ?? false)];
                if ($m['area_sqm'] === null) {
                    $areaKnown = false;
                } else {
                    $area += (float) $m['area_sqm'];
                }
            }
        }

        $open = $gang['status'] === self::OPEN;
        // 0.25: Bestellungen der aktiven Mitglieder (Leitbestellung zuerst); ohne aktive Mitglieder die aller Mitglieder
        $orderJobs = array_column($active, 'job');
        if ($orderJobs === []) {
            $orderJobs = array_values(array_filter(array_map(static fn ($m) => $jobs->get($m['job_id']), $members)));
        }
        $orders = $this->orders($gang['order_id'], $orderJobs);

        $result = [
            'id' => $gang['id'],
            'number' => (string) $gang['number'],
            'status' => (string) $gang['status'],
            'revision' => (int) $gang['revision'],
            'order' => ['id' => $gang['order_id'], 'orderNumber' => $this->orderNumber($gang['order_id'], $gang['order_version_id'])],
            'material' => self::pair($gang['material_key'], $gang['material_label']),
            'laminate' => self::pair($gang['laminate_key'], $gang['laminate_label']),
            'areaSqm' => $areaKnown && $active !== [] ? round($area, 4) : null,
            'note' => $gang['note'],
            'createdAt' => OpusTime::dateTime(self::utc($gang['created_at'])),
            'createdBy' => ['type' => (string) $gang['created_by_type'], 'name' => (string) ($gang['created_by_name'] ?? ''), 'userId' => $gang['created_by_id']],
            'closedAt' => OpusTime::dateTime(self::utc($gang['closed_at'])),
            'members' => $formatted,
            'stations' => $open ? self::stations($active, $visible) : [],
            'allowedActions' => $open ? ['add', 'leave', 'dissolve'] : [],
        ];
        if ($orders !== []) {
            $result = \array_slice($result, 0, 5, true) + ['orders' => $orders] + $result;
        }

        return $result;
    }

    /**
     * 0.25: Bestellungen einer Gruppe von Jobs (admin-gang.schema.json#/$defs/gangOrders) – je Bestellung die Zahl der
     * Jobs, die Leitbestellung zuerst (wenn sie dabei ist), danach nach Bestellnummer.
     *
     * @param iterable<OpusJobEntity> $jobs
     *
     * @return list<array{id: string, orderNumber: ?string, jobCount: int}>
     */
    public function orders(?string $leadOrderId, iterable $jobs): array
    {
        $counts = [];
        foreach ($jobs as $job) {
            $counts[$job->getOrderId()] = ($counts[$job->getOrderId()] ?? 0) + 1;
        }
        $numbers = $this->orderNumbers(array_keys($counts));
        $result = [];
        foreach ($counts as $id => $count) {
            $result[] = ['id' => $id, 'orderNumber' => $numbers[$id] ?? null, 'jobCount' => $count];
        }
        usort($result, static function (array $a, array $b) use ($leadOrderId): int {
            if (($a['id'] === $leadOrderId) !== ($b['id'] === $leadOrderId)) {
                return $a['id'] === $leadOrderId ? -1 : 1;
            }
            if (($a['orderNumber'] === null) !== ($b['orderNumber'] === null)) {
                return $a['orderNumber'] === null ? 1 : -1;
            }

            return strnatcmp((string) $a['orderNumber'], (string) $b['orderNumber']) ?: strcmp($a['id'], $b['id']);
        });

        return $result;
    }

    /**
     * 0.25 (Warnung, kein Verbot): Jobs aus mehreren Bestellungen, deren Termine mehr als einen Arbeitstag auseinanderliegen
     * oder von denen nur ein Teil Express ist. Termin einer Bestellung = frühester Termin ihrer Jobs, Express = einer ihrer
     * Jobs ist Express. Arbeitstage = Montag bis Freitag (ohne Feiertage).
     *
     * @param iterable<OpusJobEntity> $jobs
     *
     * @return list<string>
     */
    public function dueWarnings(iterable $jobs, bool $german = true): array
    {
        $byOrder = [];
        foreach ($jobs as $job) {
            $id = $job->getOrderId();
            $byOrder[$id] ??= ['due' => null, 'express' => false];
            $due = $job->getDueAt() !== null
                ? \DateTimeImmutable::createFromInterface($job->getDueAt())->setTimezone(OpusTime::zone())->setTime(0, 0)
                : null;
            if ($due !== null && ($byOrder[$id]['due'] === null || $due < $byOrder[$id]['due'])) {
                $byOrder[$id]['due'] = $due;
            }
            $byOrder[$id]['express'] = $byOrder[$id]['express'] || $job->isExpress();
        }
        if (\count($byOrder) < 2) {
            return [];
        }
        $numbers = $this->orderNumbers(array_keys($byOrder));
        $name = static fn (string $id) => $numbers[$id] ?? substr($id, 0, 8);
        $warnings = [];

        $dated = array_filter($byOrder, static fn ($o) => $o['due'] !== null);
        uasort($dated, static fn ($a, $b) => $a['due'] <=> $b['due']);
        if (\count($dated) >= 2 && self::workdaysBetween(reset($dated)['due'], end($dated)['due']) > 1) {
            $parts = [];
            foreach ($dated as $id => $o) {
                $parts[] = $german ? $name($id) . ' bis ' . $o['due']->format('d.m.') : $name($id) . ' by ' . $o['due']->format('d/m');
            }
            foreach (array_diff_key($byOrder, $dated) as $id => $o) {
                $parts[] = $name($id) . ($german ? ' ohne Termin' : ' without due date');
            }
            $warnings[] = $german
                ? 'Unterschiedliche Termine: ' . implode(', ', $parts) . ' – die Sammelform richtet sich nach dem frühesten.'
                : 'Different due dates: ' . implode(', ', $parts) . ' – the gang form follows the earliest.';
        }

        $express = array_keys(array_filter($byOrder, static fn ($o) => $o['express']));
        if ($express !== [] && \count($express) < \count($byOrder)) {
            $others = array_keys(array_filter($byOrder, static fn ($o) => !$o['express']));
            $warnings[] = $german
                ? \sprintf('Nur ein Teil ist Express: %s Express, %s nicht – die Sammelform richtet sich nach dem eiligsten.', implode(', ', array_map($name, $express)), implode(', ', array_map($name, $others)))
                : \sprintf('Only part is express: %s express, %s not – the gang form follows the most urgent.', implode(', ', array_map($name, $express)), implode(', ', array_map($name, $others)));
        }

        return $warnings;
    }

    /**
     * Arbeitstage (Mo–Fr) nach $from bis einschließlich $to.
     */
    private static function workdaysBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $days = 0;
        for ($d = $from->modify('+1 day'); $d <= $to; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') <= 5) {
                ++$days;
            }
        }

        return $days;
    }

    /**
     * 0.25 (Laufzettel): je Job Bestellnummer, Kunde und Termin.
     *
     * @param list<string> $jobIds
     *
     * @return array<string, array{orderId: string, orderNumber: ?string, customer: string, dueAt: ?\DateTimeImmutable, express: bool}>
     */
    public function orderInfoForJobs(array $jobIds): array
    {
        $jobIds = array_values(array_filter($jobIds, [Uuid::class, 'isValid']));
        if ($jobIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(j.id)) AS job_id, LOWER(HEX(j.order_id)) AS order_id, o.order_number, j.due_at, j.express,
                    oc.first_name, oc.last_name, oc.company
             FROM ld_opus_job j
             LEFT JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id
             WHERE j.id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($jobIds)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($rows as $row) {
            $name = trim(((string) $row['first_name']) . ' ' . ((string) $row['last_name']));
            $company = (string) ($row['company'] ?? '');
            $result[$row['job_id']] = [
                'orderId' => $row['order_id'],
                'orderNumber' => $row['order_number'] !== null ? (string) $row['order_number'] : null,
                'customer' => $company !== '' ? ($name !== '' ? $company . ' · ' . $name : $company) : $name,
                'dueAt' => self::utc($row['due_at']),
                'express' => (bool) $row['express'],
            ];
        }

        return $result;
    }

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, string> Bestell-ID → Bestellnummer
     */
    private function orderNumbers(array $orderIds): array
    {
        $orderIds = array_values(array_filter($orderIds, [Uuid::class, 'isValid']));
        if ($orderIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(id)), MAX(order_number) FROM `order` WHERE id IN (:ids) GROUP BY id',
            ['ids' => Uuid::fromHexToBytesList($orderIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        return array_map('strval', array_filter($rows, static fn ($n) => $n !== null));
    }

    /**
     * queueItem.gang (admin-gang.schema.json#/$defs/gangQueue) aus Sicht einer Maschine.
     *
     * @param array{gangId: string, number: string, status: string, revision: int, share: float, jobCount: int} $active
     *
     * @return array<string, mixed>
     */
    public function queueGang(array $active, string $stationId, Context $context): array
    {
        $here = 0;
        $actions = [];
        $gang = $this->format($active['gangId'], $context);
        foreach ($gang['stations'] ?? [] as $station) {
            if ($station['station']['id'] === strtolower($stationId)) {
                $here = \count($station['jobIds']);
                $actions = $station['allowedActions'];
            }
        }

        return [
            'id' => $active['gangId'],
            'number' => $active['number'],
            'status' => $active['status'],
            'revision' => $active['revision'],
            'jobCount' => max(1, $active['jobCount']),
            'here' => $here,
            'share' => $active['share'],
            'allowedActions' => $actions,
        ];
    }

    /**
     * Je Maschine, an der aktive Mitglieder gerade stehen: Jobs, angehaltene Jobs, gemeinsame Aktionen.
     *
     * @param list<array{job: OpusJobEntity, current: mixed, ready: bool}> $active
     * @param list<string>|null                                          $visible
     *
     * @return list<array<string, mixed>>
     */
    private static function stations(array $active, ?array $visible): array
    {
        $byStation = [];
        foreach ($active as $a) {
            $step = $a['current'];
            if ($step === null || $step->getStationId() === null || $step->getStation() === null) {
                continue;
            }
            $sid = $step->getStationId();
            $byStation[$sid] ??= ['station' => self::stationBrief($step->getStation()), 'code' => $step->getStation()->getCode(), 'jobIds' => [], 'blockedJobIds' => [], 'startable' => 0, 'finishable' => 0];
            $byStation[$sid]['jobIds'][] = $a['job']->getId();
            match (true) {
                $step->getStatus() === StepStatus::BLOCKED => $byStation[$sid]['blockedJobIds'][] = $a['job']->getId(),
                $step->getStatus() === StepStatus::IN_PROGRESS => $byStation[$sid]['finishable']++,
                $step->getStatus() === StepStatus::WAITING && $a['ready'] => [$byStation[$sid]['startable']++, $byStation[$sid]['finishable']++],
                default => null,
            };
        }
        $result = [];
        foreach ($byStation as $sid => $s) {
            $actions = [];
            $allowed = $s['code'] !== StationCode::SHIPPING && $s['blockedJobIds'] === [] && ($visible === null || \in_array(strtolower($sid), $visible, true));
            if ($allowed && $s['startable'] > 0) {
                $actions[] = 'gangStart';
            }
            if ($allowed && $s['finishable'] > 0) {
                $actions[] = 'gangFinish';
            }
            $result[] = ['station' => $s['station'], 'jobIds' => $s['jobIds'], 'blockedJobIds' => $s['blockedJobIds'], 'allowedActions' => $actions];
        }

        return $result;
    }

    /**
     * 0.32: Material und Laminat, wie sie jetzt gelten (am Schritt, an dem der Auftrag liegt), mit Vergleichsschlüssel.
     *
     * @return array{material: array{key: string, label: string}|null, match: ?string, laminate: array{key: string, label: string}|null}
     */
    public function sheet(OpusJobEntity $job): array
    {
        $current = $this->current->material($job, StepFlow::current(StepFlow::sorted($job->getSteps() ?? [])));
        $changed = $current !== null && $current['ordered'] !== null;

        return [
            'material' => $current !== null ? ['key' => $current['key'], 'label' => $current['label']] : null,
            'match' => $changed ? $current['key'] : self::materialMatch($job),
            'laminate' => $this->current->changedLaminate($job) ?? self::laminate($job),
        ];
    }

    /**
     * 0.32: gleiches Material? Unbekannt passt zu allem (nur Hinweis). Ein im Weg eingetragenes Material hat keine ID aus dem
     * Konfigurator und zählt als gleich, wenn der Name übereinstimmt.
     */
    public static function sameMaterial(?string $matchA, ?string $labelA, ?string $matchB, ?string $labelB): bool
    {
        if ($matchA === null || $matchB === null || $matchA === $matchB) {
            return true;
        }

        return (str_starts_with($matchA, 'text:') || str_starts_with($matchB, 'text:'))
            && $labelA !== null && $labelB !== null && mb_strtolower(trim($labelA)) === mb_strtolower(trim($labelB));
    }

    /** Einrichtung (Regeln) neu lesen */
    public function resetConfiguration(): void
    {
        $this->current->reset();
    }

    /**
     * @return array{key: string, label: string}|null bestelltes Material aus dem Schnappschuss am Job
     */
    public static function material(OpusJobEntity $job): ?array
    {
        $m = ($job->getConfiguration() ?? [])['material'] ?? null;

        return \is_array($m) && isset($m['key']) && $m['key'] !== '' ? ['key' => (string) $m['key'], 'label' => (string) ($m['label'] ?? $m['key'])] : null;
    }

    /**
     * Vergleichsschlüssel des Materials: Mensuras material.id (ändert sich nie), sonst der technische Name.
     */
    public static function materialMatch(OpusJobEntity $job): ?string
    {
        $config = $job->getConfiguration() ?? [];
        $id = $config['mensura']['material']['id'] ?? null;
        if (\is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1 && trim($id, '0') !== '') {
            return 'id:' . strtolower($id);
        }
        $m = self::material($job);

        return $m !== null ? 'key:' . $m['key'] : null;
    }

    /**
     * Laminat/Veredelung aus den Optionsgruppen LAMINATE_GROUPS; eine fehlende Gruppe oder ein Wert wie „kein-laminat“,
     * „keine“, „ohne“ gilt als „keine“. null nur ohne Mensura-Schnappschuss (unbekannt).
     *
     * @return array{key: string, label: string}|null
     */
    public static function laminate(OpusJobEntity $job): ?array
    {
        $config = $job->getConfiguration() ?? [];
        if (($config['material'] ?? null) === null && ($config['options'] ?? []) === []) {
            return null;
        }
        $keys = [];
        $labels = [];
        $noneLabels = [];
        foreach ($config['options'] ?? [] as $o) {
            if (!\is_array($o) || !\in_array($o['group'] ?? null, self::LAMINATE_GROUPS, true)) {
                continue;
            }
            $value = strtolower(trim((string) ($o['value'] ?? '')));
            $label = (string) ($o['valueLabel'] ?? $o['value'] ?? '');
            if (self::isNone($value)) {
                $noneLabels[] = $label;
                continue;
            }
            $keys[$o['group']] = $o['group'] . ':' . $value;
            $labels[$o['group']] = $label;
        }
        if ($keys === []) {
            return ['key' => self::NO_LAMINATE, 'label' => $noneLabels[0] ?? 'ohne'];
        }
        ksort($keys);
        ksort($labels);

        return ['key' => implode('|', $keys), 'label' => implode(', ', $labels)];
    }

    /**
     * Testtag 15.12. (A6): Weiterverarbeitung = die Prozesse der offenen Schritte **hinter** dem aktuellen Schritt, in der
     * Reihenfolge der Route (z. B. „Laminieren → Plotten → Entgittern → Verpackung“). Die Route entsteht aus der Konfiguration
     * (Schnitt, Konturschnitt, Übertragungspapier …), darum trennt der Vergleich Jobs mit anderer Weiterverarbeitung. Verglichen
     * werden Prozesse, nicht Maschinen: ob ein Job später an Plotter A oder B geht, spielt für den Bogen keine Rolle.
     * Ohne Prozess zählt die Station. null nur ohne aktuellen Schritt.
     *
     * @return array{key: string, label: string}|null
     */
    public static function finishing(OpusJobEntity $job, bool $german = true): ?array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $current = StepFlow::current($sorted);
        if ($current === null) {
            return null;
        }
        $keys = [];
        $labels = [];
        $after = false;
        foreach ($sorted as $step) {
            if ($step->getId() === $current->getId()) {
                $after = true;
                continue;
            }
            if (!$after || \in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                continue;
            }
            $process = $step->getProcess();
            $keys[] = $step->getProcessId() !== null ? 'p:' . $step->getProcessId() : 's:' . $step->getStationId();
            $labels[] = $process !== null
                ? (!$german && $process->getNameEn() ? $process->getNameEn() : $process->getName())
                : ($step->getStation()?->getName() ?? '?');
        }

        return ['key' => implode('>', $keys), 'label' => $labels === [] ? ($german ? 'keine' : 'none') : implode(' → ', $labels)];
    }

    private static function isNone(string $value): bool
    {
        return $value === '' || \in_array($value, ['keine', 'kein', 'ohne', 'none', 'no'], true) || str_starts_with($value, 'kein-') || str_starts_with($value, 'ohne-');
    }

    /**
     * Fläche in m²: Mensuras area.total, sonst Breite × Höhe × Menge, sonst null.
     */
    public static function area(OpusJobEntity $job): ?float
    {
        $config = $job->getConfiguration() ?? [];
        $total = $config['mensura']['area']['total'] ?? null;
        if (is_numeric($total) && (float) $total > 0) {
            return round((float) $total, 4);
        }
        $w = $config['format']['widthMm'] ?? null;
        $h = $config['format']['heightMm'] ?? null;
        $q = $job->getQuantity() ?? $job->getOrderLineItem()?->getQuantity();
        if (is_numeric($w) && is_numeric($h) && $q !== null && $q > 0) {
            return round((float) $w * (float) $h * $q / 1_000_000, 4);
        }

        return null;
    }

    /**
     * Anteile nach Fläche, vier Nachkommastellen, Summe 1 (der letzte nimmt den Rest); fehlt eine Fläche: gleich verteilt.
     *
     * @param array<string, ?float> $areas Job-ID → Fläche
     *
     * @return array<string, float>
     */
    public static function shares(array $areas): array
    {
        if ($areas === []) {
            return [];
        }
        $n = \count($areas);
        $sum = array_sum(array_map(static fn ($a) => (float) $a, $areas));
        $equal = \in_array(null, $areas, true) || $sum <= 0;
        $result = [];
        $given = 0.0;
        $i = 0;
        foreach ($areas as $jobId => $a) {
            ++$i;
            if ($i === $n) {
                $result[$jobId] = round(max(0.0, 1 - $given), 4);
                break;
            }
            $share = round($equal ? 1 / $n : (float) $a / $sum, 4);
            $result[$jobId] = $share;
            $given += $share;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public static function lineItem(OpusJobEntity $job): array
    {
        $config = $job->getConfiguration() ?? [];
        $line = $job->getOrderLineItem();

        return [
            'id' => $job->getOrderLineItemId(),
            'position' => $line?->getPosition() ?: null,
            'label' => $job->getLabel() ?? $line?->getLabel() ?? '',
            'quantity' => max(0, $job->getQuantity() ?? $line?->getQuantity() ?? 0),
            'format' => isset($config['format']['widthMm'], $config['format']['heightMm'])
                ? ['widthMm' => $config['format']['widthMm'], 'heightMm' => $config['format']['heightMm']]
                : null,
        ];
    }

    /**
     * @return array{id: string, name: string, shortName: string, color: ?string, icon: ?string}
     */
    public static function stationBrief(object $station): array
    {
        return [
            'id' => $station->getId(),
            'name' => $station->getName(),
            'shortName' => $station->getShortName(),
            'color' => StationReader::color($station->getColor()),
            'icon' => StationReader::icon($station->getIcon()),
        ];
    }

    public function orderNumber(string $orderId, string $versionId): ?string
    {
        $n = $this->connection->fetchOne(
            'SELECT order_number FROM `order` WHERE id = :id AND version_id = :v',
            ['id' => Uuid::fromHexToBytes($orderId), 'v' => Uuid::fromHexToBytes($versionId)],
        );

        return \is_string($n) ? $n : null;
    }

    /**
     * @return array{key: string, label: string}|null
     */
    private static function pair(?string $key, ?string $label): ?array
    {
        return $key !== null && $key !== '' ? ['key' => $key, 'label' => $label ?? $key] : null;
    }

    private static function utc(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) && $value !== '' ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }
}
