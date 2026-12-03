<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Process;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusProcessEntity>
 */
class OpusProcessCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusProcessEntity::class;
    }
}
