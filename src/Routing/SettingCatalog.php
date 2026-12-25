<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;

/**
 * 0.7: Einstellungsarten lesen und Werte prüfen (admin-setting.schema.json). Wird von Stationspflege, Regelprüfung,
 * RoutingEngine und Lesern genutzt; ändert nichts.
 *
 * Form einer Einstellungsart hier: {id, key, name, nameEn, kind, options: list<{key, name, nameEn, active}>, unit, help,
 * helpEn, position, active, repeat, reportDeviation}.
 */
class SettingCatalog
{
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';
    public const OPTION_PATTERN = '/^[a-z0-9][a-z0-9_.-]{0,63}$/';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, array<string, mixed>> Schlüssel → Einstellungsart, nach position, dann Name
     */
    public function types(): array
    {
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, `key`, name, name_en, kind, options, unit, help, help_en, position, active, `repeat`, report_deviation FROM ld_opus_setting_type ORDER BY position, name'
        ) as $row) {
            $result[(string) $row['key']] = self::fromRow($row);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function fromRow(array $row): array
    {
        $options = \is_string($row['options'] ?? null) ? (json_decode($row['options'], true) ?: []) : [];

        return [
            'id' => (string) $row['id'],
            'key' => (string) $row['key'],
            'name' => (string) $row['name'],
            'nameEn' => $row['name_en'] !== null && $row['name_en'] !== '' ? (string) $row['name_en'] : null,
            'kind' => (string) $row['kind'],
            'options' => array_values(array_filter(array_map(static fn ($o) => \is_array($o) && \is_string($o['key'] ?? null) ? [
                'key' => $o['key'],
                'name' => (string) ($o['name'] ?? $o['key']),
                'nameEn' => \is_string($o['nameEn'] ?? null) && $o['nameEn'] !== '' ? $o['nameEn'] : null,
                'active' => (bool) ($o['active'] ?? true),
            ] : null, \is_array($options) ? $options : []))),
            'unit' => $row['unit'] !== null && $row['unit'] !== '' ? (string) $row['unit'] : null,
            'help' => $row['help'] !== null && $row['help'] !== '' ? (string) $row['help'] : null,
            'helpEn' => $row['help_en'] !== null && $row['help_en'] !== '' ? (string) $row['help_en'] : null,
            'position' => max(0, (int) $row['position']),
            'active' => (bool) $row['active'],
            'repeat' => (bool) ($row['repeat'] ?? false), // 0.9
            'reportDeviation' => (bool) ($row['report_deviation'] ?? false), // 0.31
        ];
    }

    /**
     * @param array<string, mixed>|null $type
     */
    public static function label(?array $type, string $key, bool $german): string
    {
        if ($type === null) {
            return $key;
        }

        return !$german && $type['nameEn'] !== null ? $type['nameEn'] : $type['name'];
    }

    /**
     * @param array<string, mixed> $type
     */
    public static function option(array $type, mixed $value): ?array
    {
        foreach ($type['options'] as $option) {
            if ($option['key'] === $value) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Passt der Wert zur Einstellungsart? $activeOnly: bei select nur aktive Auswahlwerte (neue Regeln, Vorgaben).
     *
     * @param array<string, mixed> $type
     */
    public static function validValue(array $type, mixed $value, bool $activeOnly = false): bool
    {
        return match ($type['kind']) {
            'select' => \is_string($value) && ($option = self::option($type, $value)) !== null && (!$activeOnly || $option['active']),
            'number' => (\is_int($value) || \is_float($value)) && is_finite((float) $value),
            'bool' => \is_bool($value),
            'text' => \is_string($value) && trim($value) !== '' && mb_strlen($value) <= 255,
            default => false,
        };
    }

    /**
     * Lesbarer Wert, z. B. „WS+4C“, „1600 mm“, „ja“.
     *
     * @param array<string, mixed>|null $type
     */
    public static function valueLabel(?array $type, mixed $value, bool $german): string
    {
        if (\is_bool($value)) {
            return $value ? ($german ? 'ja' : 'yes') : ($german ? 'nein' : 'no');
        }
        if (\is_int($value) || \is_float($value)) {
            $number = (float) $value === floor((float) $value) && abs((float) $value) < 1e15 ? (string) (int) $value : rtrim(rtrim(number_format((float) $value, 3, $german ? ',' : '.', ''), '0'), ',.');

            return $type !== null && $type['unit'] !== null ? $number . ' ' . $type['unit'] : $number;
        }
        $text = \is_string($value) ? $value : (string) json_encode($value);
        if ($type !== null && $type['kind'] === 'select') {
            $option = self::option($type, $text);
            if ($option !== null) {
                return !$german && $option['nameEn'] !== null ? $option['nameEn'] : $option['name'];
            }
        }

        return $text;
    }

    /**
     * Ist die Fähigkeit gültig für die Einstellungsart? select → {values}, number → {min?, max?}, bool → {supported}.
     *
     * @param array<string, mixed> $type
     */
    public static function validCapability(array $type, mixed $capability): bool
    {
        if (!\is_array($capability) || $capability === [] || array_is_list($capability)) {
            return false;
        }

        return match ($type['kind']) {
            'select' => array_keys($capability) === ['values'] && \is_array($capability['values']) && $capability['values'] !== []
                && array_is_list($capability['values']) && \count(array_unique($capability['values'], \SORT_REGULAR)) === \count($capability['values'])
                && array_filter($capability['values'], static fn ($v) => !\is_string($v) || self::option($type, $v) === null) === [],
            'number' => array_diff(array_keys($capability), ['min', 'max']) === []
                && array_filter($capability, static fn ($v) => !\is_int($v) && !\is_float($v)) === []
                && (!isset($capability['min'], $capability['max']) || $capability['min'] <= $capability['max']),
            'bool' => array_keys($capability) === ['supported'] && \is_bool($capability['supported']),
            default => false,
        };
    }

    /**
     * Kann eine Station mit dieser Fähigkeit den Wert? (Maschinenwahl §5)
     *
     * @param array<string, mixed>|null $type
     */
    public static function capable(?array $type, mixed $capability, mixed $value): bool
    {
        if (!\is_array($capability)) {
            return false;
        }
        if (isset($capability['values']) && \is_array($capability['values'])) {
            return \in_array($value, $capability['values'], true);
        }
        if (\array_key_exists('supported', $capability)) {
            return $value !== true || $capability['supported'] === true;
        }
        if (isset($capability['min']) || isset($capability['max'])) {
            if (!\is_int($value) && !\is_float($value)) {
                return false;
            }

            return (!isset($capability['min']) || $value >= $capability['min']) && (!isset($capability['max']) || $value <= $capability['max']);
        }

        return false;
    }
}
