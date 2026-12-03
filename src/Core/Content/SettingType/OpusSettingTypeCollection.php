<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\SettingType;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OpusSettingTypeEntity>
 */
class OpusSettingTypeCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OpusSettingTypeEntity::class;
    }
}
