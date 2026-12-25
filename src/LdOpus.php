<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Migration\Migration1796001000OpusProblemFlow;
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
     * ld_opus_shipment_group, ld_opus_line_item_closed und ld_opus_station_user nutzt Opus seit 0.30 nicht mehr
     * (Migration1796002600OpusRemoveSecondWays); sie bleiben hier, damit Altstände sauber entfernt werden.
     */
    public const TABLES = [
        // Migration1796000000OpusCore
        'ld_opus_log',
        'ld_opus_job_step',
        // Migration1796002700OpusProductionRoute (Fremdschlüssel auf ld_opus_job, daher davor)
        'ld_opus_ordo_move',
        // Migration1796002300OpusGang (ohne Fremdschlüssel)
        'ld_opus_gang_job',
        'ld_opus_gang',
        // Migration1796001600OpusShipmentGroup (ohne Fremdschlüssel)
        'ld_opus_shipment_group',
        // Migration1796002200OpusPendingPositions (ohne Fremdschlüssel)
        'ld_opus_line_item_closed',
        // Migration1796000100OpusJobFile
        'ld_opus_job_file',
        'ld_opus_job',
        // Migration1796000900OpusStationUser (Fremdschlüssel auf ld_opus_station, daher davor)
        'ld_opus_station_user',
        'ld_opus_station',
        // Migration1796000300OpusRouting (ohne Fremdschlüssel)
        'ld_opus_routing_rule',
        // Migration1796000600OpusChangeLog (ohne Fremdschlüssel)
        'ld_opus_change_log',
        // Migration1796001200OpusProcesses (ohne Fremdschlüssel)
        'ld_opus_process',
        'ld_opus_setting_type',
        // Migration1796001900OpusNumberScheme (ohne Fremdschlüssel)
        'ld_opus_job_kind',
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
     * Ohne „Daten behalten“ werden alle Tabellen des Plugins entfernt, dazu der mitgelieferte Flow
     * „Problem gemeldet“ und der Mail-Template-Typ samt Vorlagen (Migration1796001000OpusProblemFlow).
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

        // flow_sequence, mail_template_translation und mail_template_type_translation löschen per Fremdschlüssel mit
        $connection->executeStatement('DELETE FROM `flow` WHERE id = UNHEX(:id)', ['id' => Migration1796001000OpusProblemFlow::flowId()]);
        $connection->executeStatement(
            'DELETE t FROM `mail_template` t JOIN `mail_template_type` y ON y.id = t.mail_template_type_id WHERE y.technical_name = :type',
            ['type' => Migration1796001000OpusProblemFlow::TYPE],
        );
        $connection->executeStatement('DELETE FROM `mail_template_type` WHERE technical_name = :type', ['type' => Migration1796001000OpusProblemFlow::TYPE]);
    }
}
