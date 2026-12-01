<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Opus – Steuerung der internen Produktion (Arbeitsstationen, Routing-Regeln).
 *
 * Konzept: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md · Entwicklung: docs/ENTWICKLUNG.md
 */
class LdOpus extends Plugin
{
    /**
     * Tabellen des Plugins, abhängige zuerst. Mit jeder neuen Migration ergänzen.
     */
    public const TABLES = [
        // Migration1796000000OpusCore
        'ld_opus_log',
        'ld_opus_job_step',
        // Migration1796000100OpusJobFile
        'ld_opus_job_file',
        'ld_opus_job',
        'ld_opus_station',
        // Migration1796000300OpusRouting (ohne Fremdschlüssel)
        'ld_opus_routing_rule',
        // Migration1796000600OpusChangeLog (ohne Fremdschlüssel)
        'ld_opus_change_log',
    ];

    /**
     * Shopware installiert beim Installieren/Aktualisieren die Composer-Abhängigkeiten
     * (chillerlan/php-qrcode für den QR-Code auf dem Laufzettel) über das Projekt-Composer.
     */
    public function executeComposerCommands(): bool
    {
        return true;
    }

    /**
     * Ohne „Daten behalten“ werden alle Tabellen des Plugins entfernt.
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }
}
