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

    public function validate(array $condition, bool $german = true): array
    {
        $errors = [];
        if (!\is_string($condition['group'] ?? null) || $condition['group'] === '') {
            $errors[] = ['field' => 'group', 'message' => $german ? 'Optionsgruppe wählen, z. B. „laminat“.' : 'Choose an option group, e.g. “laminat”.'];
        }

        return [...$errors, ...ConditionHelper::validateList($condition, $german)];
    }
}
