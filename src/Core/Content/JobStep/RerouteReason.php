<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

/**
 * 0.8: Grund des Umleitens (admin-job.schema.json#/$defs/rerouteReasonCode). Lesbarer Text in der Sprache dessen,
 * der umleitet: „<Grund>“ bzw. „<Grund>: <Hinweis>“, z. B. „Neu drucken: Laminat wellt“.
 */
final class RerouteReason
{
    public const REPRINT = 'reprint';
    public const DATA_ERROR = 'data_error';
    public const OTHER_MACHINE = 'other_machine';
    public const PACKING_ERROR = 'packing_error';
    /** Hinweis Pflicht */
    public const OTHER = 'other';

    public const ALL = [self::REPRINT, self::DATA_ERROR, self::OTHER_MACHINE, self::PACKING_ERROR, self::OTHER];

    private const LABELS = [
        self::REPRINT => ['Neu drucken', 'Reprint'],
        self::DATA_ERROR => ['Daten fehlerhaft', 'Data error'],
        self::OTHER_MACHINE => ['Maschine passt nicht oder fällt aus', 'Machine not suitable or out of order'],
        self::PACKING_ERROR => ['Fehler beim Verpacken', 'Packing error'],
        self::OTHER => ['Sonstiges', 'Other'],
    ];

    /** Ohne Grund verschoben: der Text sagt nur, dass verschoben wurde. */
    private const PLAIN = ['Verschoben', 'Moved', 'in Ordo verschoben', 'moved in Ordo'];

    private function __construct()
    {
    }

    public static function label(string $code, bool $german): string
    {
        return self::LABELS[$code][$german ? 0 : 1] ?? $code;
    }

    /** Bei „Sonstiges“ zählt nur der Hinweis: Der Code sagt nichts, was nicht im Hinweis steht. */
    public static function text(string $code, ?string $note, bool $german): string
    {
        if ($code === self::OTHER && $note !== null && $note !== '') {
            return $note;
        }

        return $note === null || $note === '' ? self::label($code, $german) : self::label($code, $german) . ': ' . $note;
    }

    /** „Verschoben an Mimaki A“ bzw. mit Grund „Verschoben an Mimaki A: Maschine belegt“; ohne Grund kein Anhang. */
    public static function append(string $text, ?string $reason): string
    {
        return $reason === null || $reason === '' || \in_array($reason, self::PLAIN, true) ? $text : $text . ': ' . $reason;
    }
}
