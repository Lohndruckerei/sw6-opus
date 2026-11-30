<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Station;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusStationEntity>
 */
class OpusStationCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusStationEntity::class;
    }
}
