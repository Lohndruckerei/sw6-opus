<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Prüft Routing-Regeln vor dem Speichern bzw. im Simulator (Admin-API 0.2: 422 OPUS__VALIDATION_FAILED, meta.errors
 * mit JSON-Pfad und Satz in der Sprache des Benutzers).
 *
 * conditions: null | {type: all|any, conditions: [Knoten …]}; Knoten = Gruppe oder Bedingung eines registrierten Typs
 *             (calculation, material, option, format, quantity, express, eigene per Tag opus.routing_condition)
 * actions:    nicht leere Liste, siehe RoutingEngine
 */
class RoutingRuleValidator
{
    public const ACTIONS = RoutingEngine::ACTIONS;
    public const RULE_FIELDS = ['name', 'description', 'priority', 'active', 'conditions', 'actions'];
    private const MAX_DEPTH = 5;

    public function __construct(
        private readonly RoutingEngine $engine,
        private readonly Connection $connection,
        private readonly SettingCatalog $settingCatalog,
    ) {
    }

    /**
     * Ganze Regel (anlegen) bzw. nur die angegebenen Felder (ändern, $partial).
     *
     * @param array<string, mixed> $data
     * @param list<string>         $allowedExtra weitere erlaubte Felder (z. B. expectedUpdatedAt, id)
     *
     * @return list<array{path: string, message: string}>
     */
    public function validateRule(array $data, bool $partial, bool $german = true, string $prefix = '', array $allowedExtra = []): array
    {
        $errors = [];
        $add = static function (string $path, string $de, string $en) use (&$errors, $german, $prefix): void {
            $errors[] = ['path' => $prefix . $path, 'message' => $german ? $de : $en];
        };
        foreach (array_keys($data) as $field) {
            if (!\in_array($field, [...self::RULE_FIELDS, ...$allowedExtra], true)) {
                $add((string) $field, 'Unbekanntes Feld.', 'Unknown field.');
            }
        }
        if (!$partial || \array_key_exists('name', $data)) {
            if (!\is_string($data['name'] ?? null) || trim($data['name']) === '' || mb_strlen(trim($data['name'])) > 255) {
                $add('name', 'Namen angeben (bis 255 Zeichen), z. B. „Laminat ≠ ohne → Laminieren“.', 'Enter a name (up to 255 characters).');
            }
        }
        if (\array_key_exists('description', $data) && $data['description'] !== null && (!\is_string($data['description']) || mb_strlen($data['description']) > 1000)) {
            $add('description', 'Beschreibung: Text bis 1000 Zeichen.', 'Description: text up to 1000 characters.');
        }
        if (\array_key_exists('priority', $data) && !\is_int($data['priority'])) {
            $add('priority', 'Priorität: ganze Zahl (höher = früher angewendet).', 'Priority: whole number (higher = applied earlier).');
        }
        if (\array_key_exists('active', $data) && !\is_bool($data['active'])) {
            $add('active', 'Aktiv: ja oder nein.', 'Active: yes or no.');
        }
        if (\array_key_exists('conditions', $data)) {
            foreach ($this->validateConditions($data['conditions'], $german) as $e) {
                $errors[] = ['path' => $prefix . $e['path'], 'message' => $e['message']];
            }
        }
        if (!$partial || \array_key_exists('actions', $data)) {
            foreach ($this->validateActions($data['actions'] ?? null, $german) as $e) {
                $errors[] = ['path' => $prefix . $e['path'], 'message' => $e['message']];
            }
        }

        return $errors;
    }

    /**
     * Nur Bedingungen und Aktionen (wie bisher).
     *
     * @return list<array{path: string, message: string}> leer = gültig
     */
    public function validate(mixed $conditions, mixed $actions, bool $german = true): array
    {
        return [...$this->validateConditions($conditions, $german), ...$this->validateActions($actions, $german)];
    }

    /**
     * @return list<array{path: string, message: string}>
     */
    public function validateConditions(mixed $conditions, bool $german = true): array
    {
        $errors = [];
        if ($conditions !== null && $conditions !== []) {
            if (!\is_array($conditions) || !\in_array($conditions['type'] ?? null, ['all', 'any'], true)) {
                $errors[] = ['path' => 'conditions', 'message' => $german ? 'Bedingungen als Gruppe „alle“ oder „eine davon“ angeben.' : 'Give conditions as a group “all” or “any”.'];
            } else {
                $this->node($conditions, 'conditions', 0, $errors, $german);
            }
        }

        return $errors;
    }

