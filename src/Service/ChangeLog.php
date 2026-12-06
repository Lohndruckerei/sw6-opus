<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Änderungsprotokoll für Stationen, Routing-Regeln und (0.5) die Zuordnung Mitarbeiter ↔ Station (Tabelle ld_opus_change_log, Admin-API 0.2:
 * admin-routing.schema.json#/$defs/changeLogResponse). Bleibt nach dem Löschen lesbar.
 */
class ChangeLog
{
    public const STATION = 'station';
    public const ROUTING_RULE = 'routing_rule';
    /** 0.5: Zuordnung Mitarbeiter ↔ Station, subject_id = Benutzer */
    public const USER_STATIONS = 'user_stations';
    /** 0.7: Prozesse und Einstellungsarten */
    public const PROCESS = 'process';
    public const SETTING_TYPE = 'setting_type';
    /** 0.14: Job-Arten (subject_id aus dem Kürzel, JobKindService::subjectId) */
    public const JOB_KIND = 'job_kind';
    public const ACTIONS = ['created', 'updated', 'deleted', 'reordered'];
    public const LIMIT = 100;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<string, mixed>|null $old nur geänderte Felder, vorher
     * @param array<string, mixed>|null $new nur geänderte Felder, nachher
     */
    public function record(string $subjectType, string $subjectId, string $action, ?array $old, ?array $new, Actor $actor): void
    {
        $this->connection->insert('ld_opus_change_log', [
            'id' => Uuid::randomBytes(),
            'subject_type' => $subjectType,
            'subject_id' => Uuid::fromHexToBytes($subjectId),
            'action' => $action,
            'old_value' => $old === null ? null : json_encode($old, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'new_value' => $new === null ? null : json_encode($new, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'actor_type' => $actor->type,
            'user_id' => $actor->userId !== null ? Uuid::fromHexToBytes($actor->userId) : null,
            'actor_name' => $actor->name,
            'created_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    /**
     * @return array{entries: list<array<string, mixed>>} neueste zuerst, höchstens 100
     */
    public function entries(string $subjectType, string $subjectId): array
    {
        if (!Uuid::isValid($subjectId)) {
            return ['entries' => []];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT action, old_value, new_value, actor_type, LOWER(HEX(user_id)) AS user_id, actor_name, created_at
             FROM ld_opus_change_log WHERE subject_type = :type AND subject_id = :id
             ORDER BY created_at DESC LIMIT ' . self::LIMIT,
            ['type' => $subjectType, 'id' => Uuid::fromHexToBytes($subjectId)],
        );

        return ['entries' => array_map(static fn (array $r) => [
            'action' => (string) $r['action'],
            'actor' => ['type' => (string) $r['actor_type'], 'name' => (string) ($r['actor_name'] ?? ''), 'userId' => $r['user_id'] ?: null],
            'oldValue' => \is_string($r['old_value']) ? (json_decode($r['old_value'], true) ?: null) : null,
            'newValue' => \is_string($r['new_value']) ? (json_decode($r['new_value'], true) ?: null) : null,
            'createdAt' => OpusTime::dateTime(new \DateTimeImmutable($r['created_at'], new \DateTimeZone('UTC'))),
        ], $rows)];
    }

    /**
     * Nur die Felder, die sich geändert haben (für alt/neu im Protokoll).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];
        foreach ($after as $key => $value) {
            if (!\array_key_exists($key, $before) || $before[$key] !== $value) {
                $old[$key] = $before[$key] ?? null;
                $new[$key] = $value;
            }
        }

        return [$old, $new];
    }
}
