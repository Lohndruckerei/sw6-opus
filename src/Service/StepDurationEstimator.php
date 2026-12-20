<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;

/**
 * Vertrag 0.29 (W3): geschätzte Dauer der offenen Schritte für Ordos Termin-Ampel.
 *
 * Median der letzten 30 Tage an der Station (mindestens MIN_SAMPLES Werte), sonst des Prozesses über alle Maschinen,
 * sonst Vorgabe. Bearbeitung = Start bis Fertig (ohne „Fertig ohne Start“), Durchlauf = dran (ready_at) bis Fertig,
 * wie die Kennzahlen (admin-metrics). Die Mediane werden je Anfrage einmal gelesen (eine Abfrage).
 * Keine Arbeitstage, kein Kalender: das rechnet Ordo.
 */
class StepDurationEstimator
{
    public const DAYS = 30;
    public const MIN_SAMPLES = 5;
    public const DEFAULT_WORK = 3600;
    public const DEFAULT_THROUGH = 14400;

    /** @var array{station: array<string, array{work: list<int>, through: list<int>}>, process: array<string, array{work: list<int>, through: list<int>}>}|null */
    private ?array $samples = null;

    private int $loadedAt = 0;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<OpusJobStepEntity> $sorted Schritte des Jobs in Reihenfolge
     *
     * @return array{steps: list<array<string, mixed>>, workSeconds: int, throughSeconds: int}
     */
    public function remaining(array $sorted, ?\DateTimeInterface $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $steps = [];
        $work = 0;
        $through = 0;
        foreach ($sorted as $step) {
            if (!\in_array($step->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED], true)) {
                continue;
            }
            $estimate = $this->estimate($step->getStationId(), $step->getProcessId());
            $stepWork = $estimate['work'];
            if ($step->getStatus() === StepStatus::IN_PROGRESS && $step->getStartedAt() !== null) {
                $stepWork = max(0, $stepWork - ($now->getTimestamp() - $step->getStartedAt()->getTimestamp()));
            }
            $station = $step->getStation();
            $steps[] = [
                'stepId' => $step->getId(),
                'processLabel' => (string) ($step->getProcess()?->getName() ?? $station?->getName() ?? ''),
                'station' => $station !== null ? ['id' => $station->getId(), 'name' => $station->getName(), 'shortName' => $station->getShortName()] : null,
                'status' => $step->getStatus(),
                'workSeconds' => $stepWork,
                'throughSeconds' => $estimate['through'],
                'basis' => $estimate['basis'],
                'samples' => $estimate['samples'],
            ];
            $work += $stepWork;
            $through += $estimate['through'];
        }

        return ['steps' => $steps, 'workSeconds' => $work, 'throughSeconds' => $through];
    }

    /**
     * @return array{work: int, through: int, basis: string, samples: int}
     */
    public function estimate(?string $stationId, ?string $processId): array
    {
        // kurz zwischengespeichert (5 Minuten), auch in langlebigen Prozessen nicht veraltet
        if ($this->samples === null || time() - $this->loadedAt > 300) {
            $this->samples = $this->load();
            $this->loadedAt = time();
        }
        $samples = $this->samples;
        foreach ([['station', $stationId], ['process', $processId]] as [$basis, $id]) {
            $values = $id !== null ? ($samples[$basis][strtolower($id)] ?? null) : null;
            if ($values !== null && \count($values['through']) >= self::MIN_SAMPLES) {
                return [
                    // Bearbeitung kann fehlen („Fertig ohne Start“): dann Durchlauf als obere Schätzung
                    'work' => $values['work'] !== [] ? self::median($values['work']) : self::median($values['through']),
                    'through' => self::median($values['through']),
                    'basis' => $basis,
                    'samples' => \count($values['through']),
                ];
            }
        }

        return ['work' => self::DEFAULT_WORK, 'through' => self::DEFAULT_THROUGH, 'basis' => 'default', 'samples' => 0];
    }

    /**
     * @param list<int> $values
     */
    public static function median(array $values): int
    {
        sort($values);
        $n = \count($values);
        if ($n === 0) {
            return 0;
        }
        $mid = intdiv($n, 2);

        return $n % 2 === 1 ? $values[$mid] : intdiv($values[$mid - 1] + $values[$mid], 2);
    }

    /**
     * @return array{station: array<string, array{work: list<int>, through: list<int>}>, process: array<string, array{work: list<int>, through: list<int>}>}
     */
    private function load(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(station_id)) AS station_id, LOWER(HEX(process_id)) AS process_id,
                    TIMESTAMPDIFF(SECOND, ready_at, finished_at) AS through_s,
                    IF(started_at IS NULL OR started_at = finished_at, NULL, TIMESTAMPDIFF(SECOND, started_at, finished_at)) AS work_s
             FROM ld_opus_job_step
             WHERE status = :done AND finished_at >= :start AND ready_at IS NOT NULL AND ready_at <= finished_at',
            ['done' => StepStatus::DONE, 'start' => (new \DateTimeImmutable('-' . self::DAYS . ' days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v')],
        );
        $out = ['station' => [], 'process' => []];
        foreach ($rows as $row) {
            foreach (['station' => $row['station_id'], 'process' => $row['process_id']] as $basis => $id) {
                if ($id === null || $id === '') {
                    continue;
                }
                $out[$basis][$id] ??= ['work' => [], 'through' => []];
                $out[$basis][$id]['through'][] = (int) $row['through_s'];
                if ($row['work_s'] !== null) {
                    $out[$basis][$id]['work'][] = (int) $row['work_s'];
                }
            }
        }

        return $out;
    }
}