    /**
     * @return list<array{path: string, message: string}>
     */
    public function validateActions(mixed $actions, bool $german = true): array
    {
        $errors = [];
        $add = static function (string $path, string $de, string $en) use (&$errors, $german): void {
            $errors[] = ['path' => $path, 'message' => $german ? $de : $en];
        };
        if (!\is_array($actions) || $actions === [] || !array_is_list($actions)) {
            $add('actions', 'Mindestens eine Aktion angeben, z. B. Station hinzufügen.', 'Add at least one action, e.g. add a station.');

            return $errors;
        }
        $known = $this->stationIds();
        $processes = null;
        $types = null;
        foreach ($actions as $i => $action) {
            $path = 'actions/' . $i;
            if (!\is_array($action) || !\in_array($action['type'] ?? null, self::ACTIONS, true)) {
                $add($path . '/type', 'Aktion wählen: Arbeitsgang hinzufügen/entfernen, Einstellung setzen, Station bevorzugen/ausschließen, Station hinzufügen/entfernen/ersetzen, Hinweis oder Priorität.', 'Choose an action: add/remove an operation, set a setting, prefer/exclude a station, add/remove/replace a station, note or priority.');
                continue;
            }
            $type = $action['type'];
            $allowed = match ($type) {
                'addStation' => ['type', 'stationId', 'note'],
                'removeStation' => ['type', 'stationId'],
                'replaceStation' => ['type', 'stationId', 'withStationId', 'note'],
                'setNote' => ['type', 'stationId', 'note'],
                'addProcess' => ['type', 'processId', 'note'],
                'removeProcess' => ['type', 'processId'],
                'setSetting' => ['type', 'processId', 'settingKey', 'value'],
                'setSettingFromOrder' => ['type', 'processId', 'settingKey', 'source', 'map'],
                'preferStation', 'excludeStation' => ['type', 'stationId'],
                default => ['type', 'value'],
            };
            foreach (array_keys($action) as $field) {
                if (!\in_array($field, $allowed, true)) {
                    $add($path . '/' . $field, 'Dieses Feld gehört nicht zu dieser Aktion.', 'This field does not belong to this action.');
                }
            }
            if (\in_array($type, RoutingEngine::PROCESS_ACTIONS, true)) {
                $processes ??= $this->processIds();
                $pid = $action['processId'] ?? null;
                if (!\is_string($pid) || $pid === '') {
                    $add($path . '/processId', 'Arbeitsgang wählen, z. B. Laminieren.', 'Choose an operation, e.g. laminating.');
                } elseif (!isset($processes[strtolower($pid)])) {
                    $add($path . '/processId', 'Diesen Arbeitsgang gibt es nicht (mehr).', 'This operation does not exist (any more).');
                }
            }
            if ($type === 'setSetting') {
                $types ??= $this->settingCatalog->types();
                $key = $action['settingKey'] ?? null;
                if (!\is_string($key) || !isset($types[$key])) {
                    $add($path . '/settingKey', 'Einstellung wählen, z. B. Druckmodus.', 'Choose a setting, e.g. print mode.');
                } elseif (!\array_key_exists('value', $action) || !SettingCatalog::validValue($types[$key], $action['value'])) {
                    $add($path . '/value', \sprintf('Wert für „%s“ wählen bzw. eingeben.', $types[$key]['name']), \sprintf('Choose or enter a value for “%s”.', $types[$key]['nameEn'] ?? $types[$key]['name']));
                }
            }
            if ($type === 'setSettingFromOrder') {
                $types ??= $this->settingCatalog->types();
                $this->fromOrder($action, $path, $types, $add);
            }
            if (\in_array($type, ['preferStation', 'excludeStation'], true)) {
                $this->station($action['stationId'] ?? null, $path . '/stationId', $known, $errors, $german, $type === 'preferStation'
                    ? ['Station wählen, die bevorzugt werden soll.', 'Choose the station to prefer.']
                    : ['Station wählen, die ausgeschlossen werden soll.', 'Choose the station to exclude.']);
            }
            if (\in_array($type, RoutingEngine::STATION_ACTIONS, true)) {
                $this->station($action['stationId'] ?? null, $path . '/stationId', $known, $errors, $german, $type === 'replaceStation'
                    ? ['Station wählen, die ersetzt werden soll.', 'Choose the station to be replaced.']
                    : ['Station wählen, zu der der Arbeitsauftrag gehen soll.', 'Choose the station the work order should go to.']);
            }
            if ($type === 'replaceStation') {
                $this->station($action['withStationId'] ?? null, $path . '/withStationId', $known, $errors, $german, ['Ersatzstation wählen.', 'Choose the replacement station.']);
            }
            if ($type === 'setNote' && (!\is_string($action['note'] ?? null) || trim($action['note']) === '')) {
                $add($path . '/note', 'Hinweis eingeben, z. B. „Kontur CutContour“.', 'Enter a note, e.g. “contour CutContour”.');
            } elseif (\array_key_exists('note', $action) && $action['note'] !== null && (!\is_string($action['note']) || mb_strlen($action['note']) > 500)) {
                $add($path . '/note', 'Hinweis: Text bis 500 Zeichen.', 'Note: text up to 500 characters.');
            }
            if ($type === 'setPriority' && !\is_int($action['value'] ?? null)) {
                $add($path . '/value', 'Priorität als ganze Zahl angeben, z. B. 20.', 'Enter the priority as a whole number, e.g. 20.');
            }
        }

        return $errors;
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     */
    private function node(mixed $node, string $path, int $depth, array &$errors, bool $german): void
    {
        if (!\is_array($node)) {
            $errors[] = ['path' => $path, 'message' => $german ? 'Bedingung fehlt.' : 'Condition missing.'];

            return;
        }
        $type = $node['type'] ?? null;
        if ($type === 'all' || $type === 'any') {
            if ($depth >= self::MAX_DEPTH) {
                $errors[] = ['path' => $path, 'message' => $german ? 'Zu tief verschachtelt (höchstens ' . self::MAX_DEPTH . ' Ebenen).' : 'Nested too deeply (at most ' . self::MAX_DEPTH . ' levels).'];

                return;
            }
            $children = $node['conditions'] ?? null;
            if (!\is_array($children) || !array_is_list($children)) {
                $errors[] = ['path' => $path . '/conditions', 'message' => $german ? 'Liste von Bedingungen erwartet.' : 'List of conditions expected.'];

                return;
            }
            foreach ($children as $i => $child) {
                $this->node($child, $path . '/conditions/' . $i, $depth + 1, $errors, $german);
            }

            return;
        }
        $condition = \is_string($type) ? $this->engine->condition($type) : null;
        if ($condition === null) {
            $errors[] = ['path' => $path . '/type', 'message' => $german
                ? 'Bedingung wählen (erlaubt: alle, eine davon, ' . implode(', ', $this->engine->conditionTypes()) . ').'
                : 'Choose a condition (allowed: all, any, ' . implode(', ', $this->engine->conditionTypes()) . ').'];

            return;
        }
        foreach ($condition->validate($node, $german) as $error) {
            $errors[] = ['path' => $path . ($error['field'] !== '' ? '/' . $error['field'] : ''), 'message' => $error['message']];
        }
    }

    /**
     * @param array<string, true>                        $known
     * @param list<array{path: string, message: string}> $errors
     * @param array{0: string, 1: string}                $missing Text wenn leer (de, en)
     */
    /**
     * 0.10: setSettingFromOrder – Einstellungsart, Quelle {type: option, group} | {type: material}, optional map
     * (Schlüssel aus der Bestellung → Wert passend zur Einstellungsart oder null = ignorieren).
     *
     * @param array<string, mixed>        $action
     * @param array<string, array<string, mixed>> $types
     */
    private function fromOrder(array $action, string $path, array $types, \Closure $add): void
    {
        $key = $action['settingKey'] ?? null;
        $type = \is_string($key) ? ($types[$key] ?? null) : null;
        if ($type === null) {
            $add($path . '/settingKey', 'Einstellung wählen, z. B. Laminat.', 'Choose a setting, e.g. laminate.');
        }
        $source = $action['source'] ?? null;
        $spec = RoutingEngine::orderSourceSpec($source);
        $extra = \is_array($source) ? array_diff(array_keys($source), ['type', 'group']) : [];
        if ($spec === null || $extra !== [] || ($spec['type'] === 'material' && \array_key_exists('group', $source))
            || ($spec['type'] === 'option' && mb_strlen((string) $spec['group']) > 100)) {
            $add($path . '/source', 'Quelle wählen: Option (mit Gruppe, z. B. laminat) oder Material.', 'Choose the source: option (with group, e.g. laminat) or material.');
        }
        if (!\array_key_exists('map', $action) || $action['map'] === null) {
            return;
        }
        $map = $action['map'];
        if (!\is_array($map) || ($map !== [] && array_is_list($map)) || \count($map) > 200) {
            $add($path . '/map', 'Abbildung als Liste „Wert aus der Bestellung → Wert der Einstellung“ angeben (höchstens 200).', 'Give the mapping as “value from the order → setting value” (at most 200).');

            return;
        }
        foreach ($map as $from => $to) {
            $from = (string) $from;
            if ($from === '' || mb_strlen($from) > 100) {
                $add($path . '/map', 'Schlüssel aus der Bestellung angeben (1–100 Zeichen).', 'Give the key from the order (1–100 characters).');
            } elseif ($to !== null && $type !== null && !SettingCatalog::validValue($type, $to)) {
                $add($path . '/map/' . $from, \sprintf('Wert für „%s“ wählen bzw. eingeben (oder leer = ignorieren).', $type['name']), \sprintf('Choose or enter a value for “%s” (or empty = ignore).', $type['nameEn'] ?? $type['name']));
            }
        }
    }

    private function station(mixed $id, string $path, array $known, array &$errors, bool $german, array $missing): void
    {
        if (!\is_string($id) || !Uuid::isValid($id)) {
            $errors[] = ['path' => $path, 'message' => $german ? $missing[0] : $missing[1]];
        } elseif (!isset($known[strtolower($id)])) {
            $errors[] = ['path' => $path, 'message' => $german ? 'Diese Station gibt es nicht (mehr).' : 'This station does not exist (any more).'];
        }
    }

    /**
     * @return array<string, true>
     */
    private function stationIds(): array
    {
        return array_fill_keys($this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_station'), true);
    }

    /**
     * @return array<string, true>
     */
    private function processIds(): array
    {
        return array_fill_keys($this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_process'), true);
    }
}
