<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Station;

/**
 * Feste technische Schlüssel (Feld code) für Stationen, an denen Opus selbst etwas tut.
 * Name, Kürzel und Reihenfolge bleiben frei pflegbar.
 */
final class StationCode
{
    /** Datenprüfung: wird bei der Übergabe aus Proba automatisch erledigt (INTEGRATION, Q32) */
    public const DATA_CHECK = 'data_check';
    /** 0.12: Versand – Sammelversand je Sendungsgruppe, „Versand fertig“ meldet an Vectura */
    public const SHIPPING = 'shipping';

    private function __construct()
    {
    }
}
