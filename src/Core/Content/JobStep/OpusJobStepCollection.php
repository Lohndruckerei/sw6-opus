<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusJobStepEntity>
 */
class OpusJobStepCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusJobStepEntity::class;
    }
}
