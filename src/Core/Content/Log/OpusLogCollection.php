<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Log;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusLogEntity>
 */
class OpusLogCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusLogEntity::class;
    }
}
