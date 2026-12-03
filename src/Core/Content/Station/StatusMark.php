<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Station;

/**
 * Vertrag 0.6: Stand, den eine Station bei „Start“ bzw. „Fertig“ an Ordo meldet (admin-station.schema.json#/$defs/statusMark).
 * key = Schlüssel für Ordos Statuskatalog, label = Anzeigetext, falls Ordo ihn nicht kennt. Opus wertet beides nicht aus.
 */
final class StatusMark
{
    public const KEY_PATTERN = '/^[a-z0-9][a-z0-9_.-]{0,63}$/';
    public const LABEL_LENGTH = 255;

    private function __construct()
    {
    }

    /**
     * Gültiger Wert aus Body oder Datenbank, sonst null (auch bei kaputten Werten).
     *
     * @return array{key: string, label: string}|null
     */
    public static function normalize(mixed $value): ?array
    {
        if (\is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!\is_array($value) || !\is_string($value['key'] ?? null) || !\is_string($value['label'] ?? null)) {
            return null;
        }
        $key = $value['key'];
        $label = trim($value['label']);
        if (!preg_match(self::KEY_PATTERN, $key) || $label === '' || mb_strlen($label) > self::LABEL_LENGTH) {
            return null;
        }

        return ['key' => $key, 'label' => $label];
    }

    /**
     * Prüft einen Wert aus dem Body: null ist erlaubt (kein Stand), sonst genau {key, label}.
     */
    public static function isValid(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (!\is_array($value) || \count($value) !== 2 || !\array_key_exists('key', $value) || !\array_key_exists('label', $value)) {
            return false;
        }

        return self::normalize($value) !== null;
    }
}
