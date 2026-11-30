<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Format größer/kleiner als … — {type: format, dimension: width|height|longSide|shortSide|area, operator, value}
 * (mm bzw. m² je Stück)
 */
final class FormatCondition implements RoutingConditionInterface
{
    public const DIMENSIONS = ['width', 'height', 'longSide', 'shortSide', 'area'];

    public function type(): string { return 'format'; }

    public function matches(array $condition, RoutingInput $input): bool
    {
        return ConditionHelper::compare($input->dimension((string) ($condition['dimension'] ?? '')), $condition);
    }

    public function validate(array $condition): array
    {
        $errors = ConditionHelper::validateNumber($condition);
        if (!\in_array($condition['dimension'] ?? null, self::DIMENSIONS, true)) {
            $errors[] = 'dimension muss width, height, longSide, shortSide oder area sein';
        }

        return $errors;
    }
}
