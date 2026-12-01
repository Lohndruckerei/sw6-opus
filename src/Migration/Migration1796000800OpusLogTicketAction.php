<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Protokollaktion des Laufzettels heißt laut Vertrag 0.3 `job.ticket` (vorher `ticket.printed`):
 * bestehende Einträge umbenennen, damit die Akte keinen rohen Schlüssel zeigt.
 */
class Migration1796000800OpusLogTicketAction extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796000800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement("UPDATE ld_opus_log SET action = 'job.ticket' WHERE action = 'ticket.printed'");
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
