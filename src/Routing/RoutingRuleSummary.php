<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Lohndruckerei\Opus\Service\PrintSpec;

/**
 * Lesbare Kurzform einer Regel für Liste und App (Admin-API 0.2, rule.summary, Punkt 4): Bedingungen und Aktionen
 * als Satz in der Sprache des Benutzers, Stationsnamen statt IDs, Anzeige der Schlüssel aus vocabulary.
 *
 * Beispiele: „Laminat ist nicht „ohne““ · „+ Laminieren“ · „Schneiden (Hand) → Schneiden (Plotter), mit Hinweis“
 */
final class RoutingRuleSummary
{
    private const DIMENSIONS = [
        'de' => ['width' => 'Breite', 'height' => 'Höhe', 'longSide' => 'lange Seite', 'shortSide' => 'kurze Seite', 'area' => 'Fläche'],
        'en' => ['width' => 'width', 'height' => 'height', 'longSide' => 'long side', 'shortSide' => 'short side', 'area' => 'area'],
    ];
    private const OPERATORS = [
        'de' => ['gt' => 'über', 'gte' => 'ab', 'lt' => 'unter', 'lte' => 'bis', 'eq' => 'genau'],
        'en' => ['gt' => 'above', 'gte' => 'from', 'lt' => 'below', 'lte' => 'up to', 'eq' => 'exactly'],
    ];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>  $vocabulary RoutingConditionCatalog::vocabulary()
     * @param array<string, string> $stationNames Station-ID → Name
     * @param array<string, string> $processNames 0.7: Prozess-ID → Name
     * @param array<string, array<string, mixed>> $settingTypes 0.7: SettingCatalog::types()
     *
     * @return array{conditions: string, actions: string}
     */
    public static function build(mixed $conditions, mixed $actions, array $vocabulary, array $stationNames, bool $german, array $processNames = [], array $settingTypes = []): array
    {
        return [
            'conditions' => $conditions === null || $conditions === [] || ($conditions['conditions'] ?? null) === []
                ? ($german ? 'immer' : 'always')
                : self::node($conditions, self::labels($vocabulary), $german, true),
            'actions' => self::actions(\is_array($actions) ? $actions : [], $stationNames, $german, $processNames, $settingTypes, self::labels($vocabulary)['groups']),
        ];
    }

    /**
     * @param array<string, mixed> $labels
     */
    private static function node(mixed $node, array $labels, bool $german, bool $top): string
    {
        if (!\is_array($node)) {
            return '?';
        }
        $type = $node['type'] ?? '';
        $lang = $german ? 'de' : 'en';
        $q = static fn (string $s) => $german ? '„' . $s . '“' : '“' . $s . '”';
        $values = static function (array $keys, array $map) use ($q, $german): string {
            $shown = array_map(static fn ($k) => $q((string) ($map[(string) $k] ?? $k)), $keys);

            return \count($shown) <= 1 ? (string) ($shown[0] ?? '') : implode(', ', \array_slice($shown, 0, -1)) . ($german ? ' oder ' : ' or ') . end($shown);
        };
        $is = static fn (string $op) => $op === 'notIn' ? ($german ? 'ist nicht' : 'is not') : ($german ? 'ist' : 'is');

        switch ($type) {
            case 'all':
            case 'any':
                $parts = array_map(static fn ($child) => self::node($child, $labels, $german, false), \is_array($node['conditions'] ?? null) ? $node['conditions'] : []);
                $text = implode($type === 'all' ? ($german ? ' und ' : ' and ') : ($german ? ' oder ' : ' or '), $parts);

                return $top || \count($parts) <= 1 ? $text : '(' . $text . ')';
            case 'calculation':
            case 'material':
                $label = $type === 'calculation' ? ($german ? 'Kalkulation' : 'Calculation') : 'Material';

                return $label . ' ' . $is((string) ($node['operator'] ?? 'in')) . ' ' . $values((array) ($node['values'] ?? []), $labels[$type]);
            case 'option':
                $group = (string) ($node['group'] ?? '');
                $groupLabel = $labels['groups'][$group]['label'] ?? $group;

                return $groupLabel . ' ' . $is((string) ($node['operator'] ?? 'in')) . ' ' . $values((array) ($node['values'] ?? []), $labels['groups'][$group]['values'] ?? []);
            case 'format':
                $dimension = (string) ($node['dimension'] ?? '');
                $unit = $dimension === 'area' ? 'm²' : 'mm';

                return ucfirst(self::DIMENSIONS[$lang][$dimension] ?? $dimension) . ' ' . (self::OPERATORS[$lang][$node['operator'] ?? ''] ?? '?') . ' ' . self::number($node['value'] ?? null) . ' ' . $unit;
            case 'quantity':
                return ($german ? 'Menge ' : 'Quantity ') . (self::OPERATORS[$lang][$node['operator'] ?? ''] ?? '?') . ' ' . self::number($node['value'] ?? null) . ($german ? ' Stück' : ' pcs');
            case 'express':
                return ($node['value'] ?? true) ? ($german ? 'Express ja' : 'Express yes') : ($german ? 'Express nein' : 'Express no');
            case 'print': // 0.15, z. B. „Druck: Weißdruck ist „partiell“ oder „vollflächig““
                $field = (string) ($node['field'] ?? '');
                $map = [];
                foreach (PrintSpec::FIELDS[$field] ?? [] as $v) {
                    $map[(string) $v] = PrintSpec::valueLabel($field, $v, $german);
                }

                return ($german ? 'Druck: ' : 'Print: ') . PrintSpec::fieldLabel($field, $german) . ' ' . $is((string) ($node['operator'] ?? 'in')) . ' ' . $values((array) ($node['values'] ?? []), $map);
            default:
                return (string) $type;
        }
    }

