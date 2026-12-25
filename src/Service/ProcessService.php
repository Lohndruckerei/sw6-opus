<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Process\OpusProcessDefinition;
use Lohndruckerei\Opus\Core\Content\Process\RouteLevel;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.7: Prozesse pflegen (admin-process.schema.json, README 0.7): lesen, anlegen, ändern, löschen, sortieren, jede
 * Änderung im Änderungsprotokoll (Gegenstand process). Rechte (lesen ld_opus.viewer, pflegen ld_opus.admin) prüft der
 * Controller. Änderungen wirken nur auf neue Jobs.
 *
 * - Name de-DE Pflicht und eindeutig (ohne Groß/klein), en-GB optional
 * - Standardstation nur eine Station dieses Prozesses (sonst 422, path defaultStationId)
 * - Löschen nur ohne Stationen, Arbeitsschritte und Regeln (409 OPUS__PROCESS_IN_USE)
 */
class ProcessService
{
    private const FIELDS = ['name', 'position', 'mode', 'defaultStationId', 'active', 'checklist', 'checklistRequired', 'routeLevel', 'fields'];

    /** 0.11: Arten der Prüfpunkte (admin-process.schema.json#/$defs/checklistItemDef) */
    public const CHECK_TYPES = ['quantity', 'setting', 'option', 'material', 'text'];

    private const CHECK_FIELDS = ['key', 'type', 'settingKey', 'group', 'label', 'emptyLabel', 'hideIfEmpty', 'rerouteProcessId'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array{processes: list<array<string, mixed>>}
     */
    public function list(Context $context, bool $includeInactive = false): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, name_en, position, mode, LOWER(HEX(default_station_id)) AS default_station_id, active, checklist, checklist_required, route_level, fields
             FROM ld_opus_process' . ($includeInactive ? '' : ' WHERE active = 1') . ' ORDER BY position, name'
        );

