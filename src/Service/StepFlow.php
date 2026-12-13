<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;

/**
 * Regeln des Ablaufs innerhalb eines Jobs (Vertrag 0.1, Punkte 1–3). Arbeitet auf den nach Position
 * sortierten Schritten und ändert nichts.
 */
final class StepFlow
{
    private function __construct()
    {
    }

    /**
     * @param iterable<OpusJobStepEntity> $steps
     *
     * @return list<OpusJobStepEntity>
     */
    public static function sorted(iterable $steps): array
    {
        $list = [];
        foreach ($steps as $step) {
            $list[] = $step;
        }
        usort($list, static fn (OpusJobStepEntity $a, OpusJobStepEntity $b) => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);

        return $list;
    }

    /**
     * ready = alle früheren Schritte done oder skipped.
     *
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array<string, bool> Schritt-ID → ready
     */
    public static function readiness(array $sorted): array
    {
        $ready = [];
        $allBeforeCompleted = true;
        foreach ($sorted as $step) {
            $ready[$step->getId()] = $allBeforeCompleted;
            if (!\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                $allBeforeCompleted = false;
            }
        }

        return $ready;
    }

    /**
     * Wo der Job gerade liegt: Schritt in Arbeit, sonst gesperrter, sonst erster wartender, der dran ist.
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    public static function current(array $sorted): ?OpusJobStepEntity
    {
        $ready = self::readiness($sorted);
        foreach ([StepStatus::IN_PROGRESS, StepStatus::BLOCKED] as $status) {
            foreach ($sorted as $step) {
                if ($step->getStatus() === $status) {
                    return $step;
                }
            }
        }
        foreach ($sorted as $step) {
            if ($step->getStatus() === StepStatus::WAITING && $ready[$step->getId()]) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Nächster offener Schritt nach dem angegebenen (übersprungene und fertige zählen nicht).
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    public static function next(array $sorted, string $stepId): ?OpusJobStepEntity
    {
        $after = false;
        foreach ($sorted as $step) {
            if ($after && !\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                return $step;
            }
            if ($step->getId() === $stepId) {
                $after = true;
            }
        }

        return null;
    }

    /**
     * Letzter noch nicht erledigter Schritt vor dem angegebenen (für „noch nicht dran“).
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    public static function blockingPrevious(array $sorted, string $stepId): ?OpusJobStepEntity
    {
        $found = null;
        foreach ($sorted as $step) {
            if ($step->getId() === $stepId) {
                return $found;
            }
            if (!\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                $found ??= $step;
            }
        }

        return $found;
    }

    /**
     * Jobstatus aus den Schritten (Vertrag Punkt 2). cancelled bleibt cancelled.
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    public static function jobStatus(array $sorted, string $currentJobStatus): string
    {
        if ($currentJobStatus === JobStatus::CANCELLED) {
            return JobStatus::CANCELLED;
        }
        if ($sorted === []) {
            return JobStatus::WAITING;
        }
        $statuses = array_map(static fn (OpusJobStepEntity $s) => $s->getStatus(), $sorted);
        if (\in_array(StepStatus::BLOCKED, $statuses, true)) {
            return JobStatus::BLOCKED;
        }
        if (array_diff($statuses, StepStatus::COMPLETED) === []) {
            return JobStatus::DONE;
        }
        if (\in_array(StepStatus::IN_PROGRESS, $statuses, true) || \in_array(StepStatus::DONE, $statuses, true)) {
            return JobStatus::IN_PROGRESS;
        }

        return JobStatus::WAITING;
    }

    /**
     * Produktion gestartet = ein Schritt nach der Datenprüfung (Station mit code data_check) wurde begonnen
     * (INTEGRATION „Proba → Opus“, Rückmeldung). Ab dann tauscht Proba Dateien nur noch über die Klärung.
     *
     * @param list<OpusJobStepEntity> $sorted
     */
    public static function productionStartedAt(array $sorted): ?\DateTimeInterface
    {
        $first = null;
        foreach ($sorted as $step) {
            if ($step->getStation()?->getCode() === StationCode::DATA_CHECK || $step->getStartedAt() === null) {
                continue;
            }
            if ($first === null || $step->getStartedAt() < $first) {
                $first = $step->getStartedAt();
            }
        }

        return $first;
    }

    /**
     * Erlaubte Aktionen nach Status und ready, ohne Rechteprüfung (die macht der Controller).
     *
     * @return list<string>
     */
    public static function allowedActions(OpusJobStepEntity $step, bool $ready, string $jobStatus): array
    {
        if ($jobStatus === JobStatus::CANCELLED) {
            return [];
        }

        // 0.7: ohne Maschine weder start, finish noch block; assignStation (Planer) bei wartenden Schritten
        // 0.8: reroute vom Schritt, an dem der Job gerade ist (nicht ohne Maschine, nicht bei Datentausch)
        return match (true) {
            $step->getStatus() === StepStatus::WAITING && $step->getStationId() === null => ['skip', 'move', 'assignStation'],
            $step->getStatus() === StepStatus::WAITING && $ready => ['start', 'finish', 'block', 'skip', 'move', 'assignStation', 'reroute'],
            $step->getStatus() === StepStatus::WAITING => ['skip', 'move', 'assignStation'],
            $step->getStatus() === StepStatus::IN_PROGRESS => ['finish', 'block', 'reroute'],
            $step->getStatus() === StepStatus::BLOCKED => match ($step->getBlockReasonCode()) {
                BlockReason::EXCHANGE => [],
                // 0.18: in Ordo angehalten – nur Ordo setzt fort, Umleiten bleibt
                BlockReason::ORDO_HOLD => ['reroute'],
                default => ['unblock', 'reroute'],
            },
            default => [],
        };
    }

    /**
     * Aktionen am Job (0.3): addStep solange nicht fertig/storniert, ticket solange nicht storniert.
     *
     * @return list<string>
     */
    public static function jobActions(string $jobStatus): array
    {
        return match ($jobStatus) {
            JobStatus::CANCELLED => [],
            JobStatus::DONE => ['ticket', 'replacement'], // 0.14: Ersatz auch nach Abschluss (Fehldruck fällt später auf)
            default => ['addStep', 'ticket', 'replacement'],
        };
    }
}
