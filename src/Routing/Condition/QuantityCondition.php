<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Menge größer/kleiner als … — {type: quantity, operator, value}
 */
final class QuantityCondition implements RoutingConditionInterface
{
    public function type(): string { return 'quantity'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        return ConditionHelper::compare((float) $input->quantity, $condition);
    }

    public function validate(array $condition, bool $german = true): array
    {
        return ConditionHelper::validateNumber($condition, $german);
    }
}
