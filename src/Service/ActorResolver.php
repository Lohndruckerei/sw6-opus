<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Ermittelt aus dem Context, wer handelt: Admin-Benutzer (Name, Sprache), Integration (z. B. Ordo, App) oder Automatik.
 */
class ActorResolver
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function resolve(Context $context): Actor
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource) {
            return Actor::system();
        }

        $userId = $source->getUserId();
        if ($userId !== null) {
            $row = $this->connection->fetchAssociative(
                'SELECT u.first_name, u.last_name, u.username, l.code AS locale
                 FROM `user` u LEFT JOIN `locale` l ON l.id = u.locale_id
                 WHERE u.id = :id',
                ['id' => Uuid::fromHexToBytes($userId)],
            );
            $name = $row ? trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) : '';
            if ($name === '') {
                $name = (string) ($row['username'] ?? 'Unbekannt');
            }
            $german = !$row || !\is_string($row['locale']) || str_starts_with($row['locale'], 'de');

            return new Actor(LogActor::USER, $name, $userId, $german);
        }

        $integrationId = $source->getIntegrationId();
        if ($integrationId !== null) {
            $label = $this->connection->fetchOne(
                'SELECT label FROM `integration` WHERE id = :id',
                ['id' => Uuid::fromHexToBytes($integrationId)],
            );

            return new Actor(LogActor::INTEGRATION, \is_string($label) && $label !== '' ? $label : 'Integration');
        }

        return Actor::system();
    }
}
