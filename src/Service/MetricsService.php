<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Shopware\Core\Framework\Context;

/**
 * Kennzahlen der Produktion (Fahrplan 5, Vertrag 0.4 admin-metrics.schema.json#/$defs/metricsResponse):
 * Durchlaufzeit je Station (Warte- und Bearbeitungszeit), Termintreue der Jobs, Halte nach Grund, Tageswerte.
 *
 * - Nur lesend und nur aus vorhandenen Daten (Schritte, Jobs, Protokoll), keine Preise.
 * - Zeitraum in ganzen Tagen in Europe/Berlin; gespeichert ist UTC.
 * - Gezählt wird, was im Zeitraum fertig bzw. übersprungen wurde (Schritt, Job) oder angehalten wurde (Halt).
 * - Dauern in ganzen Sekunden mit Mittel, Median und 90 %-Wert (Rang-Methode).
 */
class MetricsService
{
    public const DEFAULT_DAYS = 30;
    public const MAX_DAYS = 366;

    private const UTC = 'Y-m-d H:i:s.v';

    private const EMPTY_STATION = ['finished' => 0, 'withoutStart' => 0, 'skipped' => 0, 'through' => [], 'wait' => [], 'work' => [], 'blocks' => [], 'reasons' => []];

    public function __construct(
        private readonly Connection $connection,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array<string, mixed> metricsResponse
     */
    public function summary(?string $from, ?string $to, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        [$fromDay, $toDay, $days] = $this->period($from, $to, $german);

        $zone = OpusTime::zone();
        $utc = new \DateTimeZone('UTC');
        $start = $fromDay->setTimezone($utc);
        $end = $toDay->modify('+1 day')->setTimezone($utc);
        $now = OpusTime::now();
        // noch offene Halte zählen bis jetzt, höchstens bis zum Ende des Zeitraums
        $openUntil = $now < $end ? $now : $end;
        $range = ['start' => $start->format(self::UTC), 'end' => $end->format(self::UTC)];

        $dayKeys = [];
        for ($d = $fromDay; $d <= $toDay; $d = $d->modify('+1 day')) {
            $dayKeys[$d->format('Y-m-d')] = ['jobs' => 0, 'onTime' => 0, 'late' => 0, 'steps' => 0, 'lead' => []];
        }
        $dayOf = static fn (string $utcValue): string => (new \DateTimeImmutable($utcValue, $utc))->setTimezone($zone)->format('Y-m-d');
        $seconds = static fn (string $a, string $b): int => max(0, (int) round(((float) (new \DateTimeImmutable($b, $utc))->format('U.v')) - ((float) (new \DateTimeImmutable($a, $utc))->format('U.v'))));

        // Schritte, die im Zeitraum fertig wurden
        $perStation = [];
        $stationOf = function (string $stationId) use (&$perStation): array {
            return $perStation[$stationId] ??= self::EMPTY_STATION;
        };
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(station_id)) AS station_id, ready_at, started_at, finished_at FROM ld_opus_job_step
             WHERE status = :done AND finished_at >= :start AND finished_at < :end',
            $range + ['done' => StepStatus::DONE],
        );
        foreach ($rows as $row) {
            $sid = (string) $row['station_id'];
            $stationOf($sid);
            ++$perStation[$sid]['finished'];
            if (isset($dayKeys[$day = $dayOf((string) $row['finished_at'])])) {
                ++$dayKeys[$day]['steps'];
            }
            $started = $row['started_at'];
            // Durchlaufzeit an der Station: dran bis Fertig, auch bei „Fertig“ ohne „Start“ (Vertrag 0.4, Punkt 8)
            if ($row['ready_at'] !== null && $row['ready_at'] <= $row['finished_at']) {
                $perStation[$sid]['through'][] = $seconds((string) $row['ready_at'], (string) $row['finished_at']);
            }
            // „Fertig“ ohne „Start“ setzt Start = Fertig: Bearbeitungszeit unbekannt
            if ($started === null || $started === $row['finished_at']) {
                ++$perStation[$sid]['withoutStart'];
                continue;
            }
            $perStation[$sid]['work'][] = $seconds((string) $started, (string) $row['finished_at']);
            if ($row['ready_at'] !== null && $row['ready_at'] <= $started) {
                $perStation[$sid]['wait'][] = $seconds((string) $row['ready_at'], (string) $started);
            }
        }

