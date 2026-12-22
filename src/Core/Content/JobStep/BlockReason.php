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
    /** 0.6: lief, als der Job abgebrochen wurde (nur Opus, nicht freizugeben) */
    public const JOB_CANCELLED = 'job_cancelled';
    /** 0.11: Abweichung in der Prüfliste (intern zu lösen, Vorschlag zum Umleiten) */
    public const CHECK_FAILED = 'check_failed';
    /** 0.14: Ersatz-Job ohne freigegebene Druckdaten (nur Opus; gibt sich bei proba.artwork.released selbst frei) */
    public const DATA_MISSING = 'data_missing';
    /** 0.18: Position in Ordo angehalten (ordo.position.state_changed to on_hold); gibt nur Ordo frei */
    public const ORDO_HOLD = 'ordo_hold';

    /**
     * 0.6: muss der Kunde etwas tun? Festlegung je Code (events.schema.json#/$defs/customerActionByReason).
     * Gilt für opus.step.blocked und opus.step.problem_reported; opus.step.unblocked trägt immer false.
     */
    public const CUSTOMER_ACTION = [
        self::DATA_ERROR => true,
        self::EXCHANGE => true,
        self::MATERIAL_MISSING => false,
        self::MISPRINT => false,
        self::MACHINE_DEFECT => false,
        self::OTHER => false,
        self::JOB_CANCELLED => false,
        self::CHECK_FAILED => false,
        self::DATA_MISSING => false,
        self::ORDO_HOLD => false,
    ];

    /** von Hand meldbar */
    public const MANUAL = [self::DATA_ERROR, self::MATERIAL_MISSING, self::MISPRINT, self::MACHINE_DEFECT, self::OTHER, self::CHECK_FAILED];

    private const LABELS = [
        self::DATA_ERROR => ['Datenfehler', 'Data error'],
        self::MATERIAL_MISSING => ['Material fehlt', 'Material missing'],
        self::MISPRINT => ['Fehldruck', 'Misprint'],
        self::MACHINE_DEFECT => ['Maschine defekt', 'Machine defect'],
        self::OTHER => ['Sonstiges', 'Other'],
        self::EXCHANGE => ['Datentausch', 'Artwork exchange'],
        self::JOB_CANCELLED => ['Arbeitsauftrag abgebrochen', 'Work order cancelled'],
        self::CHECK_FAILED => ['Prüfung', 'Check'],
        self::DATA_MISSING => ['Keine freigegebenen Druckdaten', 'No released artwork'],
        self::ORDO_HOLD => ['In Ordo angehalten', 'On hold in Ordo'],
    ];

    private function __construct()
    {
    }

    public static function customerActionRequired(?string $code): bool
    {
        return $code !== null && (self::CUSTOMER_ACTION[$code] ?? false);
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