    /**
     * @param list<mixed>           $actions
     * @param array<string, string> $stationNames
     * @param array<string, string> $processNames
     * @param array<string, array<string, mixed>> $settingTypes
     */
    private static function actions(array $actions, array $stationNames, bool $german, array $processNames = [], array $settingTypes = [], array $groups = []): string
    {
        // 0.10: „Laminieren: Laminat = Option Laminat“, „RIP: Material = Material der Bestellung“
        $fromOrder = static function (array $action) use ($settingTypes, $groups, $german): string {
            $key = \is_string($action['settingKey'] ?? null) ? $action['settingKey'] : '?';
            $source = RoutingEngine::orderSourceSpec($action['source'] ?? null);
            $what = match ($source['type'] ?? null) {
                'material' => $german ? 'Material der Bestellung' : 'material of the order',
                'option' => ($german ? 'Option ' : 'option ') . ($groups[$source['group']]['label'] ?? $source['group']),
                default => '?',
            };

            return SettingCatalog::label($settingTypes[$key] ?? null, $key, $german) . ' = ' . $what;
        };
        $process = static fn (mixed $id) => \is_string($id) ? ($processNames[strtolower($id)] ?? ($german ? 'unbekannter Arbeitsgang' : 'unknown operation')) : '?';
        $setting = static function (array $action) use ($settingTypes, $german): string {
            $key = \is_string($action['settingKey'] ?? null) ? $action['settingKey'] : '?';
            $type = $settingTypes[$key] ?? null;

            return SettingCatalog::label($type, $key, $german) . ' = ' . SettingCatalog::valueLabel($type, $action['value'] ?? null, $german);
        };
        $name = static fn (mixed $id) => \is_string($id) ? ($stationNames[strtolower($id)] ?? ($german ? 'unbekannte Station' : 'unknown station')) : '?';
        $withNote = $german ? ', mit Hinweis' : ', with note';
        $parts = [];
        foreach ($actions as $action) {
            if (!\is_array($action)) {
                continue;
            }
            $hasNote = \is_string($action['note'] ?? null) && trim($action['note']) !== '';
            $parts[] = match ($action['type'] ?? '') {
                'addStation' => '+ ' . $name($action['stationId'] ?? null) . ($hasNote ? $withNote : ''),
                'removeStation' => '− ' . $name($action['stationId'] ?? null),
                'replaceStation' => $name($action['stationId'] ?? null) . ' → ' . $name($action['withStationId'] ?? null) . ($hasNote ? $withNote : ''),
                'setNote' => ($german ? 'Hinweis an ' : 'Note to ') . $name($action['stationId'] ?? null),
                'setPriority' => ($german ? 'Priorität ' : 'Priority ') . (string) ($action['value'] ?? '?'),
                'addProcess' => '+ ' . $process($action['processId'] ?? null) . ($hasNote ? $withNote : ''),
                'removeProcess' => '− ' . $process($action['processId'] ?? null),
                'setSetting' => $process($action['processId'] ?? null) . ': ' . $setting($action),
                'setSettingFromOrder' => $process($action['processId'] ?? null) . ': ' . $fromOrder($action),
                'preferStation' => ($german ? 'bevorzugt ' : 'prefer ') . $name($action['stationId'] ?? null),
                'excludeStation' => ($german ? 'ohne ' : 'not ') . $name($action['stationId'] ?? null),
                default => (string) ($action['type'] ?? '?'),
            };
        }

        return implode('; ', $parts);
    }

    /**
     * @param array<string, mixed> $vocabulary
     *
     * @return array{calculation: array<string, string>, material: array<string, string>, groups: array<string, array{label: string, values: array<string, string>}>}
     */
    private static function labels(array $vocabulary): array
    {
        $map = static fn (array $list) => array_column($list, 'label', 'key');
        $groups = [];
        foreach ($vocabulary['options'] ?? [] as $group) {
            $groups[$group['group']] = ['label' => $group['label'], 'values' => $map($group['values'])];
        }

        return ['calculation' => $map($vocabulary['calculation'] ?? []), 'material' => $map($vocabulary['material'] ?? []), 'groups' => $groups];
    }

    private static function number(mixed $value): string
    {
        if (!is_numeric($value)) {
            return '?';
        }
        $f = (float) $value;

        return $f === floor($f) ? (string) (int) $f : str_replace('.', ',', (string) $f);
    }
}
