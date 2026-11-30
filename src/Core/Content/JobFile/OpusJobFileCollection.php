<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobFile;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusJobFileEntity>
 */
class OpusJobFileCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusJobFileEntity::class;
    }
}
