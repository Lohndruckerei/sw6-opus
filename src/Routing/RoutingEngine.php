<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Routing\Condition\RoutingConditionInterface;
use Lohndruckerei\Opus\Service\JobService;

/**
 * Regelbasiertes Routing (KONZEPT 2; ab 0.7 KONZEPT-STATIONEN §5, README 0.7). Die Route besteht aus Prozessen: die
 * aktiven Pflichtprozesse, verändert durch die aktiven Regeln (Priorität absteigend, dann Name); je Prozess wählt der
 * MachineChooser die Maschine (ein Schritt ohne Maschine ist möglich). Reihenfolge = position des Prozesses.
 *
 * Aktionen:
 * - {type: addProcess, processId, note?} / {type: removeProcess, processId}          0.7
 * - {type: setSetting, processId, settingKey, value}   0.7, die zuerst angewendete Regel gewinnt
 * - {type: preferStation, stationId} / {type: excludeStation, stationId}             0.7, Maschinenwahl
 * - {type: addStation, stationId, note?}               Prozess der Station dazu, Station festgelegt (schon da → note_added)
 * - {type: removeStation, stationId}                   Schritt an der Station entfernen
 * - {type: replaceStation, stationId, withStationId, note?}  ersetzen, z. B. Schneiden (Hand) → Plotter
 * - {type: setNote, stationId, note}                   Hinweis an den Schritt der Station (wird angehängt)
 * - {type: setPriority, value}                         Priorität des Jobs setzen
 * Nicht angewendete Aktionen haben einen reason-Code (REASONS, admin-routing.schema.json).
 *
 * route() ist für das Anlegen eines Jobs; run() liefert zusätzlich den Ablauf je Regel (für den Simulator) und nimmt
 * auf Wunsch eine eigene Regelliste (Entwurf).
 */
class RoutingEngine
{
    public const REASONS = ['unknown_station', 'not_in_route', 'already_in_route', 'note_added', 'replacement_unknown', 'empty_note', 'missing_value', 'unknown_action',
        'unknown_process', 'process_inactive', 'process_not_in_route', 'unknown_setting', 'invalid_value', 'setting_already_set', 'station_inactive',
        'unmapped', 'order_value_ignored', 'order_value_missing'];
    public const ACTIONS = ['addStation', 'removeStation', 'replaceStation', 'setNote', 'setPriority', 'addProcess', 'removeProcess', 'setSetting', 'setSettingFromOrder', 'preferStation', 'excludeStation'];
    /** Aktionen wie vor 0.7 (Phase 3, nach der Maschinenwahl) */
    public const STATION_ACTIONS = ['addStation', 'removeStation', 'replaceStation', 'setNote'];
    /** 0.7: Aktionen mit Prozess (Phase 1) */
    public const PROCESS_ACTIONS = ['addProcess', 'removeProcess', 'setSetting', 'setSettingFromOrder'];

    /** @var array<string, RoutingConditionInterface> */
    private array $conditions = [];

    /**
     * @param iterable<RoutingConditionInterface> $conditions getaggt mit opus.routing_condition
     */
    public function __construct(iterable $conditions, private readonly Connection $connection, private readonly MachineChooser $machineChooser, private readonly MensuraVocabulary $mensuraVocabulary)
    {
        foreach ($conditions as $condition) {
            $this->conditions[$condition->type()] = $condition;
        }
    }

    /**
     * @return list<string> verfügbare Bedingungstypen (plus all/any)
     */
    public function conditionTypes(): array
    {
        return array_keys($this->conditions);
    }

    public function condition(string $type): ?RoutingConditionInterface
    {
        return $this->conditions[$type] ?? null;
    }

    /**
     * @return array{steps: list<array{processId: string, processName: string, stationId: ?string, shortName: string, name: string, origin: array{type: string, ruleId: ?string, ruleName: ?string}, note: ?string, settings: list<array<string, mixed>>, machine: array<string, mixed>}>, priority: int, rules: list<array{id: string, name: string}>, repeat: ?array<string, mixed>}
     */
    public function route(RoutingInput $input): array
    {
        $result = $this->run($input);
        unset($result['trace'], $result['stations'], $result['processes'], $result['settingTypes'], $result['entries']);
        $result['rules'] = array_map(static fn (array $r) => ['id' => (string) $r['id'], 'name' => $r['name']], $result['rules']);
        foreach ($result['steps'] as &$step) {
            unset($step['origin']['draft']);
            foreach ($step['settings'] as &$setting) {
                unset($setting['origin']['draft']);
            }
            unset($setting);
        }

        return $result;
    }

    /**
     * Route einer Position ohne Druck (Zubehör, z. B. Abstandshalter SW10501; Benutzer 09.12.): nur der Prozess der
     * Versand-Station (code shipping, bei der Lohndruckerei „Verpackung“), an genau dieser Station.
     * Ohne Versand-Station der letzte aktive Pflichtprozess. Keine Regeln, kein RIP,
     * kein Druck; „Sortieren/Bündeln“ nur von Hand an der Akte (fertige Ware muss nicht sortiert werden).
     *
     * @return array{steps: list<array<string, mixed>>, priority: int, rules: list<array{id: string, name: string}>, repeat: null}
     */
    public function routeWithoutPrint(RoutingInput $input): array
    {
        return $this->routeForProcesses($input, []);
    }

