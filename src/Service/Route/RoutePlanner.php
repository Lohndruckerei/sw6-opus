<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Process\RouteLevel;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Routing\MachineChooser;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Lohndruckerei\Opus\Routing\SettingCatalog;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\OpusTime;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StepFlow;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.31 (README 0.31): rechnet den Produktionsweg eines Jobs – Vorschlag nach den heutigen Regeln, geplante Änderungen,
 * Maschinen und Warnungen. Schreibt nichts; Speichern und Sperren macht RouteService.
 *
 * Ein Schritt ist hier ein Array (`item`): id, ref, status, state, processId, stationId, settings, instruction, note, origin,
 * manual, machine, dropped, ready, shared, shipping, dataCheck. Kennt keine Namen oder Codes außer shipping und data_check.
 */
class RoutePlanner
{
    public const TEXT_LENGTH = 1000;
    private const STARTED = [StepStatus::IN_PROGRESS, StepStatus::BLOCKED];

    public function __construct(
        private readonly Connection $connection,
        private readonly MachineChooser $machineChooser,
        private readonly RoutingEngine $routingEngine,
        private readonly JobService $jobService,
        private readonly StationAccess $stationAccess,
    ) {
    }

    /**
     * Einrichtung für einen Vorgang: Stationen, Prozesse (mit Feldern), Einstellungsarten, Regeln.
     *
     * @return array<string, mixed>
     */
    public function load(): array
    {
        $data = $this->machineChooser->load();
        $data['fields'] = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT LOWER(HEX(id)), fields FROM ld_opus_process') as $pid => $fields) {
            $data['fields'][$pid] = ProcessService::fields($fields);
        }
        $data['shippingProcess'] = null;
        $data['dataCheckProcesses'] = [];
        foreach ($data['stations'] as $station) {
            if ($station['code'] === StationCode::SHIPPING) {
                $data['shippingProcess'] = $station['process_id'];
            } elseif ($station['code'] === StationCode::DATA_CHECK && $station['process_id'] !== null) {
                $data['dataCheckProcesses'][$station['process_id']] = true;
            }
        }

