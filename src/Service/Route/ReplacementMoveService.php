<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepFlow;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.31.2: „Verschieben“ für Ersatz-Aufträge (ND, REKLA). Sie haben keine eigene Position in Ordo; an der Maschine ist es aber dieselbe
 * Arbeit, also derselbe Knopf, dasselbe Fenster und dieselben Worte. Die Antworten haben darum die Form von Ordos `move-targets` und
 * `move` (Ordo-Vertrag 1.52, 5.34.8), `ldd-move` nimmt sie über seinen `client` an.
 *
 * - Maschinen (gleiche Arbeit, frühere und spätere Schritte dieses Auftrags): wie eine Verschiebung aus Ordo, mit Rückgängig
 * - Kundenservice und Datenprüfung: „Problem melden“ mit der Nummer des Ersatz-Auftrags; Ordo legt daraus die Aufgabe beim
 *   Kundenservice an (Reklamation bzw. ursprüngliche Position). Rückgängig gibt den Schritt wieder frei, Ordo erledigt die Aufgabe.
 */
class ReplacementMoveService
{
    public const TARGET_SERVICE = 'service';
    public const TARGET_ARTWORK = 'artwork';
    private const NOTE_LENGTH = 900;

    public function __construct(
        private readonly Connection $connection,
        private readonly RoutePlanner $planner,
        private readonly OrdoMoveService $moveService,
        private readonly StepService $stepService,
        private readonly JobReader $jobReader,
        private readonly StationReader $stationReader,
        private readonly StationAccess $stationAccess,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array<string, mixed> Form von Ordos `move-targets`
     */
    public function targets(string $jobId, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $job = $this->job($jobId, $context, $german);
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $current = ReplacementToolbox::current($job, $sorted);
        $stop = ReplacementToolbox::stop($current, $german);
        $source = $current !== null ? ['stationId' => $current->getStationId(), 'stationName' => $current->getStation()?->getName() ?? $current->getProcess()?->label($german)] : null;
        if ($current === null || $stop !== null) {
            return ['movable' => false, 'reason' => ['code' => 'locked', 'text' => $stop], 'source' => $source, 'groups' => [], 'reasons' => [], 'moveIn' => null];
        }
        $this->stationAccess->assertStep($current->getId(), $context, $german);

        return ['movable' => true, 'reason' => null, 'source' => $source, 'groups' => $this->groups($job, $sorted, $current, $german), 'reasons' => [], 'moveIn' => null];
    }

    /**
     * @param array<string, mixed> $body {toStationId, reason?, confirmWarnings?}
     *
     * @return array{moveId: string, undoable: bool}
     */
    public function move(string $jobId, array $body, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $job = $this->job($jobId, $context, $german);
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $current = ReplacementToolbox::current($job, $sorted);
        $stop = ReplacementToolbox::stop($current, $german);
        if ($current === null || $stop !== null) {
            throw OpusException::moveNotPossible($job->getId(), (string) $stop, $german);
        }
        $this->stationAccess->assertStep($current->getId(), $context, $german);
        $reason = \is_string($body['reason'] ?? null) ? mb_substr(trim($body['reason']), 0, self::NOTE_LENGTH) : '';
        $to = \is_string($body['toStationId'] ?? null) ? strtolower($body['toStationId']) : '';
        $target = null;
        foreach ($this->groups($job, $sorted, $current, $german) as $group) {
            foreach ($group['targets'] as $candidate) {
                if ($candidate['stationId'] === $to) {
                    $target = $candidate;
                }
            }
        }
        if ($target === null) {
            throw OpusException::moveNotPossible($job->getId(), $german ? 'Dieses Ziel gibt es nicht mehr. Bitte das Fenster schließen und neu öffnen.' : 'This target no longer exists. Please close and reopen the window.', $german);
        }
        if ($target['warning'] !== null && ($body['confirmWarnings'] ?? false) !== true) {
            throw OpusException::moveWarning($job->getId(), $target['warning']['text'], $german);
        }
        $moveId = Uuid::randomHex();
        $before = $this->moveService->snapshot($job->getId());
        if (\in_array($to, [self::TARGET_SERVICE, self::TARGET_ARTWORK], true)) {
            $hold = $current->getStatus() !== StepStatus::BLOCKED;
            $note = \sprintf($german ? 'Ersatz %s verschoben an %s' : 'Replacement %s moved to %s', $job->getJobNumber(), $target['name']) . ($reason !== '' ? ': ' . $reason : '');
            $this->stepService->block($current->getId(), $current->getStatus(), BlockReason::OTHER, $note, $context, null, $hold, null);
            if ($hold) {
                $this->moveService->remember($moveId, $job->getId(), $before);
            }

            return ['moveId' => $moveId, 'undoable' => $hold];
        }
        try {
            $this->moveService->move($job, [$to], $reason !== '' ? $reason : ($german ? 'Verschoben' : 'Moved'), null, $german, $context);
        } catch (\DomainException $e) {
            throw OpusException::moveNotPossible($job->getId(), $e->getMessage(), $german);
        }
        $this->moveService->remember($moveId, $job->getId(), $before);

        return ['moveId' => $moveId, 'undoable' => true];
    }

    /**
     * 0.33: „Zurückgeben“ an die Station, von der der Auftrag kam; das Ziel wählt der Server (wie Ordo `POST /position/{id}/return`).
     *
     * @param array<string, mixed> $body {confirmWarnings?}
     *
     * @return array{moveId: string, undoable: bool}
     */
    public function giveBack(string $jobId, array $body, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $job = $this->job($jobId, $context, $german);
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $target = ReplacementToolbox::returnTarget($sorted, ReplacementToolbox::current($job, $sorted));
        if ($target === null) {
            throw OpusException::moveNotPossible($job->getId(), $german ? 'Kam nicht von einer anderen Station.' : 'Did not come from another station.', $german);
        }

        return $this->move($jobId, ['toStationId' => $target['stationId'], 'reason' => $german ? 'Zurückgegeben' : 'Returned', 'confirmWarnings' => $body['confirmWarnings'] ?? false], $context);
    }

    public function undo(string $jobId, string $moveId, Context $context): void
    {
        $german = $this->actorResolver->resolve($context)->german;
        $job = $this->job($jobId, $context, $german);
        $current = ReplacementToolbox::current($job, StepFlow::sorted($job->getSteps() ?? []));
        try {
            $row = Uuid::isValid(strtolower($moveId)) ? $this->connection->fetchOne('SELECT state_before FROM ld_opus_ordo_move WHERE job_id = :job AND move_id = :move',
                ['job' => Uuid::fromHexToBytes($job->getId()), 'move' => Uuid::fromHexToBytes(strtolower($moveId))]) : false;
            if (!\is_string($row)) {
                throw new \DomainException($german ? 'Rückgängig geht nicht mehr. Bitte noch einmal „Verschieben“ nutzen.' : 'Undo is no longer possible. Please use “Move” again.');
            }
            $steps = json_decode($row, true, 512, \JSON_THROW_ON_ERROR)['steps'];
            $before = array_column($steps, 'status', 'id');
            // zurücknehmen darf, wer an der Station arbeiten darf, von der der Auftrag kam (nicht nur, wer am Ziel arbeitet)
            foreach ($steps as $step) {
                if (!\in_array($step['status'], StepStatus::COMPLETED, true)) {
                    if (\is_string($step['station_id'])) {
                        $this->stationAccess->assertStation($step['station_id'], $context, $german, true);
                    }
                    break;
                }
            }
            // Meldung an den Kundenservice: freigeben statt zurückschreiben, damit Ordo die Aufgabe erledigt
            if ($current?->getStatus() === StepStatus::BLOCKED && ($before[$current->getId()] ?? StepStatus::BLOCKED) !== StepStatus::BLOCKED) {
                $this->stepService->unblock($current->getId(), StepStatus::BLOCKED, $german ? 'Rückgängig gemacht' : 'Undone', $context);

                return;
            }
            $this->moveService->undo(strtolower($moveId), $job->getId(), null, $german, $context);
        } catch (\DomainException $e) {
            throw OpusException::moveNotPossible($job->getId(), $e->getMessage(), $german);
        }
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return list<array{key: string, label: string, targets: list<array<string, mixed>>}>
     */
    private function groups(OpusJobEntity $job, array $sorted, OpusJobStepEntity $current, bool $german): array
    {
        $data = $this->planner->load();
        $items = array_column($this->planner->items($job, $data), null, 'id');
        $active = array_filter($data['stations'], static fn (array $s) => (bool) $s['active'] && ($s['code'] ?? null) !== StationCode::DATA_CHECK);
        $ofProcess = static fn (?string $pid): array => $pid === null ? [] : array_keys(array_filter($active, static fn (array $s) => $s['process_id'] === $pid));
        $found = ['back' => [], 'same' => $ofProcess($items[$current->getId()]['processId'] ?? null), 'handover' => []];
        $passed = false;
        foreach ($sorted as $step) {
            if ($step->getId() === $current->getId()) {
                $passed = true;
                continue;
            }
            if ($passed && $step->getStatus() !== StepStatus::WAITING) {
                continue;
            }
            $ids = isset($active[$step->getStationId() ?? '']) ? [$step->getStationId()] : $ofProcess($items[$step->getId()]['processId'] ?? null);
            $found[$passed ? 'handover' : 'back'] = [...$found[$passed ? 'handover' : 'back'], ...$ids];
        }
        $used = [$current->getStationId() => true];
        foreach ($found as $key => $ids) {
            $found[$key] = array_values(array_filter($ids, static function (string $id) use (&$used): bool {
                $new = !isset($used[$id]);
                $used[$id] = true;

                return $new;
            }));
        }
        $all = array_merge(...array_values($found));
        $warnings = [];
        foreach ($this->moveService->describe([$job->getId() => $job], array_map(static fn (string $id) => ['id' => $id, 'config' => ['opusStationIds' => [$id]]], $all), $german)['warnings'] as [, $id, $code, $text]) {
            $warnings[$id] = isset($warnings[$id]) ? ['code' => $code, 'text' => $warnings[$id]['text'] . ' ' . $text] : ['code' => $code, 'text' => $text];
        }
        $counts = $this->stationReader->counts($all);
        $target = static fn (string $id, string $name, ?int $waiting, ?array $warning, ?string $hint) => [
            'stationId' => $id, 'name' => $name, 'workspaceName' => null, 'waiting' => $waiting, 'enabled' => true, 'blocked' => null, 'warning' => $warning, 'hint' => $hint,
            // Ordos Regel „Weitere Ziele“: im Weg, gleiche Arbeit und ein Einstieg je Arbeitsplatz sind direkt sichtbar; mehr bietet diese Liste nicht an
            'more' => false,
        ];
        $labels = $german
            ? ['back' => 'Frühere Schritte', 'same' => 'Gleiche Arbeit, andere Maschine', 'handover' => 'Andere Stationen']
            : ['back' => 'Earlier steps', 'same' => 'Same work, other machine', 'handover' => 'Other stations'];
        $groups = [];
        foreach ($labels as $key => $label) {
            $targets = array_map(static fn (string $id) => $target($id, (string) $data['stations'][$id]['name'], (int) ($counts[$id]['waiting'] ?? 0), $warnings[$id] ?? null, null), $found[$key]);
            if ($key === 'back') {
                array_unshift($targets,
                    $target(self::TARGET_SERVICE, $german ? 'Kundenservice' : 'Customer service', null, null, $german ? 'Hält den Auftrag an, der Kundenservice bekommt eine Aufgabe.' : 'Holds the work order, customer service receives a task.'),
                    $target(self::TARGET_ARTWORK, $german ? 'Datenprüfung' : 'Data check', null, null, $german ? 'Hält den Auftrag an und geht als Aufgabe über den Kundenservice.' : 'Holds the work order and goes to customer service as a task.'),
                );
            }
            if ($targets !== []) {
                $groups[] = ['key' => $key, 'label' => $label, 'targets' => $targets];
            }
        }

        return $groups;
    }

    private function job(string $jobId, Context $context, bool $german): OpusJobEntity
    {
        $job = Uuid::isValid(strtolower($jobId)) ? $this->jobReader->load(strtolower($jobId), $context) : null;
        if ($job === null) {
            throw OpusException::jobNotFound($jobId, $german);
        }
        if ($job->getKind() === null) {
            throw OpusException::moveNotPossible($job->getId(), $german ? 'Dieser Auftrag wird über seine Position in Ordo verschoben.' : 'This work order is moved via its position in Ordo.', $german);
        }

        return $job;
    }
}
