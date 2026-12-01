<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Kalkulation ist … — {type: calculation, operator: in|notIn, values: [technische Namen]}
 */
final class CalculationCondition implements RoutingConditionInterface
{
    public function type(): string { return 'calculation'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        return ConditionHelper::inList($input->calculation, $condition);
    }

    public function validate(array $condition, bool $german = true): array
    {
        return ConditionHelper::validateList($condition, $german);
    }
}
