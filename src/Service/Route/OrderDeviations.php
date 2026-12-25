<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Route;

use Lohndruckerei\Opus\Core\Content\JobStep\StepOrigin;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\SettingCatalog;

/**
 * 0.31 (README 0.31 §5a): Abweichungen des geplanten Wegs von der Bestellung. Zählt nur, was von Hand geändert ist, und
 * vergleicht das Ergebnis, nicht den Handgriff: eine Meldung je Merkmal, egal an wie vielen Schritten es steht.
 */
final class OrderDeviations
{
    private const NOT_ORDERED = ['de-DE' => 'nicht bestellt', 'en-GB' => 'not ordered'];
    private const ORDERED = ['de-DE' => 'bestellt', 'en-GB' => 'ordered'];
    private const OMITTED = ['de-DE' => 'entfällt', 'en-GB' => 'omitted'];

    private function __construct()
    {
    }

    /**
     * @param list<array<string, mixed>> $items      Schritte des Wegs (RoutePlanner)
     * @param array<string, mixed>       $suggestion Weg nach den heutigen Regeln
     * @param array<string, mixed>       $data       RoutePlanner::load()
     *
     * @return array{items: list<array<string, mixed>>, marks: array<int, array<string, array{ordered: mixed, orderedLabel: array<string, string>}>>}
     *         marks: Schritt (Index) → Einstellungsart → bestellter Wert
     */
    public static function of(array $items, array $suggestion, array $data): array
    {
        $types = array_filter($data['settingTypes'], static fn (array $t) => $t['reportDeviation']);

        // bestellte Werte je Prozess; ein Wert gilt auch für Prozesse, die ihn heute nicht setzen (erster Treffer)
        $ordered = [];
        $anywhere = [];
        foreach ($suggestion['byProcess'] as $pid => $step) {
            foreach ($step['settings'] as $setting) {
                if (isset($types[$setting['key']])) {
                    $ordered[$pid][$setting['key']] = $setting['value'];
                    $anywhere[$setting['key']] ??= $setting['value'];
                }
            }
        }

        $active = [];
        $dropped = [];
        foreach ($items as $index => $item) {
            if ($item['processId'] === null) {
                continue;
            }
            if ($item['dropped']) {
                $dropped[$item['processId']][] = $item;
            } elseif ($item['status'] !== StepStatus::SKIPPED) {
                $active[$index] = $item;
            }
        }

        /** @var array<string, array{label: array<string, string>, ordered: array<string, string>, changes: list<array<string, mixed>>}> $features */
        $features = [];
        $add = static function (string $key, array $label, array $orderedLabel, ?array $changed, ?array $by) use (&$features): void {
            $features[$key] ??= ['label' => $label, 'ordered' => $orderedLabel, 'changes' => []];
            $features[$key]['changes'][] = ['value' => $changed, 'by' => $by['by'] ?? null, 'at' => $by['at'] ?? null];
        };
        $marks = [];
        $carried = [];
        foreach ($active as $item) {
            foreach ($item['settings'] as $setting) {
                $carried[$setting['key']] = true;
            }
        }

        // geänderte und zusätzliche Werte
        foreach ($active as $index => $item) {
            $settings = array_column($item['settings'], null, 'key');
            foreach ($types as $key => $type) {
                $key = (string) $key;
                $known = \array_key_exists($key, $ordered[$item['processId']] ?? []) || \array_key_exists($key, $anywhere);
                $reference = $ordered[$item['processId']][$key] ?? $anywhere[$key] ?? null;
                $referenceLabel = $known ? self::value($type, $reference) : self::NOT_ORDERED;
                if (isset($settings[$key])) {
                    $origin = $settings[$key]['origin'] ?? [];
                    $hand = ($origin['type'] ?? null) === 'manual' ? $origin : ($item['manual']['added'] ?? null);
                    if ($hand !== null && !($known && self::same($settings[$key]['value'], $reference))) {
                        $add(self::feature($key, $data), self::typeLabel($type), $referenceLabel, self::value($type, $settings[$key]['value']), $hand);
                        $marks[$index][$key] = ['ordered' => $known ? $reference : null, 'orderedLabel' => $referenceLabel];
                    }
                } elseif (isset($item['manual']['removed'][$key], $ordered[$item['processId']][$key]) && !isset($carried[$key])) {
                    $add(self::feature($key, $data), self::typeLabel($type), $referenceLabel, null, $item['manual']['removed'][$key]);
                }
            }
        }

        // weggelassene Schritte, die aus der Bestellung kommen
        $activeProcesses = array_flip(array_column($active, 'processId'));
        foreach ($dropped as $pid => $steps) {
            if (isset($activeProcesses[$pid]) || !self::fromOrder($steps, $suggestion['byProcess'][$pid] ?? null, $data)) {
                continue;
            }
            $by = $steps[\count($steps) - 1]['manual']['dropped'];
            $omitted = false;
            foreach ($types as $key => $type) {
                $key = (string) $key;
                $value = $ordered[$pid][$key] ?? self::ruleValue($steps, $key);
                if ($value !== null && !isset($carried[$key])) {
                    $add(self::feature($key, $data), self::typeLabel($type), self::value($type, $value), null, $by);
                    $omitted = true;
                }
            }
            if (!$omitted) {
                $process = $data['processes'][$pid] ?? null;
                $add('step:' . $pid, ['de-DE' => self::cut((string) ($process['name'] ?? $pid)), 'en-GB' => self::cut($process !== null ? RoutingEngine::processLabel($process, false) : (string) $pid)], self::ORDERED, null, $by);
            }
        }

        $result = [];
        foreach ($features as $key => $feature) {
            $changes = array_filter($feature['changes'], static fn (array $c) => $c['value'] !== null) ?: $feature['changes'];
            usort($changes, static fn (array $a, array $b) => strcmp((string) $a['at'], (string) $b['at']));
            $last = $changes[\count($changes) - 1];
            $changed = [];
            foreach (['de-DE', 'en-GB'] as $locale) {
                $changed[$locale] = self::cut(implode(', ', array_unique(array_map(static fn (array $c) => ($c['value'] ?? self::OMITTED)[$locale], $changes))));
            }
            $result[] = [
                'key' => (string) $key, 'label' => $feature['label'], 'ordered' => $feature['ordered'], 'changed' => $changed,
                'by' => $last['by'] ?? ['type' => 'system', 'name' => 'Automatik', 'userId' => null], 'at' => $last['at'],
            ];
        }

        return ['items' => $result, 'marks' => $marks];
    }

