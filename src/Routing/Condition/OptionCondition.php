<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Option Gruppe = Wert — {type: option, group: laminat, operator: in|notIn, values: [glaenzend, matt]}
 */
final class OptionCondition implements RoutingConditionInterface
{
    public function type(): string { return 'option'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        $group = (string) ($condition['group'] ?? '');

        return ConditionHelper::inList($input->options[$group] ?? null, $condition);
    }

    public function validate(array $condition): array
    {
        $errors = ConditionHelper::validateList($condition);
        if (!\is_string($condition['group'] ?? null) || $condition['group'] === '') {
            $errors[] = 'group (technischer Name der Optionsgruppe) fehlt';
        }

        return $errors;
    }
}