    /**
     * 0.18 (Wareneingang, Ordo 1.22 5.13.8): je aktivem Prozess aus $processIds ein Schritt (Reihenfolge der Prozesse,
     * Maschine per Automatik), danach wie routeWithoutPrint() die Versand-Station. Unbekannte oder inaktive Prozesse und
     * der Prozess der Versand-Station selbst werden übergangen. Leere Liste = routeWithoutPrint().
     *
     * @param list<string> $processIds
     *
     * @return array{steps: list<array<string, mixed>>, priority: int, rules: list<array{id: string, name: string}>, repeat: null}
     */
    public function routeForProcesses(RoutingInput $input, array $processIds): array
    {
        $data = $this->machineChooser->load();
        $stations = $data['stations'];
        $processes = $data['processes'];
        $priority = $input->express ? JobService::EXPRESS_PRIORITY : 0;

        $pid = null;
        $pinned = null;
        foreach ($stations as $sid => $station) {
            $process = $processes[$station['process_id'] ?? ''] ?? null;
            if ($station['code'] === StationCode::SHIPPING && $station['active'] && $process !== null && $process['active']) {
                $pid = (string) $station['process_id'];
                $pinned = (string) $sid;
                break;
            }
        }
        if ($pid === null) {
            foreach (array_reverse($processes, true) as $id => $process) {
                if ($process['active'] && $process['mode'] === 'required') {
                    $pid = (string) $id;
                    break;
                }
            }
        }
        if ($pid === null) {
            return ['steps' => [], 'priority' => $priority, 'rules' => [], 'repeat' => null];
        }

        $wanted = array_flip(array_map('strtolower', array_filter($processIds, 'is_string')));
        $steps = [];
        // $processes ist nach Position sortiert (MachineChooser::load)
        foreach ($processes as $id => $process) {
            if (isset($wanted[(string) $id]) && $process['active'] && (string) $id !== $pid) {
                $steps[] = $this->processStep((string) $id, null, $data);
            }
        }
        $steps[] = $this->processStep($pid, $pinned, $data);

        return ['steps' => $steps, 'priority' => $priority, 'rules' => [], 'repeat' => null];
    }

    /**
     * Ein Routen-Schritt für einen Prozess (Maschine per Automatik bzw. festgelegt), Vorgaben der Maschine als Einstellungen.
     *
     * @param array<string, mixed> $data aus MachineChooser::load()
     *
     * @return array<string, mixed>
     */
    private function processStep(string $pid, ?string $pinned, array $data): array
    {
        $stations = $data['stations'];
        $processes = $data['processes'];
        $entry = self::entry(['type' => StepOrigin::ROUTE, 'ruleId' => null, 'ruleName' => null]);
        $entry['pinned'] = $pinned;
        $choice = $this->machineChooser->choose($pid, $entry, $data, true);
        $sid = $choice['stationId'];
        $settings = [];
        if ($sid !== null) {
            foreach ($stations[$sid]['defaults'] as $key => $value) {
                $settings[] = ['key' => (string) $key, 'value' => $value, 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]];
            }
        }

