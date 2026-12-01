<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Material ist … — {type: material, operator: in|notIn, values: [Material-Schlüssel]}
 */
final class MaterialCondition implements RoutingConditionInterface
{
    public function type(): string { return 'material'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        return ConditionHelper::inList($input->material, $condition);
    }

    public function validate(array $condition, bool $german = true): array
    {
        return ConditionHelper::validateList($condition, $german);
    }
}
