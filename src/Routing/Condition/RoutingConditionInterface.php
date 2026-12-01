<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing\Condition;

use Lohndruckerei\Opus\Routing\RoutingInput;

/**
 * Bedingungstyp einer Routing-Regel. Neue Typen: Klasse anlegen und mit dem Tag `opus.routing_condition`
 * registrieren (KONZEPT 2, „Erweiterbar“). Gruppen (all/any) wertet die Engine selbst aus.
 * Anzeige und Hilfe für die Pflege liefert RoutingConditionCatalog; eigene Typen erscheinen dort als kind „custom“.
 */
interface RoutingConditionInterface
{
    /** Wert von condition.type, z. B. „option“ */
    public function type(): string;

    /**
     * @param array<string, mixed> $condition
     */
    public function matches(array $condition, RoutingInput $input): bool;

    /**
     * Prüft die Form beim Speichern einer Regel.
     *
     * @param array<string, mixed> $condition
     *
     * @return list<array{field: string, message: string}> Fehler (leer = gültig); field relativ zur Bedingung, '' = ganze Bedingung
     */
    public function validate(array $condition, bool $german = true): array;
}
