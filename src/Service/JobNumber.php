<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

/**
 * Vertrag 0.14 (README „Jobnummer“): `[ART[n]_]<Best.-Nr.> - <Pos.>`.
 *
 * - Grundnummer „<Best.-Nr.> - <Pos.>“ (Leerzeichen-Bindestrich-Leerzeichen), Pos. = order_line_item.position.
 * - Art (kind) 2–6 Großbuchstaben, Zähler (counter) ab 2 im Präfix: ND_, ND2_, REKLA3_.
 * - Die Datenversion ist nicht Teil der Nummer.
 */
final class JobNumber
{
    /** Präfix-Muster für alle Plugins (admin-job-kind.schema.json jobKindsResponse.pattern) */
    public const PREFIX_PATTERN = '^([A-Z]{2,6})([2-9]|[1-9][0-9]+)?_';
    public const KIND_PATTERN = '/^[A-Z]{2,6}$/';
    public const ND = 'ND';
    public const REKLA = 'REKLA';

    private function __construct()
    {
    }

    public static function base(string $orderNumber, int $position): string
    {
        return $orderNumber . ' - ' . max(1, $position);
    }

    public static function format(?string $kind, ?int $counter, string $base): string
    {
        return ($kind !== null ? $kind . ($counter !== null && $counter >= 2 ? $counter : '') . '_' : '') . $base;
    }

    /**
     * Nummer zerlegen (nur für Eingänge wie Ordos reference, nie für eigene Jobs).
     *
     * @return array{kind: ?string, counter: ?int, base: string}|null null = passt nicht zum Muster
     */
    public static function parse(string $number): ?array
    {
        if (preg_match('/' . self::PREFIX_PATTERN . '(.+ - [0-9]+)$/', $number, $m) === 1) {
            return ['kind' => $m[1], 'counter' => $m[2] !== '' ? (int) $m[2] : null, 'base' => $m[3]];
        }
        if (preg_match('/^(\S.* - [0-9]+)$/', $number, $m) === 1 && preg_match('/' . self::PREFIX_PATTERN . '/', $number) !== 1) {
            return ['kind' => null, 'counter' => null, 'base' => $m[1]];
        }

        return null;
    }

    /**
     * Suchbegriff → Bestellnummer und Position (README 0.14 „Suche“): Präfix nach dem Muster bis „_“ weg,
     * „-Version“ und „_Datei“ nur ohne Leerzeichen davor weg; „270001 - 1“ und „270001-1“ gleich.
     *
     * @return array{orderNumber: string, position: int}|null null = keine Grundnummer erkennbar
     */
    public static function searchBase(string $term): ?array
    {
        $term = trim($term);
        $term = (string) preg_replace('/' . self::PREFIX_PATTERN . '/', '', $term);
        // „<Best.-Nr.> - <Pos.>“ mit Leerzeichen, danach optional „-Version“ und „_Datei“ ohne Leerzeichen
        if (preg_match('/^(\S+?)\s+-\s+([0-9]+)(?:-[0-9]+)?(?:_\S*)?$/', $term, $m) === 1) {
            return ['orderNumber' => $m[1], 'position' => (int) $m[2]];
        }
        // ohne Leerzeichen: „270001-1“, „270001-1-3“, „270001-1-3_a“ (alte Schreibweise und Proba-Dateinamen)
        if (preg_match('/^([^\s_]+?)-([0-9]+)(?:-[0-9]+)?(?:_\S*)?$/', $term, $m) === 1) {
            return ['orderNumber' => $m[1], 'position' => (int) $m[2]];
        }

        return null;
    }

    /**
     * Felder für Ereignisse, Stand je Position und Kurzform (0.14), aus der Datenbankzeile bzw. dem Entity.
     *
     * @return array{baseNumber: ?string, kind: ?string, counter: ?int, complaintId: ?string}
     */
    public static function fields(?string $baseNumber, ?string $kind, ?int $counter, ?string $complaintId): array
    {
        return [
            'baseNumber' => $baseNumber,
            'kind' => $kind,
            'counter' => $counter,
            'complaintId' => $complaintId !== null && $complaintId !== '' ? strtolower($complaintId) : null,
        ];
    }
}
