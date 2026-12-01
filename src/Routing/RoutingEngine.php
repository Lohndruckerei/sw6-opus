<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Routing\Condition\RoutingConditionInterface;
use Lohndruckerei\Opus\Service\JobService;

/**
 * Regelbasiertes Routing (KONZEPT 2): Standard-Route (aktive Stationen mit in_default_route) wird durch die aktiven
 * Regeln verändert. Regeln laufen nach Priorität (höher zuerst, dann Name); Ergebnis ist die geordnete Liste der
 * Stationen (nach Stations-Reihenfolge) mit Herkunft und Hinweis, dazu die Priorität des Jobs.
 *
 * Aktionen:
 * - {type: addStation, stationId, note?}            Station hinzufügen (schon da → nur Hinweis: note_added)
 * - {type: removeStation, stationId}                Station entfernen
 * - {type: replaceStation, stationId, withStationId, note?}  ersetzen, z. B. Schneiden (Hand) → Plotter
 * - {type: setNote, stationId, note}                Hinweis für die Station (wird angehängt)
 * - {type: setPriority, value}                      Priorität des Jobs setzen
 * Nicht angewendete Aktionen haben einen reason-Code (Admin-API 0.2): unknown_station, not_in_route,
 * already_in_route, replacement_unknown, empty_note, missing_value, unknown_action.
 *
 * route() ist für das Anlegen eines Jobs; run() liefert zusätzlich den Ablauf je Regel (für den Simulator) und nimmt
 * auf Wunsch eine eigene Regelliste (Entwurf).
 */
class RoutingEngine
{
    public const REASONS = ['unknown_station', 'not_in_route', 'already_in_route', 'note_added', 'replacement_unknown', 'empty_note', 'missing_value', 'unknown_action'];
    public const ACTIONS = ['addStation', 'removeStation', 'replaceStation', 'setNote', 'setPriority'];

    /** @var array<string, RoutingConditionInterface> */
    private array $conditions = [];

    /**
     * @param iterable<RoutingConditionInterface> $conditions getaggt mit opus.routing_condition
     */
    public function __construct(iterable $conditions, private readonly Connection $connection)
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
     * @return array{steps: list<array{stationId: string, shortName: string, name: string, origin: array{type: string, ruleId: ?string, ruleName: ?string}, note: ?string}>, priority: int, rules: list<array{id: string, name: string}>}
     */
    public function route(RoutingInput $input): array
    {
        $result = $this->run($input);
        unset($result['trace']);
        $result['rules'] = array_map(static fn (array $r) => ['id' => (string) $r['id'], 'name' => $r['name']], $result['rules']);
        foreach ($result['steps'] as &$step) {
            unset($step['origin']['draft']);
        }

        return $result;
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
     * @param list<array{id: ?string, name: string, priority: int, conditions: mixed, actions: list<mixed>, draft: bool}>|null $rules
     *
     * @return array{steps: list<array<string, mixed>>, priority: int, rules: list<array{id: ?string, name: string, draft: bool}>, trace: list<array<string, mixed>>, stations: array<string, array<string, mixed>>}
     */
    public function run(RoutingInput $input, ?array $rules = null, bool $german = true): array
    {
        // alle Stationen (auch inaktive, für die Anzeige im Ablauf); in die Route kommen nur aktive
        $stations = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, position, color, icon, active, in_default_route FROM ld_opus_station ORDER BY position, name'
        ) as $index => $row) {
            $stations[$row['id']] = $row + ['order' => $index];
        }

        $route = [];
        foreach ($stations as $id => $station) {
            if ((bool) $station['active'] && (bool) $station['in_default_route']) {
                $route[$id] = ['origin' => ['type' => StepOrigin::ROUTE, 'ruleId' => null, 'ruleName' => null], 'note' => null];
            }
        }
        $priority = $input->express ? JobService::EXPRESS_PRIORITY : 0;
        $applied = [];
        $trace = [];

