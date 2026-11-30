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
     * @param array<string, mixed> $condition
     *
     * @return list<string>
     */
    public static function validateList(array $condition): array
    {
        $errors = [];
        if (!\in_array($condition['operator'] ?? null, self::LIST_OPERATORS, true)) {
            $errors[] = 'operator muss in oder notIn sein';
        }
        $values = $condition['values'] ?? null;
        if (!\is_array($values) || $values === [] || array_filter($values, static fn ($v) => !\is_string($v) || $v === '') !== []) {
            $errors[] = 'values muss eine nicht leere Liste technischer Schlüssel sein';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $condition
     *
     * @return list<string>
     */
    public static function validateNumber(array $condition): array
    {
        $errors = [];
        if (!\in_array($condition['operator'] ?? null, self::NUMBER_OPERATORS, true)) {
            $errors[] = 'operator muss gt, gte, lt, lte oder eq sein';
        }
        if (!is_numeric($condition['value'] ?? null)) {
            $errors[] = 'value muss eine Zahl sein';
        }

        return $errors;
    }
}
