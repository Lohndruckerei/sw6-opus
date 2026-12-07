<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;
use Lohndruckerei\Opus\Service\PrintSpec;

/**
 * 0.15: Druckangaben — {type: print, field: sides|white|whiteOrder, operator: in|notIn, values: [...]}
 *
 * Werte wörtlich aus Mensura (PrintSpec::FIELDS). Ist das Feld null, fehlt print oder ist der Wert unbekannt, ist die
 * Bedingung falsch – auch bei notIn. „kein Weiß“ (white none) ist eine Angabe, „keine Angabe“ (null) nicht (o26-9).
 */
final class PrintCondition implements RoutingConditionInterface
{
    public function type(): string { return 'print'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        $field = $condition['field'] ?? null;
        if (!\is_string($field) || !isset(PrintSpec::FIELDS[$field]) || $input->print === null) {
            return false;
        }
        $value = $input->print[$field] ?? null;
        if ($value === null) {
            return false;
        }
        $in = \in_array($value, \is_array($condition['values'] ?? null) ? $condition['values'] : [], true);

        return ($condition['operator'] ?? 'in') === 'notIn' ? !$in : $in;
    }

    public function validate(array $condition, bool $german = true): array
    {
        $field = $condition['field'] ?? null;
        if (!\is_string($field) || !isset(PrintSpec::FIELDS[$field])) {
            return [['field' => 'field', 'message' => $german ? 'Angabe wählen: Bedruckte Seiten, Weißdruck oder Lage des Weiß.' : 'Choose a field: printed sides, white ink or white position.']];
        }
        $errors = [];
        if (!\in_array($condition['operator'] ?? null, ConditionHelper::LIST_OPERATORS, true)) {
            $errors[] = ['field' => 'operator', 'message' => $german ? 'Vergleich wählen: ist oder ist nicht.' : 'Choose a comparison: is or is not.'];
        }
        $values = $condition['values'] ?? null;
        $allowed = implode(', ', array_map(static fn ($v) => PrintSpec::valueLabel($field, $v, $german), PrintSpec::FIELDS[$field]));
        if (!\is_array($values) || $values === [] || !array_is_list($values)) {
            $errors[] = ['field' => 'values', 'message' => $german ? 'Mindestens einen Wert wählen: ' . $allowed . '.' : 'Choose at least one value: ' . $allowed . '.'];

            return $errors;
        }
        foreach ($values as $i => $value) {
            if (!\in_array($value, PrintSpec::FIELDS[$field], true)) {
                $shown = \is_scalar($value) ? (string) $value : json_encode($value);
                $name = PrintSpec::fieldLabel($field, $german);
                $errors[] = ['field' => 'values/' . $i, 'message' => $german
                    ? 'Unbekannter Wert „' . $shown . '“ für ' . $name . ' – erlaubt: ' . $allowed . '.'
                    : 'Unknown value “' . $shown . '” for ' . $name . ' – allowed: ' . $allowed . '.'];
            }
        }

        return $errors;
    }
}
