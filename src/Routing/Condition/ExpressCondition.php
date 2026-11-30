<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Express ja/nein — {type: express, value: true|false}
 */
final class ExpressCondition implements RoutingConditionInterface
{
    public function type(): string { return 'express'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        return $input->express === (bool) ($condition['value'] ?? true);
    }

    public function validate(array $condition): array
    {
        return \is_bool($condition['value'] ?? null) ? [] : ['value muss true oder false sein'];
    }
}
