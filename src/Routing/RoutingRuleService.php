<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\RoutingRule\OpusRoutingRuleCollection;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\ChangeLog;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\OpusTime;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Routing-Regeln pflegen (Admin-API 0.2): list/get/create/update/delete in Vertragsform
 * (admin-routing.schema.json#/$defs/rule mit summary). Prüfung mit RoutingRuleValidator (422), Konflikt beim
 * Ändern über expectedUpdatedAt (409 OPUS__RULE_CHANGED mit meta.rule), jede Änderung im Änderungsprotokoll.
 * Regeln wirken nur auf neue Jobs. Rechte (ld_opus.admin) prüft der Controller.
 */
class RoutingRuleService
{
    /**
     * @param EntityRepository<OpusRoutingRuleCollection> $ldOpusRoutingRuleRepository
     */
    public function __construct(
        private readonly EntityRepository $ldOpusRoutingRuleRepository,
        private readonly RoutingRuleValidator $validator,
        private readonly RoutingConditionCatalog $catalog,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
        private readonly SettingCatalog $settingCatalog,
    ) {
    }

    /**
     * @return array{rules: list<array<string, mixed>>} aktive und inaktive, Priorität absteigend, dann Name
     */
    public function list(Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $ctx = $this->summaryContext();

        return ['rules' => array_map(
            fn (array $row) => $this->format($row, $ctx, $german),
            $this->connection->fetchAllAssociative('SELECT ' . self::COLUMNS . ' FROM ld_opus_routing_rule ORDER BY priority DESC, name'),
        )];
    }

    /**
     * @return array<string, mixed> rule
     */
    public function get(string $ruleId, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;

        return $this->format($this->row($ruleId, $german), $this->summaryContext(), $german);
    }

    /**
     * @param array<string, mixed> $data ruleWrite
     *
     * @return array<string, mixed> rule
     */
    public function create(array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $errors = $this->validator->validateRule($data, false, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $id = Uuid::randomHex();
        $values = [
            'name' => trim($data['name']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
            'priority' => $data['priority'] ?? 0,
            'active' => $data['active'] ?? true,
            'conditions' => self::normalizeConditions($data['conditions'] ?? null),
            'actions' => self::normalizeActions($data['actions']),
        ];
        $this->connection->transactional(function () use ($id, $values, $actor, $context): void {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusRoutingRuleRepository->create([['id' => $id] + $values], $c));
            $this->changeLog->record(ChangeLog::ROUTING_RULE, $id, 'created', null, $values, $actor);
        });

        return $this->get($id, $context);
    }

    /**
     * @param array<string, mixed> $data rulePatch (nur geänderte Felder, optional expectedUpdatedAt)
     *
     * @return array<string, mixed> rule
     */
    public function update(string $ruleId, array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $row = $this->row($ruleId, $actor->german);
        $current = $this->format($row, $this->summaryContext(), $actor->german);

        if (\array_key_exists('expectedUpdatedAt', $data) && !self::sameTime($data['expectedUpdatedAt'], $current['updatedAt'])) {
            throw OpusException::ruleChanged($current, $actor->german);
        }
        unset($data['expectedUpdatedAt']);
        $errors = $data === []
            ? [['path' => '', 'message' => $actor->german ? 'Keine Änderung angegeben.' : 'No change given.']]
            : $this->validator->validateRule($data, true, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }

        $before = ['name' => $current['name'], 'description' => $current['description'], 'priority' => $current['priority'], 'active' => $current['active'], 'conditions' => $current['conditions'], 'actions' => $current['actions']];
        $after = $before;
        foreach ($data as $field => $value) {
            $after[$field] = match ($field) {
                'name' => trim($value),
                'description' => \is_string($value) && trim($value) !== '' ? trim($value) : null,
                'conditions' => self::normalizeConditions($value),
                'actions' => self::normalizeActions($value),
                default => $value,
            };
        }
        [$old, $new] = ChangeLog::diff($before, $after);
        if ($new !== []) {
            $this->connection->transactional(function () use ($row, $new, $old, $actor, $context): void {
                $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusRoutingRuleRepository->update([['id' => $row['id']] + $new], $c));
                $this->changeLog->record(ChangeLog::ROUTING_RULE, $row['id'], 'updated', $old, $new, $actor);
            });
        }

        return $this->get($row['id'], $context);
    }

    public function delete(string $ruleId, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $row = $this->row($ruleId, $actor->german);
        $current = $this->format($row, $this->summaryContext(), $actor->german);
        $this->connection->transactional(function () use ($row, $current, $actor, $context): void {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusRoutingRuleRepository->delete([['id' => $row['id']]], $c));
            $this->changeLog->record(ChangeLog::ROUTING_RULE, $row['id'], 'deleted', array_intersect_key($current, array_flip(RoutingRuleValidator::RULE_FIELDS)), null, $actor);
        });
    }

    private const COLUMNS = 'LOWER(HEX(id)) AS id, name, description, priority, active, conditions, actions, created_at, updated_at';

    /**
     * @return array<string, mixed>
     */
    private function row(string $ruleId, bool $german): array
    {
        $row = Uuid::isValid($ruleId) ? $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ld_opus_routing_rule WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($ruleId)],
        ) : false;
        if ($row === false) {
            throw OpusException::ruleNotFound($ruleId, $german);
        }

        return $row;
    }

    /**
     * @return array{vocabulary: array<string, mixed>, stations: array<string, string>, processes: array<string, string>, settingTypes: array<string, array<string, mixed>>}
     */
    private function summaryContext(): array
    {
        return [
            'vocabulary' => $this->catalog->vocabulary(),
            'stations' => $this->connection->fetchAllKeyValue('SELECT LOWER(HEX(id)), name FROM ld_opus_station'),
            'processes' => $this->connection->fetchAllKeyValue('SELECT LOWER(HEX(id)), name FROM ld_opus_process'),
            'settingTypes' => $this->settingCatalog->types(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array{vocabulary: array<string, mixed>, stations: array<string, string>, processes?: array<string, string>, settingTypes?: array<string, array<string, mixed>>} $ctx
     *
     * @return array<string, mixed>
     */
    private function format(array $row, array $ctx, bool $german): array
    {
        $conditions = \is_string($row['conditions']) ? json_decode($row['conditions'], true) : null;
        $actions = \is_string($row['actions']) ? (json_decode($row['actions'], true) ?: []) : [];
        $updated = $row['updated_at'] ?? $row['created_at'];

        return [
            'id' => $row['id'],
            'name' => (string) $row['name'],
            'description' => $row['description'] !== null ? (string) $row['description'] : null,
            'priority' => (int) $row['priority'],
            'active' => (bool) $row['active'],
            'conditions' => \is_array($conditions) && $conditions !== [] ? $conditions : null,
            'actions' => $actions,
            'summary' => RoutingRuleSummary::build($conditions, $actions, $ctx['vocabulary'], $ctx['stations'], $german, $ctx['processes'] ?? [], $ctx['settingTypes'] ?? []),
            'updatedAt' => $updated !== null ? OpusTime::dateTime(new \DateTimeImmutable($updated, new \DateTimeZone('UTC'))) : null,
        ];
    }

    /**
     * Zeitpunkte sekundengenau vergleichen (Ausgabe hat keine Millisekunden).
     */
    private static function sameTime(mixed $expected, ?string $current): bool
    {
        if ($expected === null || $current === null) {
            return $expected === $current;
        }
        if (!\is_string($expected)) {
            return false;
        }
        try {
            return (new \DateTimeImmutable($expected))->getTimestamp() === (new \DateTimeImmutable($current))->getTimestamp();
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Leere Gruppe = gilt immer.
     */
    private static function normalizeConditions(mixed $conditions): ?array
    {
        return \is_array($conditions) && ($conditions['conditions'] ?? []) !== [] ? $conditions : null;
    }

    /**
     * Station-IDs klein schreiben, leere Hinweise als null.
     *
     * @param list<array<string, mixed>> $actions
     *
     * @return list<array<string, mixed>>
     */
    private static function normalizeActions(array $actions): array
    {
        return array_map(static function (array $a): array {
            foreach (['stationId', 'withStationId', 'processId'] as $k) {
                if (\is_string($a[$k] ?? null)) {
                    $a[$k] = strtolower($a[$k]);
                }
            }
            if (\array_key_exists('note', $a) && \is_string($a['note'])) {
                $a['note'] = trim($a['note']) === '' ? null : trim($a['note']);
            }

            return $a;
        }, array_values($actions));
    }
}
