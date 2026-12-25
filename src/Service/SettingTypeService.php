<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\SettingType\OpusSettingTypeDefinition;
use Lohndruckerei\Opus\Routing\SettingCatalog;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * 0.7: Einstellungsarten pflegen (admin-setting.schema.json, README 0.7), mit Änderungsprotokoll (setting_type).
 * Rechte (lesen ld_opus.viewer, pflegen ld_opus.admin) prüft der Controller. Opus legt keine Einstellungsarten an –
 * der Planer pflegt sie im Editor.
 *
 * - key eindeutig und fest (wie kind); select braucht mindestens einen Auswahlwert, Auswahlschlüssel eindeutig
 * - Auswahlwert, den eine Station, Regel oder offene Route noch nutzt, darf nicht wegfallen (422 path options)
 * - Löschen nur, wenn nichts den Schlüssel nennt (409 OPUS__SETTING_TYPE_IN_USE)
 */
class SettingTypeService
{
    private const CREATE_FIELDS = ['key', 'name', 'kind', 'options', 'unit', 'help', 'position', 'active', 'repeat', 'reportDeviation'];
    private const PATCH_FIELDS = ['name', 'options', 'unit', 'help', 'position', 'active', 'repeat', 'reportDeviation'];

    public function __construct(
        private readonly Connection $connection,
        private readonly SettingCatalog $settingCatalog,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @return array{settingTypes: list<array<string, mixed>>}
     */
    public function list(Context $context, bool $includeInactive = false): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $types = array_values(array_filter($this->settingCatalog->types(), static fn (array $t) => $includeInactive || $t['active']));
        $usage = $this->usage(array_column($types, 'key'));

        return ['settingTypes' => array_map(fn (array $t) => $this->format($t, $usage[$t['key']], $german), $types)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function settingType(string $id, Context $context): ?array
    {
        $type = $this->find($id);
        if ($type === null) {
            return null;
        }

        return $this->format($type, $this->usage([$type['key']])[$type['key']], $this->actorResolver->resolve($context)->german);
    }

    /**
     * @param array<string, mixed> $data settingTypeWrite
     *
     * @return array<string, mixed> settingType
     */
    public function create(array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $data += ['options' => [], 'unit' => null, 'help' => null, 'active' => true, 'repeat' => false, 'reportDeviation' => false];
        $errors = $this->validate($data, null, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $id = Uuid::randomHex();
        $values = self::values($data + [
            'position' => isset($data['position']) ? (int) $data['position'] : (int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 10 FROM ld_opus_setting_type'),
        ]);
        $this->connection->transactional(function () use ($id, $values, $actor): void {
            $this->connection->insert('ld_opus_setting_type', self::columns($values) + ['id' => Uuid::fromHexToBytes($id), 'created_at' => self::now()]);
            $this->changeLog->record(ChangeLog::SETTING_TYPE, $id, 'created', null, $values, $actor);
        });

        return $this->settingType($id, $context) ?? [];
    }

    /**
     * @param array<string, mixed> $data settingTypePatch
     *
     * @return array<string, mixed> settingType
     */
    public function update(string $id, array $data, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $type = $this->find($id) ?? throw OpusException::settingTypeNotFound($id, $actor->german);
        $errors = $data === [] ? [['path' => '', 'message' => $actor->german ? 'Keine Änderung angegeben.' : 'No change given.']] : $this->validate($data, $type, $actor->german);
        if ($errors !== []) {
            throw OpusException::validationFailed($errors, $actor->german);
        }
        $before = self::values(self::write($type));
        $after = self::values(array_replace(self::write($type), array_intersect_key($data, array_flip(self::PATCH_FIELDS))));
        [$old, $new] = ChangeLog::diff($before, $after);
        if ($new !== []) {
            $this->connection->transactional(function () use ($type, $after, $old, $new, $actor): void {
                $this->connection->update('ld_opus_setting_type', self::columns($after) + ['updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($type['id'])]);
                $this->changeLog->record(ChangeLog::SETTING_TYPE, $type['id'], 'updated', $old, $new, $actor);
            });
        }

        return $this->settingType($type['id'], $context) ?? [];
    }

    public function delete(string $id, Context $context): void
    {
        $actor = $this->actorResolver->resolve($context);
        $type = $this->find($id) ?? throw OpusException::settingTypeNotFound($id, $actor->german);
        $usage = $this->usage([$type['key']])[$type['key']];
        if ($usage['stationCount'] > 0 || $usage['stepCount'] > 0 || $usage['rules'] !== [] || $usage['processes'] !== []) {
            throw OpusException::settingTypeInUse($type['id'], $type['name'], $usage['stationCount'], $usage['stepCount'], $usage['rules'], $actor->german, $usage['processes']);
        }
        $this->connection->transactional(function () use ($type, $actor): void {
            $this->connection->delete('ld_opus_setting_type', ['id' => Uuid::fromHexToBytes($type['id'])]);
            $this->changeLog->record(ChangeLog::SETTING_TYPE, $type['id'], 'deleted', self::values(self::write($type)), null, $actor);
        });
    }

    /**
     * Wer einen Schlüssel nennt: Stationen (Fähigkeiten, Vorgaben, Vorlagen), Schritte, Regeln (setSetting). Dazu die
     * genutzten Auswahlwerte (Stationen, Regeln, offene Schritte), damit sie beim Ändern nicht wegfallen.
     *
     * @param list<string> $keys
     *
     * @return array<string, array{stationCount: int, stepCount: int, rules: list<array{id: string, name: string}>, processes: list<string>, values: array<string, true>}>
     */
    public function usage(array $keys): array
    {
        $result = array_fill_keys($keys, ['stationCount' => 0, 'stepCount' => 0, 'rules' => [], 'processes' => [], 'values' => []]);
        if ($keys === []) {
            return $result;
        }
        // 0.31: Feld im Produktionsweg eines Prozesses
        foreach ($this->connection->fetchAllAssociative('SELECT name, fields FROM ld_opus_process WHERE fields IS NOT NULL ORDER BY position, name') as $row) {
            foreach (ProcessService::fields($row['fields']) as $key) {
                if (isset($result[$key])) {
                    $result[$key]['processes'][] = (string) $row['name'];
                }
            }
        }
        foreach ($this->connection->fetchAllAssociative('SELECT capabilities, defaults, presets FROM ld_opus_station') as $row) {
            $capabilities = self::decode($row['capabilities']);
            $defaults = self::decode($row['defaults']);
            $presets = array_filter(array_map(static fn ($p) => \is_array($p['settings'] ?? null) ? $p['settings'] : null, self::decode($row['presets'])));
            foreach ($keys as $key) {
                $used = false;
                if (\is_array($capabilities[$key] ?? null)) {
                    $used = true;
                    foreach ((array) ($capabilities[$key]['values'] ?? []) as $v) {
                        if (\is_string($v)) {
                            $result[$key]['values'][$v] = true;
                        }
                    }
                }
                foreach ([$defaults, ...$presets] as $set) {
                    if (\array_key_exists($key, $set)) {
                        $used = true;
                        if (\is_string($set[$key])) {
                            $result[$key]['values'][$set[$key]] = true;
                        }
                    }
                }
                $result[$key]['stationCount'] += $used ? 1 : 0;
            }
        }
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, name, actions FROM ld_opus_routing_rule ORDER BY name') as $rule) {
            $named = [];
            foreach (self::decode($rule['actions']) as $action) {
                if (\is_array($action) && \in_array($action['type'] ?? null, ['setSetting', 'setSettingFromOrder'], true) && \is_string($action['settingKey'] ?? null) && isset($result[$action['settingKey']])) {
                    $named[$action['settingKey']] = true;
                    if (\is_string($action['value'] ?? null)) {
                        $result[$action['settingKey']]['values'][$action['value']] = true;
                    }
                    // 0.10: Zielwerte der Abbildung zählen wie feste Werte (Option nicht löschen, solange eine Regel sie nutzt)
                    foreach (\is_array($action['map'] ?? null) ? $action['map'] : [] as $to) {
                        if (\is_string($to)) {
                            $result[$action['settingKey']]['values'][$to] = true;
                        }
                    }
                }
            }
            foreach (array_keys($named) as $key) {
                $result[$key]['rules'][] = ['id' => $rule['id'], 'name' => (string) $rule['name']];
            }
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT s.settings, s.status, j.status AS job_status FROM ld_opus_job_step s JOIN ld_opus_job j ON j.id = s.job_id WHERE s.settings IS NOT NULL'
        ) as $row) {
            $open = !\in_array($row['status'], StepStatus::COMPLETED, true) && $row['job_status'] !== JobStatus::CANCELLED;
            $seen = [];
            foreach (self::decode($row['settings']) as $setting) {
                $key = \is_array($setting) && \is_string($setting['key'] ?? null) ? $setting['key'] : null;
                if ($key === null || !isset($result[$key])) {
                    continue;
                }
                $seen[$key] = true;
                if ($open && \is_string($setting['value'] ?? null)) {
                    $result[$key]['values'][$setting['value']] = true;
                }
            }
            foreach (array_keys($seen) as $key) {
                ++$result[$key]['stepCount'];
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed>                                                                              $type
     * @param array{stationCount: int, stepCount: int, rules: list<array{id: string, name: string}>, processes: list<string>, values: array<string, true>} $usage
     *
     * @return array<string, mixed>
     */
    private function format(array $type, array $usage, bool $german): array
    {
        $help = $type['help'] !== null ? ['de-DE' => $type['help'], 'en-GB' => $type['helpEn']] : null;

        return [
            'id' => $type['id'],
            'key' => $type['key'],
            'name' => ['de-DE' => $type['name'], 'en-GB' => $type['nameEn']],
            'label' => SettingCatalog::label($type, $type['key'], $german),
            'kind' => $type['kind'],
            'options' => $type['kind'] === 'select' ? array_map(static fn (array $o) => [
                'key' => $o['key'],
                'name' => ['de-DE' => $o['name'], 'en-GB' => $o['nameEn']],
                'label' => !$german && $o['nameEn'] !== null ? $o['nameEn'] : $o['name'],
                'active' => $o['active'],
            ], $type['options']) : [],
            'unit' => $type['kind'] === 'number' ? $type['unit'] : null,
            'help' => $help,
            'helpText' => $help === null ? null : (!$german && $type['helpEn'] !== null ? $type['helpEn'] : $type['help']),
            'position' => $type['position'],
            'active' => $type['active'],
            'repeat' => $type['repeat'], // 0.9
            'reportDeviation' => $type['reportDeviation'], // 0.31
            'inUse' => $usage['stationCount'] > 0 || $usage['processes'] !== [] || $usage['stepCount'] > 0 || $usage['rules'] !== [],
        ];
    }

    /**
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $current null = anlegen
     *
     * @return list<array{path: string, message: string}>
     */
    private function validate(array $data, ?array $current, bool $german): array
    {
        $errors = [];
        $add = static function (string $path, string $de, string $en) use (&$errors, $german): void {
            $errors[] = ['path' => $path, 'message' => $german ? $de : $en];
        };
        $fields = $current === null ? self::CREATE_FIELDS : self::PATCH_FIELDS;
        foreach (array_keys($data) as $field) {
            if (!\in_array($field, $fields, true)) {
                $add((string) $field, \in_array($field, ['key', 'kind'], true) ? 'Schlüssel und Typ sind nach dem Anlegen fest.' : 'Unbekanntes Feld.', \in_array($field, ['key', 'kind'], true) ? 'Key and type cannot be changed after creation.' : 'Unknown field.');
            }
        }
        $kind = $current['kind'] ?? ($data['kind'] ?? null);
        if ($current === null) {
            $key = $data['key'] ?? null;
            if (!\is_string($key) || !preg_match(SettingCatalog::KEY_PATTERN, $key)) {
                $add('key', 'Schlüssel: klein, Ziffern und _, beginnt mit einem Buchstaben, z. B. print_mode.', 'Key: lower case, digits and _, starting with a letter, e.g. print_mode.');
            } elseif ($this->connection->fetchOne('SELECT 1 FROM ld_opus_setting_type WHERE `key` = :k', ['k' => $key]) !== false) {
                $add('key', \sprintf('Den Schlüssel „%s“ gibt es schon.', $key), \sprintf('The key “%s” already exists.', $key));
            }
            if (!\in_array($kind, OpusSettingTypeDefinition::KINDS, true)) {
                $add('kind', 'Typ: Auswahl (select), Zahl (number), ja/nein (bool) oder Text (text).', 'Type: select, number, bool or text.');
            }
        }
        if ($current === null || \array_key_exists('name', $data)) {
            self::checkTranslated($data['name'] ?? null, 'name', 255, true, $add, ['Name angeben (bis 255 Zeichen), z. B. „Druckmodus“.', 'Enter a name (up to 255 characters), e.g. “Print mode”.']);
        }
        if (\array_key_exists('help', $data) && $data['help'] !== null) {
            self::checkTranslated($data['help'], 'help', 1000, true, $add, ['Hilfetext bis 1000 Zeichen, mit Praxisbeispiel.', 'Help text up to 1000 characters, with an example.']);
        }
        if (\array_key_exists('unit', $data) && $data['unit'] !== null && (!\is_string($data['unit']) || mb_strlen($data['unit']) > 16 || $kind !== 'number')) {
            $add('unit', 'Einheit nur bei Zahlen, bis 16 Zeichen, z. B. „mm“.', 'Unit only for numbers, up to 16 characters, e.g. “mm”.');
        }
        if (\array_key_exists('position', $data) && (!\is_int($data['position']) || $data['position'] < 0)) {
            $add('position', 'Reihenfolge: ganze Zahl ab 0.', 'Order: whole number from 0.');
        }
        if (\array_key_exists('active', $data) && !\is_bool($data['active'])) {
            $add('active', 'Ja oder nein.', 'Yes or no.');
        }
        if (\array_key_exists('repeat', $data) && !\is_bool($data['repeat'])) {
            $add('repeat', 'Ja oder nein.', 'Yes or no.');
        }
        if (\array_key_exists('reportDeviation', $data) && !\is_bool($data['reportDeviation'])) {
            $add('reportDeviation', 'Ja oder nein.', 'Yes or no.');
        }
        if ($current === null || \array_key_exists('options', $data)) {
            $options = $data['options'] ?? [];
            if (!\is_array($options) || !array_is_list($options) || \count($options) > 100) {
                $add('options', 'Auswahlwerte als Liste (höchstens 100).', 'Options as a list (at most 100).');
            } elseif ($kind === 'select' && $options === []) {
                $add('options', 'Mindestens einen Auswahlwert angeben, z. B. „4C“.', 'Add at least one option, e.g. “4C”.');
            } elseif ($kind !== 'select' && $options !== []) {
                $add('options', 'Auswahlwerte gibt es nur beim Typ Auswahl.', 'Options are only for the select type.');
            } else {
                $seen = [];
                foreach ($options as $i => $option) {
                    $ok = \is_array($option) && array_diff(array_keys($option), ['key', 'name', 'active']) === [];
                    $key = $ok ? ($option['key'] ?? null) : null;
                    if (!\is_string($key) || !preg_match(SettingCatalog::OPTION_PATTERN, $key)) {
                        $add('options/' . $i . '/key', 'Schlüssel des Auswahlwerts: klein, Ziffern und _ . -, z. B. ws_4c.', 'Option key: lower case, digits and _ . -, e.g. ws_4c.');
                    } elseif (isset($seen[$key])) {
                        $add('options/' . $i . '/key', \sprintf('Den Auswahlwert „%s“ gibt es doppelt.', $key), \sprintf('The option “%s” appears twice.', $key));
                    } else {
                        $seen[$key] = true;
                    }
                    if ($ok) {
                        self::checkTranslated($option['name'] ?? null, 'options/' . $i . '/name', 255, true, $add, ['Name des Auswahlwerts angeben, z. B. „WS+4C“.', 'Enter the option name, e.g. “W+4C”.']);
                        if (\array_key_exists('active', $option) && !\is_bool($option['active'])) {
                            $add('options/' . $i . '/active', 'Ja oder nein.', 'Yes or no.');
                        }
                    }
                }
                if ($current !== null && $errors === []) {
                    $used = array_keys($this->usage([$current['key']])[$current['key']]['values']);
                    $missing = array_values(array_diff($used, array_keys($seen)));
                    if ($missing !== []) {
                        $add('options', \sprintf('Noch benutzt, bitte nur deaktivieren: %s.', implode(', ', $missing)), \sprintf('Still in use, please only deactivate: %s.', implode(', ', $missing)));
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param callable(string, string, string): void $add
     * @param array{0: string, 1: string}             $message
     */
    private static function checkTranslated(mixed $value, string $path, int $max, bool $required, callable $add, array $message): void
    {
        $de = \is_array($value) && \is_string($value['de-DE'] ?? null) ? trim($value['de-DE']) : '';
        if (!\is_array($value) || array_diff(array_keys($value), ['de-DE', 'en-GB']) !== [] || ($required && $de === '') || mb_strlen($de) > $max) {
            $add($path . '/de-DE', $message[0], $message[1]);

            return;
        }
        $en = $value['en-GB'] ?? null;
        if ($en !== null && (!\is_string($en) || mb_strlen($en) > $max)) {
            $add($path . '/en-GB', \sprintf('Englisch: Text bis %d Zeichen oder leer.', $max), \sprintf('English: text up to %d characters or empty.', $max));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function find(string $id): ?array
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(id)) AS id, `key`, name, name_en, kind, options, unit, help, help_en, position, active, `repeat`, report_deviation FROM ld_opus_setting_type WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($id)],
        );

        return $row === false ? null : SettingCatalog::fromRow($row);
    }

    /**
     * Einstellungsart (Katalogform) → Schreibform wie im Vertrag.
     *
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    private static function write(array $type): array
    {
        return [
            'key' => $type['key'],
            'name' => ['de-DE' => $type['name'], 'en-GB' => $type['nameEn']],
            'kind' => $type['kind'],
            'options' => array_map(static fn (array $o) => ['key' => $o['key'], 'name' => ['de-DE' => $o['name'], 'en-GB' => $o['nameEn']], 'active' => $o['active']], $type['options']),
            'unit' => $type['unit'],
            'help' => $type['help'] !== null ? ['de-DE' => $type['help'], 'en-GB' => $type['helpEn']] : null,
            'position' => $type['position'],
            'active' => $type['active'],
            'repeat' => $type['repeat'],
            'reportDeviation' => $type['reportDeviation'],
        ];
    }

    /**
     * Normalisiert (getrimmt, en-GB leer → null) für Protokoll und Spalten.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function values(array $data): array
    {
        $text = static fn (mixed $v) => \is_string($v) && trim($v) !== '' ? trim($v) : null;
        $translated = static fn (mixed $v) => \is_array($v) ? ['de-DE' => trim((string) ($v['de-DE'] ?? '')), 'en-GB' => $text($v['en-GB'] ?? null)] : null;

        return [
            'key' => (string) $data['key'],
            'name' => $translated($data['name']),
            'kind' => (string) $data['kind'],
            'options' => array_map(static fn (array $o) => ['key' => (string) $o['key'], 'name' => $translated($o['name']), 'active' => (bool) ($o['active'] ?? true)], array_values($data['options'] ?? [])),
            'unit' => $data['kind'] === 'number' ? $text($data['unit'] ?? null) : null,
            'help' => $translated($data['help'] ?? null),
            'position' => (int) ($data['position'] ?? 0),
            'active' => (bool) ($data['active'] ?? true),
            'repeat' => (bool) ($data['repeat'] ?? false),
            'reportDeviation' => (bool) ($data['reportDeviation'] ?? false),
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
            '`key`' => $values['key'],
            'name' => $values['name']['de-DE'],
            'name_en' => $values['name']['en-GB'],
            'kind' => $values['kind'],
            'options' => json_encode(array_map(static fn (array $o) => ['key' => $o['key'], 'name' => $o['name']['de-DE'], 'nameEn' => $o['name']['en-GB'], 'active' => $o['active']], $values['options']), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'unit' => $values['unit'],
            'help' => $values['help']['de-DE'] ?? null,
            'help_en' => $values['help']['en-GB'] ?? null,
            'position' => $values['position'],
            'active' => (int) $values['active'],
            '`repeat`' => (int) $values['repeat'],
            'report_deviation' => (int) $values['reportDeviation'],
        ];
    }

    /**
     * @return array<mixed>
     */
    private static function decode(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($value) ? $value : [];
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