        return ['processes' => $this->formatMany($rows, $german)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function process(string $processId, Context $context): ?array
    {
        $row = $this->row($processId);

        return $row === null ? null : $this->formatMany([$row], $this->actorResolver->resolve($context)->german)[0];
    }

    /**
     * @param array<string, mixed> $data processWrite
     *
     * @return array<string, mixed> process
     */
    public function create(array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $data += ['mode' => OpusProcessDefinition::MODE_REQUIRED, 'defaultStationId' => null, 'active' => true, 'checklist' => [], 'checklistRequired' => true, 'routeLevel' => RouteLevel::VIEW, 'fields' => []];
        $errors = $this->validate($data, null, true, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $id = Uuid::randomHex();
        $values = [
            'name' => self::translated($data['name']),
            'position' => isset($data['position']) ? (int) $data['position'] : (int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 10 FROM ld_opus_process'),
            'mode' => $data['mode'],
            'defaultStationId' => null,
            'active' => (bool) $data['active'],
            'checklist' => self::checklist($data['checklist']),
            'checklistRequired' => (bool) $data['checklistRequired'],
            'routeLevel' => $data['routeLevel'],
            'fields' => array_values($data['fields']),
        ];
        $this->connection->transactional(function () use ($id, $values, $actor): void {
            $this->connection->insert('ld_opus_process', self::columns($values) + ['id' => Uuid::fromHexToBytes($id), 'created_at' => self::now()]);
            $this->changeLog->record(ChangeLog::PROCESS, $id, 'created', null, $values, $actor);
        });

        return $this->process($id, $context) ?? [];
    }

    /**
     * Interner Weg für StationService (Station ohne processId, Aufrufer vor 0.7): eigener Prozess mit dem Namen der
     * Station. Ohne eigene Prüfung, im Protokoll wie ein angelegter Prozess.
     */
    public function createOwn(string $name, int $position, bool $required, bool $active, Actor $actor): string
    {
        $base = mb_substr(trim($name), 0, 255);
        $unique = $base;
        for ($i = 2; $this->nameTaken($unique, null); ++$i) {
            $unique = mb_substr($base, 0, 250) . ' ' . $i;
        }
        $id = Uuid::randomHex();
        $values = ['name' => ['de-DE' => $unique, 'en-GB' => null], 'position' => max(0, $position), 'mode' => $required ? OpusProcessDefinition::MODE_REQUIRED : OpusProcessDefinition::MODE_RULE, 'defaultStationId' => null, 'active' => $active, 'checklist' => [], 'checklistRequired' => true, 'routeLevel' => RouteLevel::VIEW, 'fields' => []];
        $this->connection->insert('ld_opus_process', self::columns($values) + ['id' => Uuid::fromHexToBytes($id), 'created_at' => self::now()]);
        $this->changeLog->record(ChangeLog::PROCESS, $id, 'created', null, $values, $actor);

        return $id;
    }

    /**
     * Interner Weg für StationService: Felder setzen (mit Protokoll), ohne Prüfung.
     *
     * @param array<string, mixed> $changes Felder wie in FIELDS
     */
    public function apply(string $processId, array $changes, Actor $actor): void
    {
        $row = $this->row($processId);
        if ($row === null || $changes === []) {
            return;
        }
        $before = self::values($row);
        [$old, $new] = ChangeLog::diff($before, array_replace($before, $changes));
        if ($new === []) {
            return;
        }
        $this->connection->update('ld_opus_process', self::columns(array_replace($before, $changes)) + ['updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($row['id'])]);
        $this->changeLog->record(ChangeLog::PROCESS, $row['id'], 'updated', $old, $new, $actor);
    }

    /**
     * @param array<string, mixed> $data processPatch
     *
     * @return array<string, mixed> process
     */
    public function update(string $processId, array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $row = $this->row($processId) ?? throw OpusException::processNotFound($processId, $actor->german);
        $errors = $data === [] ? [['path' => '', 'message' => $actor->german ? 'Keine Änderung angegeben.' : 'No change given.']] : $this->validate($data, $row['id'], false, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $before = self::values($row);
        $after = $before;
        foreach (self::FIELDS as $field) {
            if (\array_key_exists($field, $data)) {
                $after[$field] = match ($field) {
                    'name' => self::translated($data['name']),
                    'defaultStationId' => \is_string($data['defaultStationId']) ? strtolower($data['defaultStationId']) : null,
                    'checklist' => self::checklist($data['checklist']),
                    'fields' => array_values($data['fields']),
                    default => $data[$field],
                };
            }
        }
        [$old, $new] = ChangeLog::diff($before, $after);
        if ($new !== []) {
            $this->connection->transactional(function () use ($row, $after, $old, $new, $actor): void {
                $this->connection->update('ld_opus_process', self::columns($after) + ['updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($row['id'])]);
                $this->changeLog->record(ChangeLog::PROCESS, $row['id'], 'updated', $old, $new, $actor);
            });
        }

        return $this->process($row['id'], $context) ?? [];
    }

    public function delete(string $processId, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $row = $this->row($processId) ?? throw OpusException::processNotFound($processId, $actor->german);
        $usage = $this->usage([$row['id']])[$row['id']];
        if ($usage['stationCount'] > 0 || $usage['stepCount'] > 0 || $usage['rules'] !== []) {
            throw OpusException::processInUse($row['id'], (string) $row['name'], $usage['stationCount'], $usage['stepCount'], $usage['rules'], $actor->german);
        }
        $this->connection->transactional(function () use ($row, $actor): void {
            $this->connection->delete('ld_opus_process', ['id' => Uuid::fromHexToBytes($row['id'])]);
            $this->changeLog->record(ChangeLog::PROCESS, $row['id'], 'deleted', self::values($row), null, $actor);
        });
    }

    /**
     * Neue Reihenfolge: position 10, 20, 30 …; alle Prozesse (auch inaktive), sonst 422.
     *
     * @param list<mixed> $processIds
     *
     * @return array{processes: list<array<string, mixed>>} mit inaktiven
     */
    public function order(array $processIds, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $all = $this->connection->fetchAllKeyValue('SELECT LOWER(HEX(id)), position FROM ld_opus_process ORDER BY position, name');
        $errors = [];
        $ids = [];
        foreach (array_values($processIds) as $i => $id) {
            if (!\is_string($id) || !isset($all[strtolower($id)])) {
                $errors[] = ['path' => 'processIds/' . $i, 'message' => $actor->german ? 'Arbeitsgang unbekannt.' : 'Unknown operation.'];
                continue;
            }
            $ids[strtolower($id)] = true;
        }
        if ($processIds === [] || (\count($ids) !== \count($processIds) && $errors === [])) {
            $errors[] = ['path' => 'processIds', 'message' => $actor->german ? 'Jeden Arbeitsgang nur einmal, mindestens einen.' : 'Each operation only once, at least one.'];
        }
        $missing = array_values(array_diff(array_keys($all), array_keys($ids)));
        if ($errors === [] && $missing !== []) {
            $names = $this->connection->fetchFirstColumn(
                'SELECT name FROM ld_opus_process WHERE id IN (:ids) ORDER BY position, name',
                ['ids' => array_map(Uuid::fromHexToBytes(...), $missing)],
                ['ids' => ArrayParameterType::BINARY],
            );
            $errors[] = ['path' => 'processIds', 'message' => $actor->german
                ? 'Bitte alle Arbeitsgänge in der neuen Reihenfolge schicken; es fehlen: ' . implode(', ', $names) . '.'
                : 'Please send all operations in the new order; missing: ' . implode(', ', $names) . '.'];
        }
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $this->connection->transactional(function () use ($ids, $all, $actor): void {
            foreach (array_keys($ids) as $index => $id) {
                $position = ($index + 1) * 10;
                if ((int) $all[$id] !== $position) {
                    $this->connection->update('ld_opus_process', ['position' => $position, 'updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($id)]);
                    $this->changeLog->record(ChangeLog::PROCESS, $id, 'reordered', ['position' => (int) $all[$id]], ['position' => $position], $actor);
                }
            }
        });

        return $this->list($context, true);
    }

    /**
     * Was einen Prozess benutzt: Stationen, Arbeitsschritte, Regeln (addProcess, removeProcess, setSetting).
     *
     * @param list<string> $processIds
     *
     * @return array<string, array{stationCount: int, stepCount: int, withoutStation: int, rules: list<array{id: string, name: string}>}>
     */
    public function usage(array $processIds): array
    {
        $result = array_fill_keys($processIds, ['stationCount' => 0, 'stepCount' => 0, 'withoutStation' => 0, 'rules' => []]);
        if ($processIds === []) {
            return $result;
        }
        $params = ['ids' => array_map(Uuid::fromHexToBytes(...), $processIds)];
        $types = ['ids' => ArrayParameterType::BINARY];
        foreach ($this->connection->fetchAllKeyValue('SELECT LOWER(HEX(process_id)), COUNT(*) FROM ld_opus_station WHERE process_id IN (:ids) GROUP BY process_id', $params, $types) as $id => $n) {
            $result[$id]['stationCount'] = (int) $n;
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.process_id)) AS id, COUNT(*) AS n,
                    SUM(s.station_id IS NULL AND s.status NOT IN (:completed) AND j.status <> :cancelled) AS without_station
             FROM ld_opus_job_step s JOIN ld_opus_job j ON j.id = s.job_id
             WHERE s.process_id IN (:ids) GROUP BY s.process_id',
            $params + ['completed' => StepStatus::COMPLETED, 'cancelled' => JobStatus::CANCELLED],
            $types + ['completed' => ArrayParameterType::STRING],
        ) as $row) {
            $result[$row['id']]['stepCount'] = (int) $row['n'];
            $result[$row['id']]['withoutStation'] = (int) $row['without_station'];
        }
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, actions FROM ld_opus_routing_rule ORDER BY name') as $rule) {
            $actions = \is_string($rule['actions']) ? (json_decode($rule['actions'], true) ?: []) : [];
            $named = [];
            foreach ($actions as $action) {
                if (\is_array($action) && \is_string($action['processId'] ?? null)) {
                    $named[strtolower($action['processId'])] = true;
                }
            }
            foreach (array_keys($named) as $id) {
                if (isset($result[$id])) {
                    $result[$id]['rules'][] = ['id' => $rule['id'], 'name' => (string) $rule['name']];
                }
            }
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function formatMany(array $rows, bool $german): array
    {
        $ids = array_column($rows, 'id');
        $usage = $this->usage($ids);
        $stations = [];
        if ($ids !== []) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(process_id)) AS process_id FROM ld_opus_station WHERE process_id IN (:ids) ORDER BY position, name',
                ['ids' => array_map(Uuid::fromHexToBytes(...), $ids)],
                ['ids' => ArrayParameterType::BINARY],
            ) as $s) {
                $stations[$s['process_id']][] = $s['id'];
            }
        }

        return array_map(static function (array $row) use ($usage, $stations, $german): array {
            $u = $usage[$row['id']];

            return [
                'id' => $row['id'],
                'name' => ['de-DE' => (string) $row['name'], 'en-GB' => $row['name_en'] !== null && $row['name_en'] !== '' ? (string) $row['name_en'] : null],
                'label' => !$german && $row['name_en'] !== null && $row['name_en'] !== '' ? (string) $row['name_en'] : (string) $row['name'],
                'position' => max(0, (int) $row['position']),
                'mode' => \in_array($row['mode'], OpusProcessDefinition::MODES, true) ? $row['mode'] : OpusProcessDefinition::MODE_REQUIRED,
                'defaultStationId' => $row['default_station_id'] ?: null,
                'active' => (bool) $row['active'],
                'stationIds' => $stations[$row['id']] ?? [],
                'inUse' => $u['stationCount'] > 0 || $u['stepCount'] > 0 || $u['rules'] !== [],
                'checklist' => self::decodeChecklist($row['checklist'] ?? null),
                'checklistRequired' => (bool) ($row['checklist_required'] ?? true),
                'routeLevel' => RouteLevel::effective(null, $row['route_level'] ?? null), // 0.31
                'fields' => self::fields($row['fields'] ?? null),
                'counts' => ['withoutStation' => $u['withoutStation']],
            ];
        }, $rows);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array{path: string, message: string}>
     */
    private function validate(array $data, ?string $ownId, bool $create, bool $german): array
    {
        $errors = [];
        $add = static function (string $path, string $de, string $en) use (&$errors, $german): void {
            $errors[] = ['path' => $path, 'message' => $german ? $de : $en];
        };
        foreach (array_keys($data) as $field) {
            if (!\in_array($field, self::FIELDS, true)) {
                $add((string) $field, 'Unbekanntes Feld.', 'Unknown field.');
            }
        }
        if ($create || \array_key_exists('name', $data)) {
            $name = $data['name'] ?? null;
            $de = \is_array($name) && \is_string($name['de-DE'] ?? null) ? trim($name['de-DE']) : '';
            $en = \is_array($name) ? ($name['en-GB'] ?? null) : null;
            if (!\is_array($name) || array_diff(array_keys($name), ['de-DE', 'en-GB']) !== [] || $de === '' || mb_strlen($de) > 255) {
                $add('name/de-DE', 'Name angeben (bis 255 Zeichen), z. B. „Laminieren“.', 'Enter a name (up to 255 characters), e.g. “Laminating”.');
            } elseif ($this->nameTaken($de, $ownId)) {
                $add('name/de-DE', \sprintf('Den Arbeitsgang „%s“ gibt es schon.', $de), \sprintf('The operation “%s” already exists.', $de));
            }
            if ($en !== null && (!\is_string($en) || mb_strlen($en) > 255)) {
                $add('name/en-GB', 'Englischer Name: Text bis 255 Zeichen oder leer.', 'English name: text up to 255 characters or empty.');
            }
        }
        if (\array_key_exists('position', $data) && (!\is_int($data['position']) || $data['position'] < 0)) {
            $add('position', 'Reihenfolge: ganze Zahl ab 0.', 'Order: whole number from 0.');
        }
        if (\array_key_exists('mode', $data) && !\in_array($data['mode'], OpusProcessDefinition::MODES, true)) {
            $add('mode', 'Pflicht (required) oder nur per Regel (rule).', 'Required or only by rule.');
        }
        if (\array_key_exists('active', $data) && !\is_bool($data['active'])) {
            $add('active', 'Ja oder nein.', 'Yes or no.');
        }
        if (\array_key_exists('defaultStationId', $data) && $data['defaultStationId'] !== null) {
            $sid = $data['defaultStationId'];
            $belongs = \is_string($sid) && Uuid::isValid($sid) && $ownId !== null && $this->connection->fetchOne(
                'SELECT 1 FROM ld_opus_station WHERE id = :id AND process_id = :p',
                ['id' => Uuid::fromHexToBytes($sid), 'p' => Uuid::fromHexToBytes($ownId)],
            ) !== false;
            if (!$belongs) {
                $add('defaultStationId', 'Standardstation: eine Station dieses Arbeitsgangs oder keine.', 'Default station: a station of this operation or none.');
            }
        }
        if (\array_key_exists('checklistRequired', $data) && !\is_bool($data['checklistRequired'])) {
            $add('checklistRequired', 'Ja oder nein.', 'Yes or no.');
        }
        if (\array_key_exists('checklist', $data)) {
            $this->validateChecklist($data['checklist'], $add);
        }
        // 0.31: Stufe und Felder des Produktionswegs
        if (\array_key_exists('routeLevel', $data) && !\in_array($data['routeLevel'], RouteLevel::ALL, true)) {
            $add('routeLevel', 'Stufe: nur ansehen (view), offene Schritte (open_steps) oder ganzer Weg (full).', 'Level: view, open_steps or full.');
        }
        if (\array_key_exists('fields', $data)) {
            $this->validateFields($data['fields'], $add);
        }

        return $errors;
    }

    /**
     * 0.11: Prüfliste prüfen (admin-process.schema.json#/$defs/checklistDef), Pfade checklist/<i>/<feld>.
     *
     * @param callable(string, string, string): void $add
     */
    private function validateChecklist(mixed $list, callable $add): void
    {
        if (!\is_array($list) || !array_is_list($list) || \count($list) > 20) {
            $add('checklist', 'Prüfliste: Liste mit höchstens 20 Punkten.', 'Checklist: list with at most 20 items.');

            return;
        }
        $settingKeys = array_flip($this->connection->fetchFirstColumn('SELECT `key` FROM ld_opus_setting_type'));
        $processIds = array_flip($this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_process'));
        $keys = [];
        foreach ($list as $i => $item) {
            $path = 'checklist/' . $i;
            if (!\is_array($item) || array_is_list($item)) {
                $add($path, 'Prüfpunkt: Objekt mit key und type.', 'Check item: object with key and type.');
                continue;
            }
            foreach (array_keys($item) as $field) {
                if (!\in_array($field, self::CHECK_FIELDS, true)) {
                    $add($path . '/' . $field, 'Unbekanntes Feld.', 'Unknown field.');
                }
            }
            $key = $item['key'] ?? null;
            if (!\is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,31}$/', $key) !== 1) {
                $add($path . '/key', 'Schlüssel: klein, Ziffern und _, bis 32 Zeichen, z. B. „laminate“.', 'Key: lower case, digits and _, up to 32 characters, e.g. “laminate”.');
            } elseif (isset($keys[$key])) {
                $add($path . '/key', \sprintf('Den Schlüssel „%s“ gibt es in der Liste schon.', $key), \sprintf('The key “%s” is already in the list.', $key));
            } else {
                $keys[$key] = true;
            }
            $type = $item['type'] ?? null;
            if (!\in_array($type, self::CHECK_TYPES, true)) {
                $add($path . '/type', 'Art: Stückzahl, Einstellung, Option, Material oder Prüfsatz.', 'Type: quantity, setting, option, material or text.');
            }
            $settingKey = $item['settingKey'] ?? null;
            if ($type === 'setting' && (!\is_string($settingKey) || !isset($settingKeys[$settingKey]))) {
                $add($path . '/settingKey', 'Einstellung wählen (vorhandene Einstellungsart).', 'Choose a setting (existing setting type).');
            } elseif ($type !== 'setting' && $settingKey !== null) {
                $add($path . '/settingKey', 'Nur bei Art Einstellung.', 'Only for type setting.');
            }
            $group = $item['group'] ?? null;
            if ($type === 'option' && (!\is_string($group) || trim($group) === '' || mb_strlen($group) > 100)) {
                $add($path . '/group', 'Optionsgruppe der Bestellung angeben, z. B. „schnitt“.', 'Enter the option group of the order, e.g. “schnitt”.');
            } elseif ($type !== 'option' && $group !== null) {
                $add($path . '/group', 'Nur bei Art Option.', 'Only for type option.');
            }
            foreach (['label', 'emptyLabel'] as $field) {
                $value = $item[$field] ?? null;
                if ($value !== null && !self::validTranslated($value)) {
                    $add($path . '/' . $field, 'Text je Sprache: de-DE Pflicht (bis 255 Zeichen), en-GB optional.', 'Text per language: de-DE required (up to 255 characters), en-GB optional.');
                }
            }
            if ($type === 'text' && ($item['label'] ?? null) === null) {
                $add($path . '/label', 'Prüfsatz angeben, z. B. „Druckbild ohne Streifen“.', 'Enter the check, e.g. “Print without stripes”.');
            }
            if (\array_key_exists('hideIfEmpty', $item) && !\is_bool($item['hideIfEmpty'])) {
                $add($path . '/hideIfEmpty', 'Ja oder nein.', 'Yes or no.');
            }
            $reroute = $item['rerouteProcessId'] ?? null;
            if ($reroute !== null && (!\is_string($reroute) || !isset($processIds[strtolower($reroute)]))) {
                $add($path . '/rerouteProcessId', 'Verschieben nach: ein vorhandener Arbeitsgang oder keiner.', 'Move to: an existing operation or none.');
            }
        }
    }

    private static function validTranslated(mixed $value): bool
    {
        if (!\is_array($value) || array_diff(array_keys($value), ['de-DE', 'en-GB']) !== []) {
            return false;
        }
        $de = $value['de-DE'] ?? null;
        $en = $value['en-GB'] ?? null;

        return \is_string($de) && trim($de) !== '' && mb_strlen($de) <= 255 && ($en === null || (\is_string($en) && mb_strlen($en) <= 255));
    }

    /**
     * 0.11: Prüfliste in Vertragsform (alle Felder, Vorgaben gesetzt).
     *
     * @param list<array<string, mixed>> $list geprüft
     *
     * @return list<array<string, mixed>>
     */
    public static function checklist(array $list): array
    {
        $text = static fn (mixed $v): ?array => \is_array($v) && \is_string($v['de-DE'] ?? null) && trim($v['de-DE']) !== ''
            ? ['de-DE' => trim($v['de-DE']), 'en-GB' => \is_string($v['en-GB'] ?? null) && trim($v['en-GB']) !== '' ? trim($v['en-GB']) : null]
            : null;

        return array_values(array_map(static fn (array $i): array => [
            'key' => (string) $i['key'],
            'type' => (string) $i['type'],
            'settingKey' => $i['type'] === 'setting' ? (string) $i['settingKey'] : null,
            'group' => $i['type'] === 'option' ? trim((string) $i['group']) : null,
            'label' => $text($i['label'] ?? null),
            'emptyLabel' => $text($i['emptyLabel'] ?? null),
            'hideIfEmpty' => (bool) ($i['hideIfEmpty'] ?? false),
            'rerouteProcessId' => \is_string($i['rerouteProcessId'] ?? null) ? strtolower($i['rerouteProcessId']) : null,
        ], array_filter($list, '\is_array')));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function decodeChecklist(mixed $json): array
    {
        $list = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($list) && array_is_list($list) ? self::checklist(array_values(array_filter($list, static fn ($i) => \is_array($i) && isset($i['key'], $i['type'])))) : [];
    }

    /**
     * 0.31: Felder im Produktionsweg – aktive Einstellungsarten, jede nur einmal.
     *
     * @param callable(string, string, string): void $add
     */
    private function validateFields(mixed $fields, callable $add): void
    {
        if (!\is_array($fields) || !array_is_list($fields) || \count($fields) > 50) {
            $add('fields', 'Felder als Liste (höchstens 50).', 'Fields as a list (at most 50).');

            return;
        }
        $active = array_flip($this->connection->fetchFirstColumn('SELECT `key` FROM ld_opus_setting_type WHERE active = 1'));
        $seen = [];
        foreach ($fields as $i => $key) {
            if (!\is_string($key) || !isset($active[$key])) {
                $add('fields/' . $i, 'Diese Einstellungsart gibt es nicht oder sie ist inaktiv.', 'This setting type does not exist or is inactive.');
            } elseif (isset($seen[$key])) {
                $add('fields/' . $i, 'Diese Einstellungsart ist doppelt.', 'This setting type appears twice.');
            } else {
                $seen[$key] = true;
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function fields(mixed $json): array
    {
        return array_values(array_filter(StationReader::jsonList($json), 'is_string'));
    }

    private function nameTaken(string $name, ?string $ownId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ld_opus_process WHERE LOWER(name) = :n' . ($ownId !== null ? ' AND id <> :id' : ''),
            ['n' => mb_strtolower($name)] + ($ownId !== null ? ['id' => Uuid::fromHexToBytes($ownId)] : []),
        ) !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(string $processId): ?array
    {
        if (!Uuid::isValid($processId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, name_en, position, mode, LOWER(HEX(default_station_id)) AS default_station_id, active, checklist, checklist_required, route_level, fields FROM ld_opus_process WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($processId)],
        );

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function values(array $row): array
    {
        return [
            'name' => ['de-DE' => (string) $row['name'], 'en-GB' => $row['name_en'] !== null && $row['name_en'] !== '' ? (string) $row['name_en'] : null],
            'position' => (int) $row['position'],
            'mode' => (string) $row['mode'],
            'defaultStationId' => $row['default_station_id'] ?: null,
            'active' => (bool) $row['active'],
            'checklist' => self::decodeChecklist($row['checklist'] ?? null),
            'checklistRequired' => (bool) ($row['checklist_required'] ?? true),
            'routeLevel' => RouteLevel::effective(null, $row['route_level'] ?? null),
            'fields' => self::fields($row['fields'] ?? null),
        ];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function columns(array $values): array
    {
        return [
            'name' => $values['name']['de-DE'],
            'name_en' => $values['name']['en-GB'],
            'position' => (int) $values['position'],
            'mode' => $values['mode'],
            'default_station_id' => $values['defaultStationId'] !== null ? Uuid::fromHexToBytes($values['defaultStationId']) : null,
            'active' => (int) (bool) $values['active'],
            'checklist' => ($values['checklist'] ?? []) === [] ? null : json_encode($values['checklist'], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'checklist_required' => (int) (bool) ($values['checklistRequired'] ?? true),
            'route_level' => RouteLevel::effective(null, $values['routeLevel'] ?? null),
            'fields' => ($values['fields'] ?? []) === [] ? null : json_encode(array_values($values['fields']), \JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @param array<string, mixed> $name
     *
     * @return array{de-DE: string, en-GB: ?string}
     */
    private static function translated(array $name): array
    {
        $en = \is_string($name['en-GB'] ?? null) && trim($name['en-GB']) !== '' ? trim($name['en-GB']) : null;

        return ['de-DE' => trim((string) $name['de-DE']), 'en-GB' => $en];
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
