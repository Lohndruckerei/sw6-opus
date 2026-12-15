<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Feste Zuordnung Mitarbeiter ↔ Station, gepflegt vom Planer (Vertrag 0.5, admin-assignment.schema.json).
 * Tabelle ld_opus_station_user; jede Änderung steht im Änderungsprotokoll (ChangeLog::USER_STATIONS).
 */
class StationAssignmentService
{
    public const MAX_STATIONS = 100;

    private const USER_SQL = <<<'SQL'
SELECT LOWER(HEX(u.id)) AS id, u.first_name, u.last_name, u.username, u.active, u.admin,
       MAX(CASE WHEN r.id IS NOT NULL AND JSON_CONTAINS(r.privileges, '"ld_opus.viewer"') THEN 1 ELSE 0 END) AS viewer,
       MAX(CASE WHEN r.id IS NOT NULL AND JSON_CONTAINS(r.privileges, '"ld_opus.worker"') THEN 1 ELSE 0 END) AS worker,
       MAX(CASE WHEN r.id IS NOT NULL AND (JSON_CONTAINS(r.privileges, '"ld_opus.planner"') OR JSON_CONTAINS(r.privileges, '"ld_opus.admin"')) THEN 1 ELSE 0 END) AS sees_all
FROM `user` u
LEFT JOIN acl_user_role ur ON ur.user_id = u.id
LEFT JOIN acl_role r ON r.id = ur.acl_role_id AND r.deleted_at IS NULL
%s
GROUP BY u.id, u.first_name, u.last_name, u.username, u.active, u.admin
HAVING u.admin = 1 OR viewer = 1
SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
        private readonly StationAccess $stationAccess,
    ) {
    }

    /**
     * @return array{users: list<array<string, mixed>>} aktive zuerst, dann nach Name
     */
    public function list(Context $context): array
    {
        $users = array_map(fn (array $row) => $this->format($row), $this->connection->fetchAllAssociative(sprintf(self::USER_SQL, '')));
        // 0.23: mit eingerichtetem Ordo kommt die Zuordnung aus den Ordo-Arbeitsplätzen (nur lesend), sonst aus der eigenen Tabelle
        $ordo = $this->stationAccess->usesOrdo();
        $stations = $ordo ? [] : $this->stationsByUser();
        foreach ($users as &$user) {
            $user['stationIds'] = $ordo ? $this->stationAccess->assignmentOf($user['userId'])['all'] : ($stations[$user['userId']] ?? []);
        }
        unset($user);
        usort($users, static fn (array $a, array $b) => [$b['active'], mb_strtolower($a['name'])] <=> [$a['active'], mb_strtolower($b['name'])]);

        return ['users' => $users, 'source' => $ordo ? StationAccess::SOURCE_ORDO : StationAccess::SOURCE_OPUS];
    }

    /**
     * @return array<string, mixed>|null assignmentUser, null = Benutzer unbekannt oder ohne Opus-Recht
     */
    public function get(string $userId): ?array
    {
        if (!Uuid::isValid($userId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(sprintf(self::USER_SQL, 'WHERE u.id = :id'), ['id' => Uuid::fromHexToBytes($userId)]);
        if ($row === false) {
            return null;
        }
        $user = $this->format($row);
        $user['stationIds'] = StationAccess::stationIdsOf($this->connection, $user['userId']);

        return $user;
    }

    /**
     * Zuordnung vollständig ersetzen. expectedStationIds = Stand, den der Planer sieht (Reihenfolge egal).
     *
     * @param list<mixed> $stationIds
     * @param list<mixed> $expectedStationIds
     *
     * @return array<string, mixed> assignmentUser
     */
    public function set(string $userId, array $stationIds, array $expectedStationIds, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $userId = strtolower($userId);
        $wanted = $this->validate($stationIds, $actor->german);

        return $this->connection->transactional(function () use ($userId, $wanted, $expectedStationIds, $actor): array {
            // Sperre auf den Benutzer, damit zwei Planer nicht gleichzeitig ersetzen
            $locked = Uuid::isValid($userId) && $this->connection->fetchOne('SELECT 1 FROM `user` WHERE id = :id FOR UPDATE', ['id' => Uuid::fromHexToBytes($userId)]);
            $user = $locked ? $this->get($userId) : null;
            if ($user === null) {
                throw OpusException::userNotFound($userId, $actor->german);
            }
            $current = $user['stationIds'];
            if (self::sameSet($current, $wanted)) {
                return $user;
            }
            $expected = array_map(static fn ($id) => \is_string($id) ? strtolower($id) : '', $expectedStationIds);
            if (!self::sameSet($current, $expected)) {
                throw OpusException::assignmentChanged($user, $actor->german);
            }

            $userBytes = Uuid::fromHexToBytes($userId);
            $removed = array_values(array_diff($current, $wanted));
            $added = array_values(array_diff($wanted, $current));
            if ($removed !== []) {
                $this->connection->executeStatement(
                    'DELETE FROM ld_opus_station_user WHERE user_id = :user AND station_id IN (:ids)',
                    ['user' => $userBytes, 'ids' => array_map(Uuid::fromHexToBytes(...), $removed)],
                    ['ids' => ArrayParameterType::BINARY],
                );
            }
            $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
            foreach ($added as $stationId) {
                $this->connection->insert('ld_opus_station_user', [
                    'station_id' => Uuid::fromHexToBytes($stationId),
                    'user_id' => $userBytes,
                    'created_at' => $now,
                    'created_by_user_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
                ]);
            }

            $after = StationAccess::stationIdsOf($this->connection, $userId);
            $names = $this->stationNames(array_merge($current, $after));
            $this->changeLog->record(
                ChangeLog::USER_STATIONS,
                $userId,
                'updated',
                ['stationIds' => $current, 'stations' => array_map(static fn ($id) => $names[$id] ?? $id, $current)],
                ['stationIds' => $after, 'stations' => array_map(static fn ($id) => $names[$id] ?? $id, $after)],
                $actor,
            );
            $user['stationIds'] = $after;

            return $user;
        });
    }

    /**
     * @return array{entries: list<array<string, mixed>>}
     */
    public function log(string $userId, Context $context): array
    {
        if ($this->get($userId) === null && $this->changeLog->entries(ChangeLog::USER_STATIONS, $userId)['entries'] === []) {
            throw OpusException::userNotFound(strtolower($userId), $this->actorResolver->resolve($context)->german);
        }

        return $this->changeLog->entries(ChangeLog::USER_STATIONS, $userId);
    }

    /**
     * @param list<mixed> $stationIds
     *
     * @return list<string>
     */
    private function validate(array $stationIds, bool $german): array
    {
        $errors = [];
        $ids = [];
        if (\count($stationIds) > self::MAX_STATIONS) {
            $errors[] = ['path' => 'stationIds', 'message' => $german ? 'Höchstens 100 Stationen.' : 'At most 100 stations.'];
        }
        foreach (array_values($stationIds) as $i => $id) {
            if (!\is_string($id) || !Uuid::isValid($id)) {
                $errors[] = ['path' => 'stationIds/' . $i, 'message' => $german ? 'Keine gültige Station.' : 'Not a valid station.'];
                continue;
            }
            $ids[$i] = strtolower($id);
        }
        if ($ids !== []) {
            $known = array_map('strval', $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE id IN (:ids)',
                ['ids' => array_map(Uuid::fromHexToBytes(...), array_values($ids))],
                ['ids' => ArrayParameterType::BINARY],
            ));
            foreach ($ids as $i => $id) {
                if (!\in_array($id, $known, true)) {
                    $errors[] = ['path' => 'stationIds/' . $i, 'message' => $german ? 'Diese Station gibt es nicht (mehr). Bitte die Liste neu laden.' : 'This station does not exist (any more). Please reload the list.'];
                }
            }
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $german);
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        $name = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));

        return [
            'userId' => (string) $row['id'],
            'name' => $name !== '' ? $name : (string) $row['username'],
            'username' => (string) $row['username'],
            'active' => (bool) $row['active'],
            // wie StationAccess::seesAll; 0.22: nur ansehen (viewer ohne worker) sieht alle
            'seesAll' => (bool) $row['admin'] || (bool) $row['sees_all'] || ((bool) $row['viewer'] && !(bool) ($row['worker'] ?? false)),
            'stationIds' => [],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function stationsByUser(): array
    {
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(a.user_id)) AS user_id, LOWER(HEX(a.station_id)) AS station_id
             FROM ld_opus_station_user a JOIN ld_opus_station s ON s.id = a.station_id ORDER BY s.position, s.name',
        ) as $row) {
            $result[$row['user_id']][] = (string) $row['station_id'];
        }

        return $result;
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    private function stationNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_map('strval', $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(id)), name FROM ld_opus_station WHERE id IN (:ids)',
            ['ids' => array_map(Uuid::fromHexToBytes(...), array_values(array_unique($ids)))],
            ['ids' => ArrayParameterType::BINARY],
        ));
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function sameSet(array $a, array $b): bool
    {
        sort($a);
        sort($b);

        return array_values(array_unique($a)) === array_values(array_unique($b));
    }
}
