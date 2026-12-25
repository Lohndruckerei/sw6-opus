<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Service\StepFlow;

/**
 * 0.33: Werkzeugkasten „Position bewegen“ für Ersatz-Aufträge (ND, REKLA): `moveButton` und `returnButton` in derselben Form wie
 * von Ordo (Ordo-Vertrag 1.53.7, 5.34.15), weil diese Aufträge dort keine Position haben. Feste Wörter: BEGRIFFE-VERSCHIEBEN.md.
 */
final class ReplacementToolbox
{
    /** Angehalten durch andere: erst dort lösen */
    private const LOCKED = [BlockReason::EXCHANGE, BlockReason::ORDO_HOLD, BlockReason::JOB_CANCELLED];

    /**
     * @param list<OpusJobStepEntity> $sorted
     */
    public static function current(OpusJobEntity $job, array $sorted): ?OpusJobStepEntity
    {
        return \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true) ? null : StepFlow::current($sorted);
    }

    /** Warum sich der Auftrag gerade nicht bewegen lässt; null = geht. */
    public static function stop(?OpusJobStepEntity $current, bool $german): ?string
    {
        if ($current === null) {
            return $german ? 'Dieser Auftrag ist abgeschlossen.' : 'This work order is completed.';
        }
        if ($current->getStatus() === StepStatus::BLOCKED && \in_array($current->getBlockReasonCode(), self::LOCKED, true)) {
            return ($german ? 'Der Auftrag ist angehalten: ' : 'The work order is on hold: ') . ($current->getBlockReason() ?? '–');
        }

        return null;
    }

    /**
     * Station, von der der Auftrag kam: der letzte erledigte oder von Hand verlassene Schritt vor dem jetzigen an einer anderen, aktiven Maschine.
     *
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array{stationId: string, stationName: string, workspaceName: null, via: string}|null
     */
    public static function returnTarget(array $sorted, ?OpusJobStepEntity $current): ?array
    {
        $found = null;
        foreach ($sorted as $step) {
            if ($step->getId() === $current?->getId()) {
                break;
            }
            $station = $step->getStation();
            // übersprungen zählt nur, wo der Auftrag wirklich lag: von dort wurde er verschoben
            $left = $step->getStatus() === StepStatus::SKIPPED && $step->getReroute() !== null;
            if (($step->getStatus() === StepStatus::DONE || $left) && $station !== null && $station->isActive() && $station->getCode() !== StationCode::DATA_CHECK
                && $step->getStationId() !== $current?->getStationId()) {
                $found = ['stationId' => $station->getId(), 'stationName' => $station->getName(), 'workspaceName' => null, 'via' => 'path'];
            }
        }

        return $found;
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     * @param bool $mayWork Benutzer darf an der Station arbeiten, an der der Auftrag liegt
     *
     * @return array{moveButton: array{mode: string, text: string, reason: ?string}, returnButton: array{enabled: bool, text: string, reason: ?string, target: ?array<string, mixed>}}
     */
    public static function buttons(OpusJobEntity $job, array $sorted, bool $mayWork, bool $german): array
    {
        $current = self::current($job, $sorted);
        $reason = self::stop($current, $german);
        if ($reason === null && !$mayWork) {
            $station = $current?->getStation()?->getName() ?? $current?->getProcess()?->label($german) ?? '–';
            $reason = $german ? \sprintf('Liegt gerade bei %s. Verschieben kann nur, wer dort arbeitet.', $station) : \sprintf('Currently at %s. Only people working there can move it.', $station);
        }
        $target = self::returnTarget($sorted, $current);

        return [
            'moveButton' => ['mode' => $reason === null ? 'move' : 'none', 'text' => $german ? 'Verschieben' : 'Move', 'reason' => $reason],
            'returnButton' => [
                'enabled' => $reason === null && $target !== null,
                'text' => $german ? 'Zurückgeben' : 'Return',
                'reason' => $reason ?? ($target === null ? ($german ? 'Kam nicht von einer anderen Station.' : 'Did not come from another station.') : null),
                'target' => $target,
            ],
        ];
    }
}
