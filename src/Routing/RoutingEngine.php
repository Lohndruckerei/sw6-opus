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
 * - {type: addStation, stationId, note?}            Station hinzufügen (schon da → nur Hinweis)
 * - {type: removeStation, stationId}                Station entfernen
 * - {type: replaceStation, stationId, withStationId, note?}  ersetzen, z. B. Schneiden (Hand) → Plotter
 * - {type: setNote, stationId, note}                Hinweis für die Station (wird angehängt)
 * - {type: setPriority, value}                      Priorität des Jobs setzen
 * Verweise auf inaktive oder unbekannte Stationen werden übersprungen (im Ablauf vermerkt).
 *
 * route() ist für das Anlegen eines Jobs; simulate() liefert dasselbe mit Ablauf je Regel für den Simulator.
 */
class RoutingEngine
{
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

        return $result;
    }

    /**
     * Simulator: „Diese Konfiguration durchläuft …“ mit Ablauf je Regel (matched, Aktionen angewendet/übersprungen).
     *
     * @param array<string, mixed>|null $configuration Konfiguration in Vertragsform (oder Mensura-Payload unter mensura)
     *
     * @return array<string, mixed>
     */
    public function simulate(?array $configuration, int $quantity = 1, ?bool $express = null): array
    {
        $express ??= JobService::isExpress($configuration['mensura'] ?? null);

        return $this->run(RoutingInput::fromConfiguration($configuration, $quantity, $express));
    }

    /**
     * @return array<string, mixed>
     */
    private function run(RoutingInput $input): array
    {
        $stations = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, position, in_default_route FROM ld_opus_station WHERE active = 1 ORDER BY position, name'
        ) as $index => $row) {
            $stations[$row['id']] = $row + ['order' => $index];
        }

        $route = [];
        foreach ($stations as $id => $station) {
            if ((bool) $station['in_default_route']) {
                $route[$id] = ['origin' => ['type' => StepOrigin::ROUTE, 'ruleId' => null, 'ruleName' => null], 'note' => null];
            }
        }
        $priority = $input->express ? JobService::EXPRESS_PRIORITY : 0;
        $applied = [];
        $trace = [];

        foreach ($this->rules() as $rule) {
            $matched = $this->group($rule['conditions'], $input);
            $actions = [];
            if ($matched) {
                $origin = ['type' => StepOrigin::RULE, 'ruleId' => $rule['id'], 'ruleName' => $rule['name']];
                foreach ($rule['actions'] as $action) {
                    $actions[] = $this->apply(\is_array($action) ? $action : [], $origin, $stations, $route, $priority);
                }
                if (array_filter($actions, static fn (array $a) => $a['applied']) !== []) {
                    $applied[] = ['id' => $rule['id'], 'name' => $rule['name']];
                }
            }
            $trace[] = ['ruleId' => $rule['id'], 'name' => $rule['name'], 'priority' => $rule['priority'], 'matched' => $matched, 'actions' => $actions];
        }

        uksort($route, static fn (string $a, string $b) => $stations[$a]['order'] <=> $stations[$b]['order']);
        $steps = [];
        foreach ($route as $id => $entry) {
            $steps[] = ['stationId' => $id, 'shortName' => (string) $stations[$id]['short_name'], 'name' => (string) $stations[$id]['name']] + $entry;
        }

        return ['steps' => $steps, 'priority' => $priority, 'rules' => $applied, 'trace' => $trace];
    }

    /**
     * @return list<array{id: string, name: string, priority: int, conditions: mixed, actions: list<mixed>}>
     */
    private function rules(): array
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
            ];
        }

        return $rules;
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
     * @return array{type: string, applied: bool, info: ?string}
     */
    private function apply(array $action, array $origin, array $stations, array &$route, int &$priority): array
    {
        $type = (string) ($action['type'] ?? '');
        $id = \is_string($action['stationId'] ?? null) ? strtolower($action['stationId']) : null;
        $note = \is_string($action['note'] ?? null) && trim($action['note']) !== '' ? trim($action['note']) : null;
        $skip = static fn (string $info) => ['type' => $type, 'applied' => false, 'info' => $info];
        $done = static fn (?string $info = null) => ['type' => $type, 'applied' => true, 'info' => $info];
        $addNote = static function (string $stationId) use (&$route, $note): void {
            if ($note !== null) {
                $route[$stationId]['note'] = $route[$stationId]['note'] !== null ? $route[$stationId]['note'] . "\n" . $note : $note;
            }
        };

        switch ($type) {
            case 'addStation':
                if ($id === null || !isset($stations[$id])) {
                    return $skip('Station unbekannt oder inaktiv');
                }
                if (isset($route[$id])) {
                    $addNote($id);

                    return $note !== null ? $done('schon in der Route, Hinweis gesetzt') : $skip('schon in der Route');
                }
                $route[$id] = ['origin' => $origin, 'note' => null];
                $addNote($id);

                return $done();
            case 'removeStation':
                if ($id === null || !isset($route[$id])) {
                    return $skip('nicht in der Route');
                }
                unset($route[$id]);

                return $done();
            case 'replaceStation':
                $with = \is_string($action['withStationId'] ?? null) ? strtolower($action['withStationId']) : null;
                if ($id === null || !isset($route[$id])) {
                    return $skip('zu ersetzende Station nicht in der Route');
                }
                if ($with === null || !isset($stations[$with])) {
                    return $skip('Ersatzstation unbekannt oder inaktiv');
                }
                unset($route[$id]);
                $route[$with] ??= ['origin' => $origin, 'note' => null];
                $addNote($with);

                return $done();
            case 'setNote':
                if ($id === null || !isset($route[$id]) || $note === null) {
                    return $skip('Station nicht in der Route oder Hinweis leer');
                }
                $addNote($id);

                return $done();
            case 'setPriority':
                if (!is_numeric($action['value'] ?? null)) {
                    return $skip('value fehlt');
                }
                $priority = (int) $action['value'];

                return $done();
            default:
                return $skip('unbekannte Aktion');
        }
    }
}