    /**
     * Kommt der weggelassene Schritt aus der Bestellung? Eine Regel mit Bedingung hat ihn hinzugefügt (Pflichtschritte und
     * von Hand hinzugefügte zählen nicht).
     *
     * @param list<array<string, mixed>> $steps
     * @param array<string, mixed>|null  $suggested
     * @param array<string, mixed>       $data
     */
    public static function fromOrder(array $steps, ?array $suggested, array $data): bool
    {
        foreach ([...array_column($steps, 'origin'), ...($suggested !== null ? [$suggested['origin']] : [])] as $origin) {
            // gelöschte Regel: Regeln ohne Bedingung sind die Ausnahme, also zählt der Schritt als bestellt
            if (($origin['type'] ?? null) === StepOrigin::RULE && ($data['conditional'][$origin['ruleId'] ?? ''] ?? true)) {
                return true;
            }
        }

        return false;
    }

    public static function same(mixed $a, mixed $b): bool
    {
        $number = static fn (mixed $v): bool => \is_int($v) || \is_float($v);

        return $number($a) && $number($b) ? abs($a - $b) < 1e-9 : $a === $b;
    }

    /**
     * Merkmal der Bestellung zu einer Einstellungsart, aus den Regeln „Einstellung aus der Bestellung“.
     *
     * @param array<string, mixed> $data
     */
    private static function feature(string $key, array $data): string
    {
        return $data['features'][$key] ?? 'setting:' . $key;
    }

    /**
     * @param list<array<string, mixed>> $steps
     */
    private static function ruleValue(array $steps, string $key): mixed
    {
        foreach ($steps as $step) {
            foreach ($step['settings'] as $setting) {
                if ($setting['key'] === $key && ($setting['origin']['type'] ?? null) === 'rule') {
                    return $setting['value'];
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return array{de-DE: string, en-GB: string}
     */
    private static function value(array $type, mixed $value): array
    {
        return ['de-DE' => self::cut(SettingCatalog::valueLabel($type, $value, true)), 'en-GB' => self::cut(SettingCatalog::valueLabel($type, $value, false))];
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return array{de-DE: string, en-GB: string}
     */
    private static function typeLabel(array $type): array
    {
        return ['de-DE' => self::cut(SettingCatalog::label($type, $type['key'], true)), 'en-GB' => self::cut(SettingCatalog::label($type, $type['key'], false))];
    }

    private static function cut(string $text): string
    {
        return mb_substr($text, 0, 255);
    }
}