        return [
            'processId' => $pid,
            'processName' => (string) $processes[$pid]['name'],
            'stationId' => $sid,
            'shortName' => $sid !== null ? (string) $stations[$sid]['short_name'] : '',
            'name' => $sid !== null ? (string) $stations[$sid]['name'] : (string) $processes[$pid]['name'],
            'origin' => $entry['origin'],
            'note' => null,
            'settings' => $settings,
            'machine' => $choice['machine'],
        ];
    }

    /**
     * Gespeicherte aktive Regeln in Anwendungsreihenfolge.
     *
     * @return list<array{id: ?string, name: string, priority: int, conditions: mixed, actions: list<mixed>, draft: bool}>
     */
    public function storedRules(): array
    {
        $rules = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, priority, conditions, actions FROM ld_opus_routing_rule WHERE active = 1 ORDER BY priority DESC, name'
        ) as $row) {
            $rules[] = [
                'id' => $row['id'],
                'name' => (string) $row['name'],
                'priority' => (int) $row['priority'],
                'conditions' => \is_string($row['conditions']) ? json_decode($row['conditions'], true) : null,
                'actions' => \is_string($row['actions']) ? (json_decode($row['actions'], true) ?: []) : [],
                'draft' => false,
            ];
        }

        return $rules;
    }

    /**
     * Wertet die Regeln aus. Mit $rules = null die gespeicherten aktiven Regeln, sonst genau diese (schon sortiert).
     *
     * 0.7 in drei Phasen (README 0.7): (1) Absicht – Pflichtprozesse, addProcess/removeProcess, setSetting,
     * preferStation/excludeStation; (2) Maschinenwahl je Prozess (MachineChooser); (3) Stationsaktionen wie vor 0.7
     * (addStation, removeStation, replaceStation, setNote) in Regel-Reihenfolge. setPriority wirkt sofort.
     *
     * @param list<array{id: ?string, name: string, priority: int, conditions: mixed, actions: list<mixed>, draft: bool}>|null $rules
     *
     * @return array{steps: list<array<string, mixed>>, priority: int, rules: list<array{id: ?string, name: string, draft: bool}>, trace: list<array<string, mixed>>, stations: array<string, array<string, mixed>>, processes: array<string, array<string, mixed>>, settingTypes: array<string, array<string, mixed>>, entries: array<string, array<string, mixed>>}
     *         entries (0.31): je Prozess, was die Maschinenwahl bestimmt hat (prefer, exclude, pinned, repeat)
     */
    public function run(RoutingInput $input, ?array $rules = null, bool $german = true, ?array $data = null): array
    {
        $data ??= $this->machineChooser->load();
        $stations = $data['stations'];
        $processes = $data['processes'];
        $types = $data['settingTypes'];

        // Phase 1: Pflichtprozesse (aktiv, mode required)
        $route = [];
        foreach ($processes as $pid => $process) {
            if ($process['active'] && $process['mode'] === 'required') {
                $route[$pid] = self::entry(['type' => StepOrigin::ROUTE, 'ruleId' => null, 'ruleName' => null]);
            }
        }
        $priority = $input->express ? JobService::EXPRESS_PRIORITY : 0;
        $trace = [];
        $deferred = [];
        $intents = [];
        $ctx = ['stations' => $stations, 'processes' => $processes, 'types' => $types, 'german' => $german, 'input' => $input, 'vocabulary' => $this->lazyVocabulary($german)];

        foreach ($rules ?? $this->storedRules() as $r => $rule) {
            $matched = $this->group($rule['conditions'], $input);
            $actions = [];
            if ($matched) {
                $origin = ['type' => StepOrigin::RULE, 'ruleId' => $rule['id'], 'ruleName' => $rule['name']] + ($rule['draft'] ? ['draft' => true] : []);
                foreach ($rule['actions'] as $a => $action) {
                    $action = \is_array($action) ? $action : [];
                    $type = \in_array($action['type'] ?? null, self::ACTIONS, true) ? $action['type'] : 'unknown';
                    if (\in_array($type, self::STATION_ACTIONS, true)) {
                        $actions[$a] = null;
                        $deferred[] = [$r, $a, $action, $origin];
                        continue;
                    }
                    $actions[$a] = $this->applyIntent($type, $action, $origin, $ctx, $route, $intents, $priority, $r, $a);
                }
            }
            $trace[$r] = ['ruleId' => $rule['id'], 'name' => $rule['name'], 'priority' => $rule['priority'], 'draft' => $rule['draft'], 'matched' => $matched, 'actions' => $actions];
        }

        // Ende Phase 1: Einstellungen und Vorlieben nur für Prozesse, die in der Route sind
        foreach ($intents as [$r, $a, $pid, $kind, $payload]) {
            if (!isset($route[$pid])) {
                $trace[$r]['actions'][$a] = self::result($trace[$r]['actions'][$a], false, 'process_not_in_route', $ctx);
                continue;
            }
            if ($kind === 'setting') {
                $route[$pid]['settings'][$payload['key']] ??= ['value' => $payload['value'], 'origin' => $payload['origin']];
            } else {
                $route[$pid][$kind][$payload['stationId']] ??= $payload['origin'];
            }
        }

        // 0.9: Vorauftrag je Prozess, der in der neuen Route ist (die Route selbst kommt nur aus der neuen Konfiguration)
        $repeat = $input->repeat;
        foreach ($route as $pid => &$entry) {
            $previous = $repeat['processes'][$pid] ?? null;
            if ($previous !== null) {
                $entry['repeat'] = [
                    'stationId' => $previous['stationId'],
                    'jobNumber' => (string) $repeat['jobNumber'],
                    'settings' => self::repeatSettings($previous['settings'], $types),
                ];
            }
        }
        unset($entry);

        // Phase 2: Maschine je Prozess
        foreach ($route as $pid => &$entry) {
            $choice = $this->machineChooser->choose($pid, $entry, $data, $german);
            $entry['stationId'] = $choice['stationId'];
            $entry['machine'] = $choice['machine'];
            $entry['repeatMachine'] = $choice['repeat']['result'] ?? null;
        }
        unset($entry);

        // Phase 3: Stationsaktionen wie vor 0.7, in Regel-Reihenfolge
        foreach ($deferred as [$r, $a, $action, $origin]) {
            $trace[$r]['actions'][$a] = $this->applyStation($action, $origin, $ctx, $data, $route);
        }

        // 0.9: Einstellungen des Vorauftrags gelten, wo die gewählte Station sie kann – auch gegen setSetting aus Regeln
        $repeatSummary = $repeat !== null ? $this->applyRepeat($repeat, $route, $data) : null;

        $applied = [];
        $trace = array_values($trace);
        foreach ($trace as &$t) {
            $t['actions'] = array_values($t['actions']);
            if (array_filter($t['actions'], static fn (array $x) => $x['applied']) !== []) {
                $applied[] = ['id' => $t['ruleId'], 'name' => $t['name'], 'draft' => $t['draft']];
            }
        }
        unset($t);

        // Einstellungen: Regelwerte plus Vorgaben der gewählten Station für Schlüssel ohne Regel
        uksort($route, static fn (string $a, string $b) => $processes[$a]['order'] <=> $processes[$b]['order']);
        $steps = [];
        foreach ($route as $pid => $entry) {
            $sid = $entry['stationId'];
            $settings = [];
            foreach ($entry['settings'] as $key => $s) {
                $settings[] = ['key' => (string) $key, 'value' => $s['value'], 'origin' => $s['origin']];
            }
            if ($sid !== null) {
                foreach ($stations[$sid]['defaults'] as $key => $value) {
                    if (!isset($entry['settings'][$key])) {
                        $settings[] = ['key' => (string) $key, 'value' => $value, 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]];
                    }
                }
            }
            $steps[] = [
                'processId' => $pid,
                'processName' => (string) $processes[$pid]['name'],
                'stationId' => $sid,
                'shortName' => $sid !== null ? (string) $stations[$sid]['short_name'] : '',
                'name' => $sid !== null ? (string) $stations[$sid]['name'] : (string) $processes[$pid]['name'],
                'origin' => $entry['origin'],
                'note' => $entry['note'],
                'settings' => $settings,
                'machine' => $entry['machine'],
            ];
        }

        return ['steps' => $steps, 'priority' => $priority, 'rules' => $applied, 'trace' => $trace, 'stations' => $stations, 'processes' => $processes, 'settingTypes' => $types, 'repeat' => $repeatSummary, 'entries' => $route];
    }

    /**
     * 0.12.1: Namen aus dem Mensura-Vokabular für Begründungen, nur bei Bedarf geladen (einmal je Lauf).
     *
     * @return \Closure(): array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{label: string, values: array<string, string>}>}
     */
    private function lazyVocabulary(bool $german): \Closure
    {
        $loaded = null;

        return function () use (&$loaded, $german): array {
            return $loaded ??= ($this->mensuraVocabulary->read($german) ?? [[], [], []]);
        };
    }

    /**
     * 0.12.1: Name eines Werts aus der Bestellung – Name aus der Bestellung, sonst aus dem Vokabular, sonst null.
     *
     * @param array{type: string, group: ?string, groupLabel: ?string, key: string, label: ?string} $orderValue
     * @param array<string, mixed> $ctx
     */
    private static function valueName(array $orderValue, array $ctx): ?string
    {
        if ($orderValue['label'] !== null) {
            return $orderValue['label'];
        }
        $vocabulary = ($ctx['vocabulary'])();

        return $orderValue['type'] === 'material'
            ? ($vocabulary[1][$orderValue['key']] ?? null)
            : ($vocabulary[2][(string) $orderValue['group']]['values'][$orderValue['key']] ?? null);
    }

    /**
     * 0.12.1: Name einer Optionsgruppe – aus der Bestellung, sonst aus dem Vokabular, sonst der Schlüssel.
     *
     * @param array<string, mixed> $ctx
     */
    private static function groupName(string $group, array $ctx): string
    {
        $fromOrder = $ctx['input']->optionLabels[$group]['groupLabel'] ?? null;

        return $fromOrder ?? (($ctx['vocabulary'])()[2][$group]['label'] ?? $group);
    }

    /**
     * 0.9: nur Einstellungsarten mit repeat (Schlüssel → Wert).
     *
     * @param array<string, mixed>                $settings
     * @param array<string, array<string, mixed>> $types
     *
     * @return array<string, mixed>
     */
    private static function repeatSettings(array $settings, array $types): array
    {
        return array_filter($settings, static fn (mixed $value, int|string $key) => ($types[(string) $key]['repeat'] ?? false) === true, \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * 0.9: Einstellungen des Vorauftrags nach der Maschinenwahl übernehmen (Herkunft repeat) und das Ergebnis für den
     * Schnappschuss am Job (repeatOf.settings/machines) zusammenstellen.
     *
     * @param array{jobNumber: string, processes: array<string, array{stationId: ?string, stationName: ?string, settings: array<string, mixed>}>} $repeat
     * @param array<string, array<string, mixed>> $route
     * @param array<string, mixed>                $data
     *
     * @return array{jobNumber: string, settings: list<array{processId: string, key: string, value: mixed, result: string}>, machines: list<array{processId: string, stationId: string, stationName: ?string, result: string}>}
     */
    private function applyRepeat(array $repeat, array &$route, array $data): array
    {
        $stations = $data['stations'];
        $origin = ['type' => 'repeat', 'ruleId' => null, 'ruleName' => null, 'repeatJobNumber' => (string) $repeat['jobNumber']];
        $settings = [];
        $machines = [];
        foreach ($repeat['processes'] as $pid => $previous) {
            $pid = (string) $pid;
            $values = self::repeatSettings($previous['settings'], $data['settingTypes']);
            if (!isset($route[$pid])) {
                foreach ($values as $key => $value) {
                    $settings[] = ['processId' => $pid, 'key' => (string) $key, 'value' => $value, 'result' => 'not_in_route'];
                }
                continue;
            }
            $sid = $route[$pid]['stationId'];
            $active = array_values(array_filter($data['processes'][$pid]['stationIds'] ?? [], static fn (string $id) => $stations[$id]['active']));
            foreach ($values as $key => $value) {
                $key = (string) $key;
                $maintained = array_filter($active, static fn (string $id) => \array_key_exists($key, $stations[$id]['capabilities']));
                $capability = $sid !== null ? ($stations[$sid]['capabilities'][$key] ?? null) : null;
                // wie 0.7: pflegt die gewählte Station den Schlüssel, entscheidet ihre Fähigkeit; pflegt ihn keine aktive
                // Station des Prozesses, gilt der Wert; pflegen ihn nur andere, kann die gewählte ihn nicht
                $capable = $capability !== null
                    ? SettingCatalog::capable($data['settingTypes'][$key] ?? null, $capability, $value)
                    : $maintained === [];
                if ($capable) {
                    $route[$pid]['settings'][$key] = ['value' => $value, 'origin' => $origin];
                }
                $settings[] = ['processId' => $pid, 'key' => $key, 'value' => $value, 'result' => $capable ? 'applied' : 'capability'];
            }
            if ($previous['stationId'] !== null && ($route[$pid]['repeatMachine'] ?? null) !== null) {
                $machines[] = [
                    'processId' => $pid,
                    'stationId' => $previous['stationId'],
                    'stationName' => $previous['stationName'],
                    'result' => (string) $route[$pid]['repeatMachine'],
                ];
            }
        }

        return ['jobNumber' => (string) $repeat['jobNumber'], 'settings' => $settings, 'machines' => $machines];
    }

    /**
     * @param array<string, mixed> $origin
     *
     * @return array<string, mixed>
     */
    private static function entry(array $origin): array
    {
        return ['origin' => $origin, 'note' => null, 'settings' => [], 'prefer' => [], 'exclude' => [], 'pinned' => null, 'stationId' => null, 'machine' => null, 'repeat' => null, 'repeatMachine' => null];
    }

    /**
     * Phase 1: addProcess, removeProcess, setSetting, preferStation, excludeStation, setPriority, unbekannte Aktion.
     *
     * @param array<string, mixed>                $action
     * @param array<string, mixed>                $origin
     * @param array<string, mixed>                $ctx
     * @param array<string, array<string, mixed>> $route
     * @param list<array{0: int, 1: int, 2: string, 3: string, 4: array<string, mixed>}> $intents
     *
     * @return array<string, mixed>
     */
    private function applyIntent(string $type, array $action, array $origin, array $ctx, array &$route, array &$intents, int &$priority, int $r, int $a): array
    {
        $pid = \is_string($action['processId'] ?? null) ? strtolower($action['processId']) : null;
        $sid = \is_string($action['stationId'] ?? null) ? strtolower($action['stationId']) : null;
        $note = \is_string($action['note'] ?? null) && trim($action['note']) !== '' ? trim($action['note']) : null;
        $base = ['type' => $type, 'applied' => false, 'stationId' => $sid, 'withStationId' => null, 'processId' => $pid, 'setting' => null, 'reason' => null, 'info' => null];
        $done = static fn (bool $applied, ?string $reason = null, array $extra = []) => self::result($extra + $base, $applied, $reason, $ctx);
        $processes = $ctx['processes'];

        switch ($type) {
            case 'addProcess':
                if ($pid === null) {
                    return $done(false, 'missing_value');
                }
                if (!isset($processes[$pid])) {
                    return $done(false, 'unknown_process');
                }
                if (!$processes[$pid]['active']) {
                    return $done(false, 'process_inactive');
                }
                if (isset($route[$pid])) {
                    if ($note !== null) {
                        $route[$pid]['note'] = $route[$pid]['note'] !== null ? $route[$pid]['note'] . "\n" . $note : $note;

                        return $done(true, 'note_added');
                    }

                    return $done(false, 'already_in_route');
                }
                $route[$pid] = self::entry($origin);
                $route[$pid]['note'] = $note;

                return $done(true);
            case 'removeProcess':
                if ($pid === null) {
                    return $done(false, 'missing_value');
                }
                if (!isset($processes[$pid])) {
                    return $done(false, 'unknown_process');
                }
                if (!isset($route[$pid])) {
                    return $done(false, 'process_not_in_route');
                }
                unset($route[$pid]);

                return $done(true);
            case 'setSetting':
                $key = \is_string($action['settingKey'] ?? null) ? $action['settingKey'] : null;
                if ($pid === null || $key === null || !\array_key_exists('value', $action)) {
                    return $done(false, 'missing_value');
                }
                if (!isset($processes[$pid])) {
                    return $done(false, 'unknown_process');
                }
                $settingType = $ctx['types'][$key] ?? null;
                $setting = ['key' => $key, 'value' => $action['value'], 'origin' => $origin];
                if ($settingType === null) {
                    return $done(false, 'unknown_setting', ['setting' => $setting]);
                }
                if (!SettingCatalog::validValue($settingType, $action['value'])) {
                    return $done(false, 'invalid_value', ['setting' => $setting]);
                }
                foreach ($intents as $intent) {
                    if ($intent[2] === $pid && $intent[3] === 'setting' && $intent[4]['key'] === $key) {
                        return $done(false, 'setting_already_set', ['setting' => $setting, 'previous' => $intent[4]]);
                    }
                }
                $intents[] = [$r, $a, $pid, 'setting', $setting];

                return $done(true, null, ['setting' => $setting]);
            case 'setSettingFromOrder':
                return $this->applyFromOrder($action, $pid, $origin, $ctx, $intents, $r, $a, $done);
            case 'preferStation':
            case 'excludeStation':
                if ($sid === null) {
                    return $done(false, 'missing_value');
                }
                $station = $ctx['stations'][$sid] ?? null;
                if ($station === null || $station['process_id'] === null) {
                    return $done(false, 'unknown_station');
                }
                if (!$station['active']) {
                    return $done(false, 'station_inactive');
                }
                $intents[] = [$r, $a, (string) $station['process_id'], $type === 'preferStation' ? 'prefer' : 'exclude', ['stationId' => $sid, 'origin' => $origin]];

                return $done(true, null, ['processId' => (string) $station['process_id']]);
            case 'setPriority':
                if (!is_numeric($action['value'] ?? null)) {
                    return $done(false, 'missing_value');
                }
                $priority = (int) $action['value'];

                return $done(true);
            default:
                return $done(false, 'unknown_action');
        }
    }

    /**
     * 0.10 (N11): Einstellung mit dem Wert aus der Bestellung (Optionsgruppe oder Material). Abbildung: map, sonst
     * select = Schlüssel (wenn Option), text = Name aus der Bestellung (sonst Schlüssel), number/bool nur über map.
     * Vorrang wie setSetting (erste angewendete Regel gewinnt).
     *
     * @param array<string, mixed> $action
     * @param array<string, mixed> $origin
     * @param array<string, mixed> $ctx
     * @param list<array{0: int, 1: int, 2: string, 3: string, 4: array<string, mixed>}> $intents
     *
     * @return array<string, mixed>
     */
    private function applyFromOrder(array $action, ?string $pid, array $origin, array $ctx, array &$intents, int $r, int $a, \Closure $done): array
    {
        $key = \is_string($action['settingKey'] ?? null) ? $action['settingKey'] : null;
        $source = self::orderSourceSpec($action['source'] ?? null);
        if ($pid === null || $key === null || $source === null) {
            return $done(false, 'missing_value', ['orderValue' => null, 'settingKey' => $key]);
        }
        if (!isset($ctx['processes'][$pid])) {
            return $done(false, 'unknown_process', ['orderValue' => null, 'settingKey' => $key]);
        }
        $settingType = $ctx['types'][$key] ?? null;
        if ($settingType === null) {
            return $done(false, 'unknown_setting', ['orderValue' => null, 'setting' => ['key' => $key, 'value' => null, 'origin' => $origin]]);
        }
        $orderValue = self::orderValue($source, $ctx['input']);
        if ($orderValue === null) {
            return $done(false, 'order_value_missing', ['orderValue' => null, 'settingKey' => $key, 'source' => $source]);
        }
        $map = \is_array($action['map'] ?? null) ? $action['map'] : [];
        if (\array_key_exists($orderValue['key'], $map)) {
            $value = $map[$orderValue['key']];
            if ($value === null) {
                return $done(false, 'order_value_ignored', ['orderValue' => $orderValue, 'settingKey' => $key]);
            }
        } else {
            $value = match ($settingType['kind']) {
                'select' => $orderValue['key'],
                'text' => mb_substr(self::valueName($orderValue, $ctx) ?? $orderValue['key'], 0, 255), // 0.12.1: sonst Name aus dem Vokabular
                default => null,
            };
        }
        if ($value === null || !SettingCatalog::validValue($settingType, $value)) {
            return $done(false, 'unmapped', ['orderValue' => $orderValue, 'settingKey' => $key]);
        }
        $setting = ['key' => $key, 'value' => $value, 'origin' => $origin + ['orderSource' => $orderValue]];
        foreach ($intents as $intent) {
            if ($intent[2] === $pid && $intent[3] === 'setting' && $intent[4]['key'] === $key) {
                return $done(false, 'setting_already_set', ['setting' => $setting, 'orderValue' => $orderValue, 'previous' => $intent[4]]);
            }
        }
        $intents[] = [$r, $a, $pid, 'setting', $setting];

        return $done(true, null, ['setting' => $setting, 'orderValue' => $orderValue]);
    }

    /**
     * 0.10: {type: option, group} | {type: material}, sonst null.
     *
     * @return array{type: string, group: ?string}|null
     */
    public static function orderSourceSpec(mixed $source): ?array
    {
        if (!\is_array($source)) {
            return null;
        }
        if (($source['type'] ?? null) === 'material') {
            return ['type' => 'material', 'group' => null];
        }
        if (($source['type'] ?? null) === 'option' && \is_string($source['group'] ?? null) && trim($source['group']) !== '') {
            return ['type' => 'option', 'group' => trim($source['group'])];
        }

        return null;
    }

    /**
     * 0.10: der Wert aus der Bestellung als orderSource (Vertrag admin-setting#/$defs/orderSource), null = nicht gewählt.
     *
     * @param array{type: string, group: ?string} $source
     *
     * @return array{type: string, group: ?string, groupLabel: ?string, key: string, label: ?string}|null
     */
    private static function orderValue(array $source, RoutingInput $input): ?array
    {
        if ($source['type'] === 'material') {
            return $input->material !== null && $input->material !== ''
                ? ['type' => 'material', 'group' => null, 'groupLabel' => null, 'key' => $input->material, 'label' => $input->materialLabel]
                : null;
        }
        $group = (string) $source['group'];
        $key = $input->options[$group] ?? null;
        if ($key === null || $key === '') {
            return null;
        }

        return ['type' => 'option', 'group' => $group, 'groupLabel' => $input->optionLabels[$group]['groupLabel'] ?? null, 'key' => $key, 'label' => $input->optionLabels[$group]['valueLabel'] ?? null];
    }

    /**
     * Phase 3: Stationsaktionen wie vor 0.7, jetzt über den Prozess der Station (README 0.7, „Bestehende Routen“).
     *
     * @param array<string, mixed>                $action
     * @param array<string, mixed>                $origin
     * @param array<string, mixed>                $ctx
     * @param array<string, mixed>                $data
     * @param array<string, array<string, mixed>> $route
     *
     * @return array<string, mixed>
     */
    private function applyStation(array $action, array $origin, array $ctx, array $data, array &$route): array
    {
        $type = (string) $action['type'];
        $id = \is_string($action['stationId'] ?? null) ? strtolower($action['stationId']) : null;
        $with = \is_string($action['withStationId'] ?? null) ? strtolower($action['withStationId']) : null;
        $note = \is_string($action['note'] ?? null) && trim($action['note']) !== '' ? trim($action['note']) : null;
        $stations = $ctx['stations'];
        $base = ['type' => $type, 'applied' => false, 'stationId' => $id, 'withStationId' => $with, 'processId' => null, 'setting' => null, 'reason' => null, 'info' => null];
        $done = static fn (bool $applied, ?string $reason = null) => self::result($base, $applied, $reason, $ctx);
        $usable = static fn (?string $sid) => $sid !== null && isset($stations[$sid]) && $stations[$sid]['active'] && $stations[$sid]['process_id'] !== null;
        $stepOf = static function (?string $sid) use (&$route): ?string {
            foreach ($route as $pid => $entry) {
                if ($sid !== null && $entry['stationId'] === $sid) {
                    return $pid;
                }
            }

            return null;
        };
        $addNote = static function (string $pid) use (&$route, $note): void {
            if ($note !== null) {
                $route[$pid]['note'] = $route[$pid]['note'] !== null ? $route[$pid]['note'] . "\n" . $note : $note;
            }
        };
        $pin = function (string $sid, array $entryOrigin) use (&$route, $data, $ctx): string {
            $pid = (string) $ctx['stations'][$sid]['process_id'];
            $route[$pid] ??= self::entry($entryOrigin);
            $route[$pid]['pinned'] = $sid;
            $choice = $this->machineChooser->choose($pid, $route[$pid], $data, $ctx['german']);
            $route[$pid]['stationId'] = $choice['stationId'];
            $route[$pid]['machine'] = $choice['machine'];
            $route[$pid]['repeatMachine'] = $choice['repeat']['result'] ?? null;

            return $pid;
        };

        switch ($type) {
            case 'addStation':
                if ($id === null) {
                    return $done(false, 'missing_value');
                }
                if (!$usable($id)) {
                    return $done(false, 'unknown_station');
                }
                $existing = $stepOf($id);
                if ($existing !== null) {
                    $addNote($existing);

                    return $note !== null ? $done(true, 'note_added') : $done(false, 'already_in_route');
                }
                $addNote($pin($id, $origin));

                return $done(true);
            case 'removeStation':
                if ($id === null) {
                    return $done(false, 'missing_value');
                }
                $pid = $stepOf($id);
                if ($pid === null) {
                    return $done(false, 'not_in_route');
                }
                unset($route[$pid]);

                return $done(true);
            case 'replaceStation':
                if ($id === null || $with === null) {
                    return $done(false, 'missing_value');
                }
                $pid = $stepOf($id);
                if ($pid === null) {
                    return $done(false, 'not_in_route');
                }
                if (!$usable($with)) {
                    return $done(false, 'replacement_unknown');
                }
                $target = (string) $stations[$with]['process_id'];
                if ($target === $pid) {
                    $addNote($pin($with, $origin));

                    return $done(true);
                }
                unset($route[$pid]);
                if (isset($route[$target]) && $route[$target]['stationId'] === $with) {
                    $addNote($target);

                    return $done(true);
                }
                // wie vor 0.7: der Schritt der ersetzten Station fällt weg (samt Hinweis), die Ersatzstation kommt dazu
                $addNote($pin($with, $origin));

                return $done(true);
            case 'setNote':
                if ($id === null) {
                    return $done(false, 'missing_value');
                }
                if ($note === null) {
                    return $done(false, 'empty_note');
                }
                $pid = $stepOf($id);
                if ($pid === null) {
                    return $done(false, 'not_in_route');
                }
                $addNote($pid);

                return $done(true);
        }

        return $done(false, 'unknown_action');
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $ctx
     *
     * @return array<string, mixed>
     */
    private static function result(array $base, bool $applied, ?string $reason, array $ctx): array
    {
        $base['applied'] = $applied;
        $base['reason'] = $reason;
        $german = $ctx['german'];
        $stationName = static fn (?string $sid) => $sid !== null && isset($ctx['stations'][$sid]) ? (string) $ctx['stations'][$sid]['name'] : ($german ? 'unbekannte Station' : 'unknown station');
        $processName = static fn (?string $pid) => $pid !== null && isset($ctx['processes'][$pid]) ? self::processLabel($ctx['processes'][$pid], $german) : ($german ? 'unbekannter Arbeitsgang' : 'unknown operation');
        $setting = $base['setting'];
        $labelKey = \is_array($setting) ? (string) $setting['key'] : (\is_string($base['settingKey'] ?? null) ? $base['settingKey'] : null);
        $type = $labelKey !== null ? ($ctx['types'][$labelKey] ?? null) : null;
        $settingLabel = $labelKey !== null ? SettingCatalog::label($type, $labelKey, $german) : '';
        $previous = $base['previous'] ?? null;
        $orderValue = $base['orderValue'] ?? null;
        $source = $base['source'] ?? null;
        unset($base['previous'], $base['settingKey'], $base['source']);
        $valueName = \is_array($orderValue) ? self::valueName($orderValue, $ctx) : null;
        $orderText = \is_array($orderValue)
            ? ($valueName !== null && $valueName !== $orderValue['key'] ? \sprintf('„%s“ (%s)', $valueName, $orderValue['key']) : \sprintf('„%s“', $orderValue['key']))
            : '';
        if (\is_array($orderValue) && $orderValue['type'] === 'option' && \in_array($reason, ['unmapped', 'order_value_ignored'], true)) {
            $orderText = \sprintf($german ? 'Option „%s“ = %s' : 'option “%s” = %s', self::groupName((string) $orderValue['group'], $ctx), $orderText);
        }
        $base['info'] = match ($reason) {
            'unknown_process' => $german ? 'Den Arbeitsgang gibt es nicht.' : 'The operation does not exist.',
            'process_inactive' => $german ? \sprintf('Der Arbeitsgang %s ist inaktiv.', $processName($base['processId'])) : \sprintf('The operation %s is inactive.', $processName($base['processId'])),
            'process_not_in_route' => $german ? \sprintf('%s ist nicht in der Route.', $processName($base['processId'])) : \sprintf('%s is not in the route.', $processName($base['processId'])),
            'unknown_setting' => $german ? \sprintf('Die Einstellungsart „%s“ gibt es nicht.', $setting['key'] ?? '') : \sprintf('The setting type “%s” does not exist.', $setting['key'] ?? ''),
            'invalid_value' => $german ? \sprintf('Der Wert passt nicht zu „%s“.', $settingLabel) : \sprintf('The value does not fit “%s”.', $settingLabel),
            'setting_already_set' => $german
                ? \sprintf('%s ist schon gesetzt (%s von „%s“).', $settingLabel, SettingCatalog::valueLabel($type, $previous['value'] ?? null, true), (string) ($previous['origin']['ruleName'] ?? ''))
                : \sprintf('%s is already set (%s by “%s”).', $settingLabel, SettingCatalog::valueLabel($type, $previous['value'] ?? null, false), (string) ($previous['origin']['ruleName'] ?? '')),
            'unmapped' => $german
                ? \sprintf('%s: %s aus der Bestellung passt zu keinem Wert der Einstellungsart – nicht gesetzt. Wert in der Regel abbilden oder als Option ergänzen.', $settingLabel, $orderText)
                : \sprintf('%s: %s from the order does not match any value of the setting type – not set. Map the value in the rule or add it as an option.', $settingLabel, $orderText),
            'order_value_ignored' => $german
                ? \sprintf('%s: %s aus der Bestellung wird laut Regel ignoriert.', $settingLabel, $orderText)
                : \sprintf('%s: %s from the order is ignored by the rule.', $settingLabel, $orderText),
            'order_value_missing' => ($source['type'] ?? null) === 'material'
                ? ($german ? \sprintf('Kein Material in der Bestellung – %s nicht gesetzt.', $settingLabel) : \sprintf('No material in the order – %s not set.', $settingLabel))
                : ($german ? \sprintf('Option „%s“ in der Bestellung nicht gewählt – %s nicht gesetzt.', self::groupName((string) ($source['group'] ?? ''), $ctx), $settingLabel) : \sprintf('Option “%s” not chosen in the order – %s not set.', self::groupName((string) ($source['group'] ?? ''), $ctx), $settingLabel)),
            'station_inactive' => $german ? \sprintf('Die Station %s ist inaktiv.', $stationName($base['stationId'])) : \sprintf('The station %s is inactive.', $stationName($base['stationId'])),
            'already_in_route' => $base['processId'] !== null && $base['stationId'] === null
                ? ($german ? \sprintf('%s ist schon in der Route.', $processName($base['processId'])) : \sprintf('%s is already in the route.', $processName($base['processId'])))
                : self::info($reason, $stationName($base['stationId']), $stationName($base['withStationId']), $german),
            'note_added' => $base['processId'] !== null && $base['stationId'] === null
                ? ($german ? \sprintf('%s ist schon in der Route – nur der Hinweis wurde ergänzt.', $processName($base['processId'])) : \sprintf('%s is already in the route – only the note was added.', $processName($base['processId'])))
                : self::info($reason, $stationName($base['stationId']), $stationName($base['withStationId']), $german),
            default => self::info($reason, $stationName($base['stationId']), $stationName($base['withStationId']), $german),
        };

        return $base;
    }

    /**
     * @param array<string, mixed> $process
     */
    public static function processLabel(array $process, bool $german): string
    {
        return !$german && $process['name_en'] !== null && $process['name_en'] !== '' ? (string) $process['name_en'] : (string) $process['name'];
    }

    /**
     * Gruppe {type: all|any, conditions: [...]} oder einzelne Bedingung; leer/null = immer wahr.
     */
    private function group(mixed $node, RoutingInput $input): bool
    {
        if ($node === null || $node === []) {
            return true;
        }
        if (!\is_array($node)) {
            return false;
        }
        $type = $node['type'] ?? 'all';
        if ($type === 'all' || $type === 'any') {
            $children = \is_array($node['conditions'] ?? null) ? $node['conditions'] : [];
            if ($children === []) {
                return true;
            }
            foreach ($children as $child) {
                $result = $this->group($child, $input);
                if ($type === 'any' && $result) {
                    return true;
                }
                if ($type === 'all' && !$result) {
                    return false;
                }
            }

            return $type === 'all';
        }
        $condition = $this->conditions[$type] ?? null;

        // unbekannter Typ (z. B. Plugin entfernt) → Regel greift nicht
        return $condition !== null && $condition->matches($node, $input);
    }

    /**
     * Grund als Satz in der Sprache des Benutzers (Admin-API 0.2, trace[].actions[].info).
     */
    public static function info(?string $reason, string $station, string $withStation, bool $german): ?string
    {
        return match ($reason) {
            null => null,
            'note_added' => $german ? \sprintf('%s ist schon in der Route – nur der Hinweis wurde ergänzt.', $station) : \sprintf('%s is already in the route – only the note was added.', $station),
            'already_in_route' => $german ? \sprintf('%s ist schon in der Route.', $station) : \sprintf('%s is already in the route.', $station),
            'unknown_station' => $german ? 'Die Station gibt es nicht oder sie ist inaktiv.' : 'The station does not exist or is inactive.',
            'not_in_route' => $german ? \sprintf('%s ist nicht in der Route.', $station) : \sprintf('%s is not in the route.', $station),
            'replacement_unknown' => $german ? \sprintf('Die Ersatzstation (%s) gibt es nicht oder sie ist inaktiv.', $withStation) : \sprintf('The replacement station (%s) does not exist or is inactive.', $withStation),
            'empty_note' => $german ? 'Der Hinweis ist leer.' : 'The note is empty.',
            'missing_value' => $german ? 'Eine Angabe fehlt.' : 'A value is missing.',
            'unknown_action' => $german ? 'Diese Aktion kennt Opus nicht.' : 'Opus does not know this action.',
            default => $reason,
        };
    }
}