        // übersprungen im Zeitraum (Protokoll)
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(s.station_id)) AS station_id, COUNT(*) AS n FROM ld_opus_log l
             JOIN ld_opus_job_step s ON s.id = l.job_step_id
             WHERE l.action = 'step.skipped' AND l.created_at >= :start AND l.created_at < :end GROUP BY s.station_id",
            $range,
        );
        foreach ($rows as $row) {
            $stationOf((string) $row['station_id']);
            $perStation[(string) $row['station_id']]['skipped'] = (int) $row['n'];
        }

        // Halte, die im Zeitraum begannen; Ende = nächstes step.unblocked desselben Schritts
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(l.job_step_id)) AS step_id, LOWER(HEX(COALESCE(s.station_id, l.station_id))) AS station_id, l.created_at, l.new_value,
                    (SELECT MIN(u.created_at) FROM ld_opus_log u WHERE u.job_step_id = l.job_step_id AND u.action = 'step.unblocked' AND u.created_at > l.created_at) AS unblocked_at
             FROM ld_opus_log l LEFT JOIN ld_opus_job_step s ON s.id = l.job_step_id
             WHERE l.action = 'step.blocked' AND l.job_step_id IS NOT NULL AND l.created_at >= :start AND l.created_at < :end",
            $range,
        );
        $reasons = [];
        foreach ($rows as $row) {
            $value = \is_string($row['new_value']) ? json_decode($row['new_value'], true) : null;
            if (\is_array($value) && ($value['blockReasonCode'] ?? null) === BlockReason::JOB_CANCELLED) {
                continue; // 0.6: Halt beim Abbruch ist kein Problem der Station
            }
            $code = \is_array($value) && \is_string($value['blockReasonCode'] ?? null) && \in_array($value['blockReasonCode'], [...BlockReason::MANUAL, BlockReason::EXCHANGE, BlockReason::DATA_MISSING], true)
                ? $value['blockReasonCode']
                : BlockReason::EXCHANGE; // vor 0.3 hielt nur der Datentausch an
            $until = $row['unblocked_at'] !== null ? (string) $row['unblocked_at'] : $openUntil->format(self::UTC);
            $duration = $seconds((string) $row['created_at'], $until);
            if ($code === BlockReason::DATA_MISSING) {
                $reasons[$code][] = $duration; // 0.14.1: eigener Grund in blockReasons, aber kein Problem der Station
                continue;
            }
            if ($row['station_id'] === null) {
                continue;
            }
            $sid = (string) $row['station_id'];
            $stationOf($sid);
            $perStation[$sid]['blocks'][] = $duration;
            $perStation[$sid]['reasons'][$code][] = $duration;
            $reasons[$code][] = $duration;
        }

        // Jobs, die im Zeitraum fertig wurden
        $jobs = ['finished' => 0, 'onTime' => 0, 'late' => 0, 'withoutDueDate' => 0, 'lead' => [], 'express' => ['finished' => 0, 'onTime' => 0, 'late' => 0, 'withoutDueDate' => 0, 'lead' => []]];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT created_at, finished_at, due_at, express FROM ld_opus_job WHERE status = :done AND finished_at >= :start AND finished_at < :end',
            $range + ['done' => JobStatus::DONE],
        );
        foreach ($rows as $row) {
            $lead = $seconds((string) $row['created_at'], (string) $row['finished_at']);
            $finishedDay = $dayOf((string) $row['finished_at']);
            $onTime = $row['due_at'] === null ? null : $finishedDay <= $dayOf((string) $row['due_at']);
            $express = (bool) $row['express'];
            ++$jobs['finished'];
            $jobs['lead'][] = $lead;
            if ($onTime === null) {
                ++$jobs['withoutDueDate'];
            } else {
                ++$jobs[$onTime ? 'onTime' : 'late'];
            }
            if ($express) {
                ++$jobs['express']['finished'];
                $jobs['express']['lead'][] = $lead;
                ++$jobs['express'][$onTime === null ? 'withoutDueDate' : ($onTime ? 'onTime' : 'late')];
            }
            if (isset($dayKeys[$finishedDay])) {
                ++$dayKeys[$finishedDay]['jobs'];
                $dayKeys[$finishedDay]['lead'][] = $lead;
                if ($onTime !== null) {
                    ++$dayKeys[$finishedDay][$onTime ? 'onTime' : 'late'];
                }
            }
        }

        $stations = [];
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, short_name, position, color, icon, active FROM ld_opus_station ORDER BY position, name') as $row) {
            $sid = (string) $row['id'];
            if (!(bool) $row['active'] && !isset($perStation[$sid])) {
                continue;
            }
            $m = $perStation[$sid] ?? self::EMPTY_STATION;
            $stations[] = [
                'station' => [
                    'id' => $sid,
                    'name' => (string) $row['name'],
                    'shortName' => (string) $row['short_name'],
                    'position' => (int) $row['position'],
                    'color' => $row['color'] !== null && $row['color'] !== '' ? (string) $row['color'] : null,
                    'icon' => $row['icon'] !== null && $row['icon'] !== '' ? (string) $row['icon'] : null,
                    'active' => (bool) $row['active'],
                ],
                'finished' => $m['finished'],
                'finishedWithoutStart' => $m['withoutStart'],
                'skipped' => $m['skipped'],
                'throughTime' => self::stats($m['through']),
                'waitTime' => self::stats($m['wait']),
                'workTime' => self::stats($m['work']),
                'blocked' => [
                    'count' => \count($m['blocks']),
                    'duration' => self::stats($m['blocks']),
                    'byReason' => self::reasons($m['reasons']),
                ],
            ];
        }

        $rate = static fn (int $onTime, int $late): ?float => $onTime + $late === 0 ? null : round($onTime / ($onTime + $late), 4);

        return [
            'period' => ['from' => $fromDay->format('Y-m-d'), 'to' => $toDay->format('Y-m-d'), 'days' => $days, 'timezone' => OpusTime::TIMEZONE],
            'generatedAt' => OpusTime::dateTime($now),
            'jobs' => [
                'finished' => $jobs['finished'],
                'onTime' => $jobs['onTime'],
                'late' => $jobs['late'],
                'withoutDueDate' => $jobs['withoutDueDate'],
                'onTimeRate' => $rate($jobs['onTime'], $jobs['late']),
                'leadTime' => self::stats($jobs['lead']),
                'express' => [
                    'finished' => $jobs['express']['finished'],
                    'onTime' => $jobs['express']['onTime'],
                    'late' => $jobs['express']['late'],
                    'withoutDueDate' => $jobs['express']['withoutDueDate'],
                    'onTimeRate' => $rate($jobs['express']['onTime'], $jobs['express']['late']),
                    'leadTime' => self::stats($jobs['express']['lead']),
                ],
            ],
            'stations' => $stations,
            'blockReasons' => self::reasons($reasons),
            'days' => array_map(
                static fn (string $date, array $d): array => [
                    'date' => $date,
                    'jobsFinished' => $d['jobs'],
                    'onTime' => $d['onTime'],
                    'late' => $d['late'],
                    'stepsFinished' => $d['steps'],
                    'leadTimeAvg' => $d['lead'] === [] ? null : (int) round(array_sum($d['lead']) / \count($d['lead'])),
                ],
                array_keys($dayKeys),
                $dayKeys,
            ),
        ];
    }

    /**
     * Verteilung einer Dauer (durationStats).
     *
     * @param list<int> $values
     *
     * @return array{count: int, avg: ?int, median: ?int, p90: ?int}
     */
    public static function stats(array $values): array
    {
        $n = \count($values);
        if ($n === 0) {
            return ['count' => 0, 'avg' => null, 'median' => null, 'p90' => null];
        }
        sort($values);
        $rank = static fn (float $p): int => $values[max(1, (int) ceil($p * $n)) - 1];

        return ['count' => $n, 'avg' => (int) round(array_sum($values) / $n), 'median' => $rank(0.5), 'p90' => $rank(0.9)];
    }

    /**
     * @param array<string, list<int>> $byCode
     *
     * @return list<array{code: string, count: int, durationTotal: int}> nach Anzahl, dann Dauer
     */
    private static function reasons(array $byCode): array
    {
        $list = [];
        foreach ($byCode as $code => $durations) {
            $list[] = ['code' => (string) $code, 'count' => \count($durations), 'durationTotal' => array_sum($durations)];
        }
        usort($list, static fn (array $a, array $b): int => [$b['count'], $b['durationTotal'], $a['code']] <=> [$a['count'], $a['durationTotal'], $b['code']]);

        return $list;
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: int} Beginn des ersten und des letzten Tags (Europe/Berlin), Anzahl Tage
     */
    private function period(?string $from, ?string $to, bool $german): array
    {
        $zone = OpusTime::zone();
        $parse = static function (?string $value) use ($zone): \DateTimeImmutable|false|null {
            if ($value === null || trim($value) === '') {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value), $zone);

            return $date !== false && $date->format('Y-m-d') === trim($value) ? $date : false;
        };
        $errors = [];
        $toDay = $parse($to);
        $fromDay = $parse($from);
        foreach (['from' => $fromDay, 'to' => $toDay] as $path => $value) {
            if ($value === false) {
                $errors[] = ['path' => $path, 'message' => $german ? 'Datum als JJJJ-MM-TT angeben, z. B. 2026-11-30.' : 'Enter the date as YYYY-MM-DD, e.g. 2026-11-30.'];
            }
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }
        $toDay ??= new \DateTimeImmutable(OpusTime::today(), $zone);
        $fromDay ??= $toDay->modify('-' . (self::DEFAULT_DAYS - 1) . ' days');
        if ($fromDay > $toDay) {
            throw OpusException::validationFailed([['path' => 'from', 'message' => $german ? 'Beginn darf nicht nach dem Ende liegen, z. B. vom 24.11. bis 30.11.2026.' : 'The start must not be after the end.']], $german);
        }
        $days = (int) $fromDay->diff($toDay)->days + 1;
        if ($days > self::MAX_DAYS) {
            throw OpusException::validationFailed([['path' => 'to', 'message' => $german ? 'Zeitraum höchstens 366 Tage, z. B. vom 01.12.2025 bis 30.11.2026.' : 'The period may be at most 366 days.']], $german);
        }

        return [$fromDay, $toDay, $days];
    }
}