        foreach ($rules ?? $this->storedRules() as $rule) {
            $matched = $this->group($rule['conditions'], $input);
            $actions = [];
            if ($matched) {
                $origin = ['type' => StepOrigin::RULE, 'ruleId' => $rule['id'], 'ruleName' => $rule['name']] + ($rule['draft'] ? ['draft' => true] : []);
                foreach ($rule['actions'] as $action) {
                    $actions[] = $this->apply(\is_array($action) ? $action : [], $origin, $stations, $route, $priority, $german);
                }
                if (array_filter($actions, static fn (array $a) => $a['applied']) !== []) {
                    $applied[] = ['id' => $rule['id'], 'name' => $rule['name'], 'draft' => $rule['draft']];
                }
            }
            $trace[] = ['ruleId' => $rule['id'], 'name' => $rule['name'], 'priority' => $rule['priority'], 'draft' => $rule['draft'], 'matched' => $matched, 'actions' => $actions];
        }

        uksort($route, static fn (string $a, string $b) => $stations[$a]['order'] <=> $stations[$b]['order']);
        $steps = [];
        foreach ($route as $id => $entry) {
            $steps[] = ['stationId' => $id, 'shortName' => (string) $stations[$id]['short_name'], 'name' => (string) $stations[$id]['name']] + $entry;
        }

        return ['steps' => $steps, 'priority' => $priority, 'rules' => $applied, 'trace' => $trace, 'stations' => $stations];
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
     * @param array<string, mixed>                $action
     * @param array<string, mixed>                $origin
     * @param array<string, array<string, mixed>> $stations
     * @param array<string, array<string, mixed>> $route
     *
     * @return array{type: string, applied: bool, stationId: ?string, withStationId: ?string, reason: ?string, info: ?string}
     */
    private function apply(array $action, array $origin, array $stations, array &$route, int &$priority, bool $german): array
    {
        $type = \in_array($action['type'] ?? null, self::ACTIONS, true) ? $action['type'] : 'unknown';
        $id = \is_string($action['stationId'] ?? null) ? strtolower($action['stationId']) : null;
        $with = \is_string($action['withStationId'] ?? null) ? strtolower($action['withStationId']) : null;
        $note = \is_string($action['note'] ?? null) && trim($action['note']) !== '' ? trim($action['note']) : null;
        $name = static fn (?string $sid) => $sid !== null && isset($stations[$sid]) ? (string) $stations[$sid]['name'] : ($german ? 'unbekannte Station' : 'unknown station');
        $active = static fn (?string $sid) => $sid !== null && isset($stations[$sid]) && (bool) $stations[$sid]['active'];
        $result = static fn (bool $applied, ?string $reason = null) => [
            'type' => $type, 'applied' => $applied, 'stationId' => $id, 'withStationId' => $with,
            'reason' => $reason, 'info' => self::info($reason, $name($id), $name($with), $german),
        ];
        $addNote = static function (string $stationId) use (&$route, $note): void {
            if ($note !== null) {
                $route[$stationId]['note'] = $route[$stationId]['note'] !== null ? $route[$stationId]['note'] . "\n" . $note : $note;
            }
        };

        switch ($type) {
            case 'addStation':
                if ($id === null) {
                    return $result(false, 'missing_value');
                }
                if (!$active($id)) {
                    return $result(false, 'unknown_station');
                }
                if (isset($route[$id])) {
                    $addNote($id);

                    return $note !== null ? $result(true, 'note_added') : $result(false, 'already_in_route');
                }
                $route[$id] = ['origin' => $origin, 'note' => null];
                $addNote($id);

                return $result(true);
            case 'removeStation':
                if ($id === null) {
                    return $result(false, 'missing_value');
                }
                if (!isset($route[$id])) {
                    return $result(false, 'not_in_route');
                }
                unset($route[$id]);

                return $result(true);
            case 'replaceStation':
                if ($id === null || $with === null) {
                    return $result(false, 'missing_value');
                }
                if (!isset($route[$id])) {
                    return $result(false, 'not_in_route');
                }
                if (!$active($with)) {
                    return $result(false, 'replacement_unknown');
                }
                unset($route[$id]);
                $route[$with] ??= ['origin' => $origin, 'note' => null];
                $addNote($with);

                return $result(true);
            case 'setNote':
                if ($id === null) {
                    return $result(false, 'missing_value');
                }
                if ($note === null) {
                    return $result(false, 'empty_note');
                }
                if (!isset($route[$id])) {
                    return $result(false, 'not_in_route');
                }
                $addNote($id);

                return $result(true);
            case 'setPriority':
                if (!is_numeric($action['value'] ?? null)) {
                    return $result(false, 'missing_value');
                }
                $priority = (int) $action['value'];

                return $result(true);
            default:
                return $result(false, 'unknown_action');
        }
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
