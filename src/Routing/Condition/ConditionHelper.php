<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

/**
 * Gemeinsame Auswertung: Listen (in/notIn) und Zahlen (gt/gte/lt/lte/eq).
 *
 * Fehlt der Wert in der Konfiguration (z. B. keine Option „laminat“), ist die Bedingung immer falsch –
 * auch bei notIn. So greift „Laminat ≠ ohne“ nicht bei Produkten ganz ohne Laminat-Auswahl.
 */
final class ConditionHelper
{
    public const LIST_OPERATORS = ['in', 'notIn'];
    public const NUMBER_OPERATORS = ['gt', 'gte', 'lt', 'lte', 'eq'];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $condition {operator: in|notIn, values: list<string>}
     */
    public static function inList(?string $value, array $condition): bool
    {
        if ($value === null) {
            return false;
        }
        $values = array_map('strval', \is_array($condition['values'] ?? null) ? $condition['values'] : []);
        $in = \in_array($value, $values, true);

        return ($condition['operator'] ?? 'in') === 'notIn' ? !$in : $in;
    }

    /**
     * @param array<string, mixed> $condition {operator: gt|gte|lt|lte|eq, value: number}
     */
    public static function compare(?float $value, array $condition): bool
    {
        if ($value === null || !is_numeric($condition['value'] ?? null)) {
            return false;
        }
        $limit = (float) $condition['value'];

        return match ($condition['operator'] ?? null) {
            'gt' => $value > $limit,
            'gte' => $value >= $limit,
            'lt' => $value < $limit,
            'lte' => $value <= $limit,
            'eq' => abs($value - $limit) < 0.0001,
            default => false,
        };
    }

    /**
     * Fehler mit Feld (relativer Pfad innerhalb der Bedingung) und Satz.
     *
     * @param array<string, mixed> $condition
     *
     * @return list<array{field: string, message: string}>
     */
    public static function validateList(array $condition, bool $german = true): array
    {
        $errors = [];
        if (!\in_array($condition['operator'] ?? null, self::LIST_OPERATORS, true)) {
            $errors[] = ['field' => 'operator', 'message' => $german ? 'Vergleich wählen: ist oder ist nicht.' : 'Choose a comparison: is or is not.'];
        }
        $values = $condition['values'] ?? null;
        if (!\is_array($values) || $values === [] || array_filter($values, static fn ($v) => !\is_string($v) || $v === '') !== []) {
            $errors[] = ['field' => 'values', 'message' => $german ? 'Mindestens einen Wert wählen, z. B. „glaenzend“.' : 'Choose at least one value, e.g. “glaenzend”.'];
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $condition
     *
     * @return list<array{field: string, message: string}>
     */
    public static function validateNumber(array $condition, bool $german = true): array
    {
        $errors = [];
        if (!\in_array($condition['operator'] ?? null, self::NUMBER_OPERATORS, true)) {
            $errors[] = ['field' => 'operator', 'message' => $german ? 'Vergleich wählen: über, ab, unter, bis oder genau.' : 'Choose a comparison: above, from, below, up to or exactly.'];
        }
        if (!is_numeric($condition['value'] ?? null)) {
            $errors[] = ['field' => 'value', 'message' => $german ? 'Eine Zahl angeben.' : 'Enter a number.'];
        }

        return $errors;
    }
}
