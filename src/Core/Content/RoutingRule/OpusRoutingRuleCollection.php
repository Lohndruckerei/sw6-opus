<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\RoutingRule;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusRoutingRuleEntity>
 */
class OpusRoutingRuleCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusRoutingRuleEntity::class;
    }
}