        $data['rules'] = $this->routingEngine->storedRules();
        $data['conditional'] = [];
        $data['features'] = [];
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, conditions, actions FROM ld_opus_routing_rule ORDER BY active DESC, priority DESC, name') as $rule) {
            $conditions = \is_string($rule['conditions']) ? json_decode($rule['conditions'], true) : null;
            $data['conditional'][$rule['id']] = \is_array($conditions) && ($conditions['conditions'] ?? $conditions) !== [];
            foreach (\is_string($rule['actions']) ? (json_decode($rule['actions'], true) ?: []) : [] as $action) {
                $source = \is_array($action) && ($action['type'] ?? null) === 'setSettingFromOrder' ? RoutingEngine::orderSourceSpec($action['source'] ?? null) : null;
                if ($source !== null && \is_string($action['settingKey'] ?? null)) {
                    $data['features'][$action['settingKey']] ??= $source['type'] === 'material' ? 'material' : mb_substr('option:' . $source['group'], 0, 190);
                }
            }
        }
        $data['workspaces'] = $this->stationAccess->stationsWithWorkspace();

        return $data;
    }

    /**
     * @param array<string, mixed> $data   aus load()
     * @param list<OpusJobEntity>  $others andere aktive Mitglieder der Sammelform
     *
     * @return list<array<string, mixed>>
     */
    public function items(OpusJobEntity $job, array $data, array $others = []): array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $ready = StepFlow::readiness($sorted);
        $current = StepFlow::current($sorted)?->getId();
        $items = [];
        foreach ($sorted as $step) {
            $pid = $step->getProcessId() ?? $step->getStation()?->getProcessId();
            $code = $data['stations'][$step->getStationId() ?? '']['code'] ?? null;
            $items[] = [
                'id' => $step->getId(),
                'ref' => null,
                'status' => $step->getStatus(),
                'state' => match (true) {
                    $step->isDropped() => 'dropped',
                    \in_array($step->getStatus(), StepStatus::COMPLETED, true) => 'done',
                    $step->getId() === $current, \in_array($step->getStatus(), self::STARTED, true) => 'current',
                    default => 'planned',
                },
                'processId' => $pid,
                'stationId' => $step->getStationId(),
                'settings' => array_values(array_filter($step->getSettings(), static fn ($s) => \is_array($s) && \is_string($s['key'] ?? null) && \array_key_exists('value', $s))),
                'instruction' => $step->getInstruction(),
                'note' => $step->getNote(),
                'origin' => ['type' => $step->getOriginType(), 'ruleId' => $step->getOriginRuleId(), 'ruleName' => $step->getOriginRuleName()],
                'manual' => $step->getManual(),
                'machine' => $step->getMachine(),
                'dropped' => $step->isDropped(),
                'ready' => $ready[$step->getId()] ?? false,
                'shared' => false,
                'shipping' => $code === StationCode::SHIPPING || ($step->getStationId() === null && $pid !== null && $pid === $data['shippingProcess']),
                'dataCheck' => $code === StationCode::DATA_CHECK,
            ];
        }
        if ($others === []) {
            return $items;
        }
        // gemeinsam: alle anderen Mitglieder haben hier einen offenen Schritt desselben Prozesses an derselben Station
        foreach ($items as &$item) {
            $item['shared'] = $item['stationId'] !== null && self::open($item)
                && array_filter($others, static fn (OpusJobEntity $other) => self::counterpart($other, $item['processId'], $item['stationId']) === null) === [];
        }

        return $items;
    }

    /**
     * Offener Schritt eines anderen Mitglieds an derselben Station und im selben Prozess.
     */
    public static function counterpart(OpusJobEntity $job, ?string $processId, ?string $stationId): ?string
    {
        foreach (StepFlow::sorted($job->getSteps() ?? []) as $step) {
            if ($step->getStationId() === $stationId && ($step->getProcessId() ?? $step->getStation()?->getProcessId()) === $processId
                && !\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
                return $step->getId();
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function open(array $item): bool
    {
        return !\in_array($item['status'], StepStatus::COMPLETED, true);
    }

    /**
     * Weg nach den heutigen Regeln für diesen Job, mit denselben Übernahmen wie beim Anlegen (Vorauftrag, Ersatz, ohne Druck).
     *
     * @param array<string, mixed> $data
     *
     * @return array{steps: list<array<string, mixed>>, byProcess: array<string, array<string, mixed>>, entries: array<string, array<string, mixed>>}
     */
    public function suggestion(OpusJobEntity $job, array $data, bool $german): array
    {
        $input = RoutingInput::fromConfiguration($job->getConfiguration(), $job->getQuantity() ?? 1, $job->isExpress());
        $basis = $job->getRouteBasis();
        if ($basis === null && $job->getConfiguration() === null) {
            // Jobs von vor 0.31 ohne Konfiguration, die nur aus der Verpackung bestehen: Position ohne Druck
            $route = $job->getRoute()['processes'] ?? null;
            $basis = $data['shippingProcess'] !== null && $route === [$data['shippingProcess']] ? ['processes' => []] : null;
        }
        if ($basis !== null) {
            $result = $this->routingEngine->routeForProcesses($input, $basis['processes'] ?? []);
        } else {
            $source = $job->getRepeatOf()['jobId'] ?? $job->getReplacement()['originalJob']['jobId'] ?? null;
            $result = $this->routingEngine->run($input->withRepeat($this->jobService->repeatRouting($source)), $data['rules'], $german, $data);
        }
        $steps = $result['steps'];
        if ($job->getReplacement() !== null) {
            // Ersatz läuft ohne Datenprüfung (0.14)
            $steps = array_values(array_filter($steps, static fn (array $s) => ($data['stations'][$s['stationId'] ?? '']['code'] ?? null) !== StationCode::DATA_CHECK));
        }

        return ['steps' => $steps, 'byProcess' => array_column($steps, null, 'processId'), 'entries' => $result['entries'] ?? []];
    }

    /**
     * Der Vorschlag als fertige Eingabe für „Zurück auf Vorschlag“ und ob der Weg ihm schon entspricht.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>       $suggestion
     * @param array<string, mixed>       $data
     *
     * @return array{matches: bool, structural: bool, steps: list<array<string, mixed>>}
     */
    public function suggestionWrite(array $items, array $suggestion, array $data): array
    {
        $order = static fn (?string $pid): int => $data['processes'][$pid ?? '']['order'] ?? \PHP_INT_MAX;
        $handled = [];
        $dropped = [];
        foreach ($items as $item) {
            if ($item['dropped']) {
                $dropped[$item['processId'] ?? ''] ??= $item;
            } elseif ($item['status'] !== StepStatus::WAITING) {
                $handled[$item['processId'] ?? ''] = true;
            }
        }
        $matches = true;
        $structural = false;
        $rows = [];
        $used = [];
        foreach ($items as $item) {
            if ($item['status'] !== StepStatus::WAITING) {
                continue;
            }
            $pid = $item['processId'] ?? '';
            $fixed = $item['state'] === 'current' || $item['shipping'] || $item['dataCheck'];
            $rank = $item['state'] === 'current' ? -1 : ($item['shipping'] ? \PHP_INT_MAX : $order($item['processId']));
            $suggested = !isset($used[$pid]) ? ($suggestion['byProcess'][$pid] ?? null) : null;
            if ($suggested === null || $item['shipping'] || $item['dataCheck']) {
                // nicht im Vorschlag: weglassen, außer fest oder durch Umleiten entstanden (gehört zum Neudruck, nicht zum Plan)
                $keep = $fixed || $item['origin']['type'] === StepOrigin::REROUTE;
                if ($item['id'] !== null) {
                    $rows[] = [$rank, ['id' => $item['id']] + ($keep ? [] : ['drop' => true])];
                }
                $matches = $matches && $keep;
                $structural = $structural || !$keep;
                $used[$pid] = true;
                continue;
            }
            $used[$pid] = true;
            // Vorschau: ein neuer Schritt hat noch keine ID
            $key = $item['id'] !== null ? ['id' => $item['id']] : ['ref' => $item['ref'], 'processId' => $item['processId']];
            [$settings, $same] = self::settingsWrite($item['settings'], $suggested['settings']);
            $rows[] = [$rank, $key + ['stationId' => $suggested['stationId']] + ($settings !== [] ? ['settings' => $settings] : [])];
            $matches = $matches && $same && $item['stationId'] === $suggested['stationId'];
        }
        $n = 0;
        foreach ($suggestion['steps'] as $suggested) {
            $pid = $suggested['processId'];
            if (isset($used[$pid]) || (isset($handled[$pid]) && !isset($dropped[$pid])) || isset($data['dataCheckProcesses'][$pid]) || $pid === $data['shippingProcess']) {
                continue;
            }
            $old = $dropped[$pid] ?? null;
            [$settings] = self::settingsWrite($old['settings'] ?? [], $suggested['settings']);
            $rows[] = [$order($pid), ($old !== null ? ['id' => $old['id'], 'drop' => false] : ['ref' => 'vorschlag-' . ++$n, 'processId' => $pid])
                + ['stationId' => $suggested['stationId']] + ($settings !== [] ? ['settings' => $settings] : [])];
            $matches = false;
            $structural = true;
        }
        $before = array_column(array_column($rows, 1), 'id');
        usort($rows, static fn (array $a, array $b) => $a[0] <=> $b[0]);
        $steps = array_column($rows, 1);
        $known = array_flip($before);
        if (array_values(array_filter(array_column($steps, 'id'), static fn (string $id) => isset($known[$id]))) !== $before) {
            $matches = false;
            $structural = true;
        }

        return ['matches' => $matches, 'structural' => $structural, 'steps' => $steps];
    }

    /**
     * Änderungen auf die Schritte anwenden (README 0.31 §4). Prüft Eingaben (422) und Stufe (403), schreibt nichts.
     *
     * @param list<array<string, mixed>>      $items
     * @param list<array<string, mixed>>|null $steps      stepWrite (geprüft durch RouteService::input()); station 'none' = ohne Maschine (nur intern)
     * @param array<string, mixed>            $suggestion
     * @param array<string, mixed>            $data
     * @param array{level: string, stationName: ?string, reason: ?string} $access
     *
     * @return array{items: list<array<string, mixed>>, changes: array<string, array<string, mixed>>, orderChanged: bool, movedIds: list<string>}
     *         changes: Schritt-ID bzw. ref → {station, settings: list<string>, instruction, dropped, restored, added}
     */
    public function apply(OpusJobEntity $job, array $items, ?array $steps, array $suggestion, array $data, array $access, Actor $actor, \DateTimeImmutable $now): array
    {
        if ($steps === null) {
            return ['items' => $items, 'changes' => [], 'orderChanged' => false, 'movedIds' => []];
        }
        $german = $actor->german;
        $t = static fn (string $de, string $en): string => $german ? $de : $en;
        $errors = [];
        $structural = null;
        $byId = array_column($items, null, 'id');
        $openShipping = array_filter($items, static fn (array $i) => $i['shipping'] && self::open($i)) !== [];
        $changes = [];
        $listed = [];
        $seen = [];
        $steps = self::carry($steps, $byId, $data);
        foreach ($steps as $i => $write) {
            $path = 'steps/' . $i;
            if (isset($write['id'])) {
                $item = $byId[$write['id']] ?? null;
                if ($item === null || isset($seen[$write['id']])) {
                    $errors[] = ['path' => $path . '/id', 'message' => $item === null
                        ? $t('Dieser Schritt gehört nicht zu diesem Auftrag.', 'This step does not belong to this work order.')
                        : $t('Dieser Schritt steht doppelt in der Liste.', 'This step appears twice in the list.')];
                    continue;
                }
                $seen[$write['id']] = true;
                if ($item['state'] === 'done') {
                    $errors[] = ['path' => $path . '/id', 'message' => $t('Dieser Schritt ist schon fertig.', 'This step is already finished.')];
                    continue;
                }
                if ($item['dropped'] && $write['drop']) {
                    continue; // bleibt weggelassen
                }
                $change = ['station' => false, 'settings' => [], 'instruction' => false, 'dropped' => false, 'restored' => false, 'added' => false];
                if ($item['dropped']) {
                    $structural ??= [$item['id'], 'restore'];
                    $change['restored'] = true;
                    $item['dropped'] = false;
                    $item['status'] = StepStatus::WAITING;
                    $item['state'] = 'planned';
                    unset($item['manual']['dropped']);
                    if (($write['station'] ?? null) === null && ($item['stationId'] === null || !($data['stations'][$item['stationId']]['active'] ?? false))) {
                        $write['station'] = 'auto';
                    }
                }
            } else {
                $pid = $write['processId'];
                $process = $data['processes'][$pid] ?? null;
                if ($process === null || !$process['active']) {
                    $errors[] = ['path' => $path . '/processId', 'message' => $t('Diesen Arbeitsgang gibt es nicht oder er ist inaktiv.', 'This operation does not exist or is inactive.')];
                    continue;
                }
                if (isset($data['dataCheckProcesses'][$pid]) || ($pid === $data['shippingProcess'] && $openShipping)) {
                    $errors[] = ['path' => $path . '/processId', 'message' => $t(
                        \sprintf('„%s“ lässt sich nicht noch einmal hinzufügen.', $process['name']), \sprintf('“%s” cannot be added again.', RoutingEngine::processLabel($process, false)))];
                    continue;
                }
                $structural ??= [null, 'add'];
                $change = ['station' => false, 'settings' => [], 'instruction' => false, 'dropped' => false, 'restored' => false, 'added' => true];
                $item = [
                    'id' => null, 'ref' => $write['ref'], 'status' => StepStatus::WAITING, 'state' => 'planned', 'processId' => $pid, 'stationId' => null,
                    'settings' => [], 'instruction' => null, 'note' => null, 'origin' => ['type' => StepOrigin::MANUAL, 'ruleId' => null, 'ruleName' => null],
                    'manual' => ['added' => self::mark($actor, $now)], 'machine' => null, 'dropped' => false, 'ready' => false, 'shared' => false,
                    'shipping' => $pid === $data['shippingProcess'], 'dataCheck' => false,
                ];
                $write['station'] ??= 'auto';
            }

            $before = $item;
            $locked = \in_array($item['status'], self::STARTED, true) || $item['shipping'] || $item['dataCheck'];
            if ($item['shipping'] && !$change['added'] && ($write['station'] ?? null) === 'auto' && $item['stationId'] !== null) {
                unset($write['station']); // Vorschlag nennt die Verpackung ohne Maschine
            }
            if (!$locked || $item['stationId'] === null) {
                $this->changeStation($item, $write, $path, $suggestion, $data, $actor, $now, $errors);
            } elseif (self::wantsChange($item, $write)) {
                $errors[] = ['path' => $path, 'message' => self::lockedReason($item, $german) ?? ''];
            }
            if (\array_key_exists('instruction', $write)) {
                $text = $write['instruction'];
                if ($text !== ($item['instruction']['text'] ?? null)) {
                    if ($item['dataCheck']) {
                        $errors[] = ['path' => $path . '/instruction', 'message' => self::lockedReason($item, $german) ?? ''];
                    }
                    $item['instruction'] = $text !== null ? ['text' => $text] + self::mark($actor, $now) : null;
                    $change['instruction'] = true;
                }
            }
            if ($write['drop'] && !$change['added']) {
                if ($locked || $item['state'] === 'current') {
                    $errors[] = ['path' => $path . '/drop', 'message' => $item['shipping']
                        ? $t('Die Verpackung lässt sich nicht weglassen.', 'Packing cannot be omitted.')
                        : $t('Hier liegt der Auftrag gerade, weglassen geht nicht.', 'The work order is here right now and cannot skip this step.')];
                }
                $structural = $structural === null || $structural[1] !== 'drop' ? [$item['id'], 'drop'] : $structural;
                // beim Weglassen bleiben Maschine und Einstellungen, wie sie waren
                $item = ['instruction' => $item['instruction']] + $before;
                $item['dropped'] = true;
                $item['status'] = StepStatus::SKIPPED;
                $item['state'] = 'dropped';
                $item['manual']['dropped'] = self::mark($actor, $now);
                $change['dropped'] = true;
            } elseif ($write['drop']) {
                continue; // neuer Schritt, gleich wieder weggelassen
            } else {
                $change['station'] = $item['stationId'] !== $before['stationId'];
                $change['settings'] = self::changedKeys($before['settings'], $item['settings']);
            }
            $key = $item['id'] ?? $item['ref'];
            if ($change['station'] || $change['settings'] !== [] || $change['instruction'] || $change['dropped'] || $change['restored'] || $change['added']) {
                $changes[$key] = $change;
            } else {
                $item = ['settings' => $item['settings']] + $before; // höchstens die Herkunft geändert
            }
            $listed[] = $item;
        }

        // vollständig? nie stillschweigend weglassen
        $missing = array_filter($items, static fn (array $i) => $i['status'] === StepStatus::WAITING && !isset($seen[$i['id']]));
        if ($missing !== [] && $errors === []) {
            $errors[] = ['path' => 'steps', 'message' => $t(
                \sprintf('Es fehlen Schritte: %s. Bitte die Seite neu laden.', implode(', ', array_map(fn (array $i) => self::itemName($i, $data, true), $missing))),
                \sprintf('Steps are missing: %s. Please reload the page.', implode(', ', array_map(fn (array $i) => self::itemName($i, $data, false), $missing))))];
        }

        // Reihenfolge
        $waiting = array_values(array_filter($listed, static fn (array $i) => $i['status'] === StepStatus::WAITING));
        $wasWaiting = array_values(array_column(array_filter($items, static fn (array $i) => $i['status'] === StepStatus::WAITING), 'id'));
        $after = array_values(array_filter(array_column($waiting, 'id'), static fn (?string $id) => $id !== null && \in_array($id, $wasWaiting, true)));
        $beforeOrder = array_values(array_intersect($wasWaiting, $after));
        $moved = self::inversions($beforeOrder, $after);
        if ($errors === []) {
            $first = $waiting[0] ?? null;
            foreach ($waiting as $k => $item) {
                if ($item['state'] === 'current' && $item !== $first) {
                    $errors[] = ['path' => 'steps', 'message' => $t('Der Schritt, an dem der Auftrag gerade liegt, bleibt vorn.', 'The step where the work order is right now stays first.')];
                }
                if ($item['shipping'] && $k !== \count($waiting) - 1) {
                    $errors[] = ['path' => 'steps', 'message' => $t('Die Verpackung bleibt immer der letzte Schritt.', 'Packing always remains the last step.')];
                }
                if ($item['dataCheck'] && \in_array($item['id'], $moved, true)) {
                    $errors[] = ['path' => 'steps', 'message' => self::lockedReason($item, $german) ?? ''];
                }
            }
            if ($waiting === [] && $wasWaiting !== [] && array_filter($items, static fn (array $i) => \in_array($i['status'], self::STARTED, true)) === []) {
                $errors[] = ['path' => 'steps', 'message' => $t('Mindestens ein Schritt muss bleiben.', 'At least one step must remain.')];
            }
        }
        if ($moved !== []) {
            $structural ??= [$moved[0], 'move'];
        }

        // Stufe vor Feldfehlern: wer nicht darf, bekommt das gesagt
        if ($structural !== null && $access['level'] !== RouteLevel::FULL) {
            throw OpusException::routeNotAllowed($job->getId(), $structural[0], $access, self::notAllowed($structural[1], $access, $german), $german);
        }
        if (($changes !== [] || $moved !== []) && !RouteLevel::atLeast($access['level'], RouteLevel::OPEN_STEPS)) {
            throw OpusException::routeNotAllowed($job->getId(), array_key_first(array_intersect_key($changes, $byId)), $access, (string) $access['reason'], $german);
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        return ['items' => self::merge($items, $listed), 'changes' => $changes, 'orderChanged' => $moved !== [], 'movedIds' => $moved];
    }

    /**
     * 0.32: Merkmale der Bestellung (Material, Laminat …) gelten für den ganzen Auftrag. Ändert jemand den Wert an einem
     * Schritt, bekommen ihn alle offenen Schritte, die bisher denselben Wert hatten – sonst stünde am Druck noch das alte
     * Material. Nennt der Aufrufer für einen Schritt selbst einen Wert, gilt der.
     *
     * @param list<array<string, mixed>>          $steps
     * @param array<string, array<string, mixed>> $byId
     * @param array<string, mixed>                $data
     *
     * @return list<array<string, mixed>>
     */
    private static function carry(array $steps, array $byId, array $data): array
    {
        $values = static fn (array $item): array => array_column($item['settings'], 'value', 'key');
        $carried = [];
        foreach ($steps as $write) {
            $item = $byId[$write['id'] ?? ''] ?? null;
            if ($item === null || $item['dropped'] || $write['drop']) {
                continue;
            }
            $old = $values($item);
            foreach ($write['settings'] as $key => $value) {
                if ($value !== null && isset($old[$key]) && (isset($data['features'][$key]) || ($data['settingTypes'][$key]['reportDeviation'] ?? false)) && !OrderDeviations::same($old[$key], $value)) {
                    $carried[$key][] = [$old[$key], $value];
                }
            }
        }
        foreach ($steps as &$write) {
            $item = $byId[$write['id'] ?? ''] ?? null;
            if ($item !== null && $item['dropped'] && !$write['drop']) {
                // zurückgeholter Schritt: Werte, die inzwischen von Hand für den Auftrag gelten
                foreach ($values($item) as $key => $value) {
                    foreach ($byId as $other) {
                        $setting = array_column($other['settings'], null, 'key')[$key] ?? null;
                        if (!$other['dropped'] && ($setting['origin']['type'] ?? null) === 'manual' && !\array_key_exists($key, $write['settings'])
                            && (isset($data['features'][$key]) || ($data['settingTypes'][$key]['reportDeviation'] ?? false))) {
                            $write['settings'][$key] = $setting['value'];
                        }
                    }
                }
                continue;
            }
            if ($item === null || $item['status'] !== StepStatus::WAITING || $item['shipping'] || $item['dataCheck'] || $write['drop']) {
                continue;
            }
            $old = $values($item);
            foreach ($carried as $key => $pairs) {
                foreach ($pairs as [$from, $to]) {
                    if (isset($old[$key]) && !\array_key_exists($key, $write['settings']) && OrderDeviations::same($old[$key], $from)) {
                        $write['settings'][$key] = $to;
                    }
                }
            }
        }

        return $steps;
    }

    /**
     * Station und Einstellungen eines wartenden Schritts ändern: Handwerte und Regelwerte bleiben, Vorgaben kommen von der
     * neuen Maschine. Ein Wert, der dem Vorschlag entspricht, bekommt dessen Herkunft.
     *
     * @param array<string, mixed>                       $item
     * @param array<string, mixed>                       $write
     * @param array<string, mixed>                       $suggestion
     * @param array<string, mixed>                       $data
     * @param list<array{path: string, message: string}> $errors
     */
    private function changeStation(array &$item, array $write, string $path, array $suggestion, array $data, Actor $actor, \DateTimeImmutable $now, array &$errors): void
    {
        $german = $actor->german;
        $target = $write['station'] ?? null;
        $pid = $item['processId'];
        if ($target !== null && !\in_array($target, ['auto', 'none'], true) && $target !== $item['stationId']) {
            $station = $data['stations'][$target] ?? null;
            if ($station === null || !$station['active'] || $station['process_id'] !== $pid) {
                $errors[] = ['path' => $path . '/stationId', 'message' => $german ? 'Bitte eine aktive Station dieses Arbeitsgangs wählen.' : 'Please choose an active station of this operation.'];

                return;
            }
        }

        $removed = $item['manual']['removed'] ?? [];
        $settings = array_column($item['settings'], null, 'key');
        $defaults = array_filter($settings, static fn (array $s) => ($s['origin']['type'] ?? null) === 'default');
        $moves = $target !== null && $target !== $item['stationId'];
        if ($moves) {
            $settings = array_diff_key($settings, $defaults);
        }
        $suggested = array_column($suggestion['byProcess'][$pid ?? '']['settings'] ?? [], null, 'key');
        foreach ($write['settings'] as $key => $value) {
            $key = (string) $key;
            $type = $data['settingTypes'][$key] ?? null;
            $old = $settings[$key] ?? $defaults[$key] ?? null;
            if ($value === null) {
                if ($old !== null || $moves) {
                    $removed[$key] = self::mark($actor, $now);
                }
                unset($settings[$key], $defaults[$key]);
                continue;
            }
            $unchanged = $old !== null && OrderDeviations::same($old['value'], $value);
            if ($type === null || (!$unchanged && (!$type['active'] || !SettingCatalog::validValue($type, $value, true)))) {
                $errors[] = ['path' => $path . '/settings/' . $key, 'message' => $type === null || !$type['active']
                    ? ($german ? 'Diese Einstellung gibt es nicht oder sie ist inaktiv.' : 'This setting does not exist or is inactive.')
                    : ($german ? \sprintf('Dieser Wert passt nicht zu „%s“.', SettingCatalog::label($type, $key, true)) : \sprintf('This value does not fit “%s”.', SettingCatalog::label($type, $key, false)))];
                continue;
            }
            unset($removed[$key]);
            $rule = $suggested[$key] ?? null;
            if ($rule !== null && OrderDeviations::same($rule['value'], $value)) {
                // gleicher Wert wie eine Vorgabe der alten Maschine bleibt Vorgabe nur, wenn die neue sie auch hat (unten)
                $settings[$key] = ['key' => $key, 'value' => $rule['value'], 'origin' => $rule['origin']];
            } elseif (!$unchanged || $moves && isset($defaults[$key])) {
                $settings[$key] = ['key' => $key, 'value' => $value, 'origin' => ['type' => 'manual', 'ruleId' => null, 'ruleName' => null] + self::mark($actor, $now)];
            }
        }

        if ($target !== null && $target !== $item['stationId']) {
            $stationId = $target;
            $machine = $item['machine'];
            if (\in_array($target, ['auto', 'none'], true)) {
                $stationId = null;
                if ($target === 'auto') {
                    $choice = $this->choose($pid, $settings, $suggestion, $data, $german);
                    $stationId = $choice['stationId'];
                    $machine = $choice['machine'];
                }
            } else {
                $machine ??= $pid !== null ? $this->choose($pid, $settings, $suggestion, $data, $german)['machine'] : null;
            }
            if (\is_array($machine) && $target !== 'auto') {
                $machine['assigned'] = ['stationId' => $stationId, 'by' => $actor->name, 'at' => OpusTime::dateTime($now)];
            }
            if ($stationId === $item['stationId']) {
                $settings += $defaults; // Opus wählt dieselbe Maschine wieder
            } else {
                $item['stationId'] = $stationId;
                $item['machine'] = $machine;
                foreach ($stationId !== null ? $data['stations'][$stationId]['defaults'] : [] as $key => $value) {
                    if (!isset($settings[$key]) && !isset($removed[$key])) {
                        $settings[$key] = ['key' => (string) $key, 'value' => $value, 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]];
                    }
                }
            }
        }
        $item['settings'] = array_values($settings);
        $item['manual']['removed'] = $removed;
        if ($removed === []) {
            unset($item['manual']['removed']);
        }
    }

    /**
     * Maschinenwahl nach den heutigen Regeln, aber für die geplanten Einstellungen.
     *
     * @param array<string, array<string, mixed>> $settings Schlüssel → Einstellung
     * @param array<string, mixed>                $suggestion
     * @param array<string, mixed>                $data
     *
     * @return array{stationId: ?string, machine: array<string, mixed>}
     */
    public function choose(string $processId, array $settings, array $suggestion, array $data, bool $german): array
    {
        $entry = $suggestion['entries'][$processId] ?? [];
        // Vorauftrag: seine Station zählt weiter, seine Einstellungen stehen schon am Schritt
        $repeat = \is_array($entry['repeat'] ?? null) ? ['settings' => []] + $entry['repeat'] : null;
        $settings = array_filter($settings, static fn (array $s) => ($s['origin']['type'] ?? null) !== 'default');
        $pinned = $entry['pinned'] ?? null;
        if ($pinned !== null && (!($data['stations'][$pinned]['active'] ?? false) || self::unsuitable($processId, $pinned, $settings, $data) !== [])) {
            $pinned = null;
        }

        return $this->machineChooser->choose($processId, ['settings' => $settings, 'repeat' => $repeat, 'pinned' => $pinned] + $entry + ['prefer' => [], 'exclude' => []], $data, $german);
    }

    /**
     * Einstellungen, die eine Station nicht kann (geprüft wird nur, was mindestens eine aktive Station des Prozesses pflegt).
     *
     * @param array<string, array<string, mixed>> $settings Schlüssel → Einstellung; Vorgaben der Station zählen nicht
     * @param array<string, mixed>                $data
     *
     * @return list<string>
     */
    public static function unsuitable(string $processId, string $stationId, array $settings, array $data): array
    {
        $active = array_filter($data['processes'][$processId]['stationIds'] ?? [], static fn (string $sid) => $data['stations'][$sid]['active']);
        $keys = [];
        foreach ($settings as $key => $setting) {
            $key = (string) $key;
            if (($setting['origin']['type'] ?? null) === 'default'
                || array_filter($active, static fn (string $sid) => \array_key_exists($key, $data['stations'][$sid]['capabilities'])) === []) {
                continue;
            }
            $capability = $data['stations'][$stationId]['capabilities'][$key] ?? null;
            if ($capability === null || !SettingCatalog::capable($data['settingTypes'][$key] ?? null, $capability, $setting['value'])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Gründe gegen eine Station (admin-route.schema.json#/$defs/machineIssue).
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $suggestion
     * @param array<string, mixed> $data
     *
     * @return list<array{code: string, message: string, settingKey: ?string, ruleName: ?string}>
     */
    public function issues(array $item, string $stationId, array $suggestion, array $data, bool $german): array
    {
        $name = (string) ($data['stations'][$stationId]['name'] ?? '');
        $settings = array_column($item['settings'], null, 'key');
        $issues = [];
        foreach (self::unsuitable((string) $item['processId'], $stationId, $settings, $data) as $key) {
            $type = $data['settingTypes'][$key] ?? null;
            $value = SettingCatalog::valueLabel($type, $settings[$key]['value'], $german);
            if (($type['kind'] ?? null) !== 'select') {
                $value = SettingCatalog::label($type, $key, $german) . ' ' . $value;
            }
            $issues[] = ['code' => 'capability', 'message' => $german ? \sprintf('%s kann „%s“ nicht.', $name, $value) : \sprintf('%s cannot do “%s”.', $name, $value), 'settingKey' => $key, 'ruleName' => null];
        }
        $excluded = $suggestion['entries'][$item['processId'] ?? '']['exclude'][$stationId] ?? null;
        if ($excluded !== null) {
            $rule = (string) ($excluded['ruleName'] ?? '');
            $issues[] = ['code' => 'excluded', 'message' => $german ? \sprintf('Die Regel „%s“ schließt %s aus.', $rule, $name) : \sprintf('The rule “%s” excludes %s.', $rule, $name), 'settingKey' => null, 'ruleName' => $rule];
        }
        if ($data['workspaces'] !== null && !isset($data['workspaces'][$stationId])) {
            $issues[] = ['code' => 'without_workspace', 'message' => $german
                ? \sprintf('%s ist keinem Arbeitsplatz zugeordnet, niemand sähe den Schritt.', $name)
                : \sprintf('%s is not assigned to any workspace; nobody would see the step.', $name), 'settingKey' => null, 'ruleName' => null];
        }

        return $issues;
    }

    /**
     * Warnungen des gezeigten Wegs (README 0.31 §5), nur zu Schritten, die noch warten, und zu weggelassenen.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>       $suggestion
     * @param array<string, mixed>       $data
     * @param array<string, mixed>       $deviations OrderDeviations::of()
     *
     * @return list<array<string, mixed>>
     */
    public function warnings(array $items, array $suggestion, array $data, array $deviations, bool $german): array
    {
        $warnings = [];
        $add = static function (string $code, string $content, string $message, bool $confirm, ?array $item, ?string $settingKey = null) use (&$warnings): void {
            $step = $item !== null ? ($item['id'] ?? $item['ref']) . ':' : '';
            $key = $code . ':' . $step . $content;
            if (\strlen($key) > 190) {
                $key = $code . ':' . $step . md5($content);
            }
            $warnings[] = ['key' => $key, 'code' => $code, 'message' => $message, 'confirm' => $confirm, 'stepId' => $item['id'] ?? null, 'ref' => $item['ref'] ?? null, 'settingKey' => $settingKey];
        };
        $json = static fn (mixed $v): string => \is_string($v) ? $v : (string) json_encode($v);
        $process = static fn (?string $pid): string => isset($data['processes'][$pid ?? '']) ? RoutingEngine::processLabel($data['processes'][$pid], $german) : '';
        $activeProcesses = [];
        foreach ($items as $item) {
            if ($item['status'] !== StepStatus::SKIPPED) {
                $activeProcesses[$item['processId'] ?? ''] = true;
            }
        }

        $values = [];
        $previous = null;
        foreach ($items as $index => $item) {
            if ($item['dropped'] && !isset($activeProcesses[$item['processId'] ?? ''])) {
                $activeProcesses[$item['processId'] ?? ''] = true; // je Prozess einmal
                $name = $process($item['processId']);
                $required = ($data['processes'][$item['processId'] ?? '']['mode'] ?? null) === 'required';
                if (OrderDeviations::fromOrder([$item], $suggestion['byProcess'][$item['processId']] ?? null, $data)) {
                    $add('step_dropped', 'rule', $german
                        ? \sprintf('„%s“ ist bestellt und wird weggelassen. Der Auftrag läuft weiter, der Kundenservice bekommt einen Hinweis.', $name)
                        : \sprintf('“%s” was ordered and is omitted. The work order continues; customer service gets a note.', $name), true, $item);
                } elseif ($required || $item['origin']['type'] === StepOrigin::RULE) {
                    $add('step_dropped', 'required', $german
                        ? \sprintf('„%s“ gehört nach der Einrichtung zum Weg und wird weggelassen.', $name)
                        : \sprintf('“%s” is part of the configured route and is omitted.', $name), true, $item);
                }
            }
            if (!self::open($item)) {
                continue;
            }
            $settings = array_column($item['settings'], null, 'key');
            if ($item['status'] === StepStatus::WAITING) {
                if ($item['stationId'] === null) {
                    $add('machine_missing', '', $german ? \sprintf('Für „%s“ ist noch keine Maschine gewählt.', $process($item['processId'])) : \sprintf('No machine chosen yet for “%s”.', $process($item['processId'])), false, $item);
                } elseif (!$item['shipping'] && !$item['dataCheck']) {
                    foreach ($this->issues($item, $item['stationId'], $suggestion, $data, $german) as $issue) {
                        [$code, $content] = match ($issue['code']) {
                            'capability' => ['machine_unsuitable', $item['stationId'] . ':' . $issue['settingKey'] . '=' . $json($settings[$issue['settingKey']]['value'])],
                            'excluded' => ['machine_unsuitable', $item['stationId'] . ':excluded=' . $issue['ruleName']],
                            default => ['station_without_workspace', $item['stationId']],
                        };
                        $add($code, $content, $issue['message'], true, $item, $issue['settingKey']);
                    }
                }
            }
            foreach ($deviations['marks'][$index] ?? [] as $key => $mark) {
                $label = SettingCatalog::valueLabel($data['settingTypes'][$key] ?? null, $settings[$key]['value'], $german);
                $was = $mark['orderedLabel'][$german ? 'de-DE' : 'en-GB'];
                $add('order_deviation', $key . '=' . $json($settings[$key]['value']), $german
                    ? ($mark['ordered'] === null
                        ? \sprintf('„%s“ ist nicht bestellt. Der Auftrag läuft weiter, der Kundenservice bekommt einen Hinweis.', $label)
                        : \sprintf('Bestellt ist „%s“, geplant „%s“. Der Auftrag läuft weiter, der Kundenservice bekommt einen Hinweis.', $was, $label))
                    : ($mark['ordered'] === null
                        ? \sprintf('“%s” was not ordered. The work order continues; customer service gets a note.', $label)
                        : \sprintf('Ordered “%s”, planned “%s”. The work order continues; customer service gets a note.', $was, $label)), true, $item, (string) $key);
            }
            foreach ($settings as $key => $setting) {
                $values[$key][$json($setting['value'])] ??= ['item' => $item, 'value' => $setting['value']];
            }
            // Reihenfolge der Einrichtung; Verpackung steht immer hinten
            if (!$item['shipping'] && $item['processId'] !== null) {
                if ($previous !== null && ($data['processes'][$previous]['order'] ?? 0) > ($data['processes'][$item['processId']]['order'] ?? 0)) {
                    $add('order_unusual', $previous . '>' . $item['processId'], $german
                        ? \sprintf('„%s“ kommt hier vor „%s“. In der Einrichtung ist es umgekehrt.', $process($previous), $process($item['processId']))
                        : \sprintf('“%s” comes before “%s” here. The configured order is the other way round.', $process($previous), $process($item['processId'])), false, $item);
                }
                $previous = $item['processId'];
            }
        }

        // entfernte Werte aus der Bestellung haben keinen Schritt mit Wert, die Warnung hängt am Merkmal
        foreach ($deviations['items'] as $deviation) {
            if ($deviation['changed']['de-DE'] === 'entfällt' && !str_starts_with($deviation['key'], 'step:') && !self::coveredByDrop($deviation, $items)) {
                $add('order_deviation', $deviation['key'] . '=', $german
                    ? \sprintf('Bestellt ist „%s“, geplant ist nichts. Der Auftrag läuft weiter, der Kundenservice bekommt einen Hinweis.', $deviation['ordered']['de-DE'])
                    : \sprintf('Ordered “%s”, nothing planned. The work order continues; customer service gets a note.', $deviation['ordered']['en-GB']), true, null);
            }
        }

        foreach ($values as $key => $found) {
            if (\count($found) < 2) {
                continue;
            }
            $type = $data['settingTypes'][$key] ?? null;
            $parts = array_map(static fn (array $f) => ($german ? '„' : '“') . SettingCatalog::valueLabel($type, $f['value'], $german) . ($german ? '“' : '”') . ' (' . $process($f['item']['processId']) . ')', $found);
            $add('values_differ', $key . '=' . implode('|', array_map('strval', array_keys($found))), $german
                ? \sprintf('%s ist verschieden: %s.', SettingCatalog::label($type, (string) $key, true), implode(', ', $parts))
                : \sprintf('%s differs: %s.', SettingCatalog::label($type, (string) $key, false), implode(', ', $parts)), false, null, (string) $key);
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed>       $deviation
     * @param list<array<string, mixed>> $items
     */
    private static function coveredByDrop(array $deviation, array $items): bool
    {
        foreach ($items as $item) {
            if ($item['dropped'] && ($item['manual']['dropped']['at'] ?? null) === $deviation['at']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Was der Aufrufer an einem Schritt ändern darf.
     *
     * @param array<string, mixed> $item
     *
     * @return list<string>
     */
    public static function allowedChanges(array $item, string $level): array
    {
        if ($level === RouteLevel::VIEW || $item['dataCheck'] || $item['state'] === 'done') {
            return [];
        }
        if ($item['state'] === 'dropped') {
            return $level === RouteLevel::FULL ? ['restore'] : [];
        }
        if (\in_array($item['status'], self::STARTED, true)) {
            return ['instruction'];
        }
        if ($item['shipping']) {
            return $item['stationId'] === null ? ['station', 'instruction'] : ['instruction'];
        }

        return $item['state'] === 'current' || $level !== RouteLevel::FULL
            ? ['station', 'settings', 'instruction']
            : ['station', 'settings', 'instruction', 'move', 'drop'];
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function lockedReason(array $item, bool $german): ?string
    {
        return match (true) {
            \in_array($item['state'], ['done', 'dropped'], true) => null,
            $item['dataCheck'] => $german ? 'Die Datenprüfung lässt sich im Weg nicht ändern.' : 'The data check cannot be changed in the route.',
            $item['state'] === 'current' => $german ? 'Hier liegt der Auftrag gerade. Anderer Arbeitsplatz: „Verschieben“.' : 'The work order is here right now. Other workplace: “Move”.',
            $item['shipping'] => $german ? 'Die Verpackung bleibt immer der letzte Schritt.' : 'Packing always remains the last step.',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $write
     */
    private static function wantsChange(array $item, array $write): bool
    {
        if (isset($write['station']) && $write['station'] !== $item['stationId']) {
            return true;
        }
        $settings = array_column($item['settings'], 'value', 'key');
        foreach ($write['settings'] as $key => $value) {
            if ($value === null ? \array_key_exists($key, $settings) : !(\array_key_exists($key, $settings) && OrderDeviations::same($settings[$key], $value))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{level: string, stationName: ?string, reason: ?string} $access
     */
    private static function notAllowed(string $kind, array $access, bool $german): string
    {
        if ($access['stationName'] === null) {
            return (string) $access['reason'];
        }
        $verbs = ['drop' => ['weglassen', 'omitted'], 'restore' => ['zurückholen', 'restored'], 'add' => ['hinzufügen', 'added'], 'move' => ['umordnen', 'reordered']];

        return $german
            ? \sprintf('An „%s“ lassen sich Maschine, Einstellungen und Anweisungen ändern, aber keine Schritte %s.', $access['stationName'], $verbs[$kind][0])
            : \sprintf('At “%s” you can change machine, settings and instructions, but steps cannot be %s.', $access['stationName'], $verbs[$kind][1]);
    }

    /**
     * Neue Reihenfolge: genannte Schritte wie gewünscht; alle anderen bleiben hinter ihrem bisherigen Vorgänger.
     *
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $listed
     *
     * @return list<array<string, mixed>>
     */
    private static function merge(array $items, array $listed): array
    {
        $result = $listed;
        $ids = array_flip(array_filter(array_column($listed, 'id')));
        $previous = null;
        foreach ($items as $item) {
            if (!isset($ids[$item['id']])) {
                $at = 0;
                foreach ($result as $k => $r) {
                    if ($previous !== null && $r['id'] === $previous) {
                        $at = $k + 1;
                    }
                }
                array_splice($result, $at, 0, [$item]);
            }
            $previous = $item['id'];
        }

        // Begonnene und fertige Schritte liegen nie hinter wartenden, vor denen sie vorher lagen
        return $result;
    }

    /**
     * Schritte, deren Reihenfolge untereinander sich geändert hat.
     *
     * @param list<string> $before
     * @param list<string> $after
     *
     * @return list<string>
     */
    private static function inversions(array $before, array $after): array
    {
        $rank = array_flip($before);
        $moved = [];
        foreach ($after as $i => $a) {
            foreach (\array_slice($after, $i + 1) as $b) {
                if ($rank[$a] > $rank[$b]) {
                    $moved[$a] = $moved[$b] = true;
                }
            }
        }

        return array_map('strval', array_keys($moved));
    }

    /**
     * @param list<array<string, mixed>> $current
     * @param list<array<string, mixed>> $suggested
     *
     * @return array{0: array<string, mixed>, 1: bool} Werte für stepWrite.settings, gleich?
     */
    private static function settingsWrite(array $current, array $suggested): array
    {
        $now = array_column($current, 'value', 'key');
        $want = array_column($suggested, 'value', 'key');

        return [$want + array_map(static fn () => null, array_diff_key($now, $want)), self::changedKeys($current, $suggested) === []];
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     *
     * @return list<string> Einstellungen mit anderem Wert
     */
    public static function changedKeys(array $before, array $after): array
    {
        $a = array_column($before, 'value', 'key');
        $b = array_column($after, 'value', 'key');
        $keys = [];
        foreach (array_keys($a + $b) as $key) {
            if (!\array_key_exists($key, $a) || !\array_key_exists($key, $b) || !OrderDeviations::same($a[$key], $b[$key])) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * @return array{by: array<string, mixed>, at: ?string}
     */
    public static function mark(Actor $actor, \DateTimeImmutable $now): array
    {
        return ['by' => $actor->toArray(), 'at' => OpusTime::dateTime($now)];
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $data
     */
    public static function itemName(array $item, array $data, bool $german): string
    {
        $process = $data['processes'][$item['processId'] ?? ''] ?? null;

        return $process !== null ? RoutingEngine::processLabel($process, $german) : (string) ($data['stations'][$item['stationId'] ?? '']['name'] ?? '?');
    }
}
