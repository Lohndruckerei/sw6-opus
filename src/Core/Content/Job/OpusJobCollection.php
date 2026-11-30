<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Job;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusJobEntity>
 */
class OpusJobCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusJobEntity::class;
    }
}
