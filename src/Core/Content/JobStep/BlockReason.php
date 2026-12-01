<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

/**
 * Grund des Anhaltens (Admin-API 0.3, blockReasonCode). exchange setzt nur der Datentausch mit Proba;
 * die übrigen kommen aus „Problem melden“. Lesbarer Text: label() in der Sprache dessen, der meldet.
 */
final class BlockReason
{
    public const DATA_ERROR = 'data_error';
    public const MATERIAL_MISSING = 'material_missing';
    public const MISPRINT = 'misprint';
    public const MACHINE_DEFECT = 'machine_defect';
    public const OTHER = 'other';
    public const EXCHANGE = 'exchange';

    /** von Hand meldbar */
    public const MANUAL = [self::DATA_ERROR, self::MATERIAL_MISSING, self::MISPRINT, self::MACHINE_DEFECT, self::OTHER];

    private const LABELS = [
        self::DATA_ERROR => ['Datenfehler', 'Data error'],
        self::MATERIAL_MISSING => ['Material fehlt', 'Material missing'],
        self::MISPRINT => ['Fehldruck', 'Misprint'],
        self::MACHINE_DEFECT => ['Maschine defekt', 'Machine defect'],
        self::OTHER => ['Sonstiges', 'Other'],
        self::EXCHANGE => ['Datentausch', 'Artwork exchange'],
    ];

    private function __construct()
    {
    }

    public static function label(string $code, bool $german): string
    {
        return self::LABELS[$code][$german ? 0 : 1] ?? $code;
    }

    /**
     * „<Grund>“ bzw. „<Grund>: <Hinweis>“ (Vertrag 0.3, Punkt 3)
     */
    public static function text(string $code, ?string $note, bool $german): string
    {
        return $note === null || $note === '' ? self::label($code, $german) : self::label($code, $german) . ': ' . $note;
    }
}
