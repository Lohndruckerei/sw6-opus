<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Shopware\Core\Framework\Api\ApiException;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;

/**
 * „Einrichtung ansehen“ (Vertrag 0.30, F3; Muster Ordo-Vertrag 1.46, 5.29.2): Lesende Routen der Einrichtung verlangen
 * `ld_opus.setup_view` ODER `ld_opus.viewer` (wer Opus ansehen darf, liest die Einrichtung wie bisher). Shopwares `_acl`
 * verknüpft Rechte nur mit UND, deshalb prüfen diese Routen hier. Arbeitsaufträge brauchen weiter `ld_opus.viewer`.
 */
final class SetupReadAccess
{
    public const VIEW = 'ld_opus.setup_view';
    public const VIEWER = 'ld_opus.viewer';

    public static function has(Context $context, string $privilege): bool
    {
        $source = $context->getSource();

        return !$source instanceof AdminApiSource || $source->isAllowed($privilege);
    }

    public static function assertRead(Context $context): void
    {
        if (!self::has($context, self::VIEW) && !self::has($context, self::VIEWER)) {
            throw ApiException::missingPrivileges([self::VIEW]);
        }
    }

    public static function assertViewer(Context $context): void
    {
        if (!self::has($context, self::VIEWER)) {
            throw ApiException::missingPrivileges([self::VIEWER]);
        }
    }
}
