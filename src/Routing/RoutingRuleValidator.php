<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Prüft Bedingungen und Aktionen einer Routing-Regel vor dem Speichern (für die Pflege im Arbeitsplatz).
 *
 * conditions: null | {type: all|any, conditions: [Knoten …]}; Knoten = Gruppe oder Bedingung eines registrierten Typs
 *             (calculation, material, option, format, quantity, express, eigene per Tag opus.routing_condition)
 * actions:    nicht leere Liste, siehe RoutingEngine
 */
class RoutingRuleValidator
{
    public const ACTIONS = ['addStation', 'removeStation', 'replaceStation', 'setNote', 'setPriority'];
    private const MAX_DEPTH = 5;

    public function __construct(
        private readonly RoutingEngine $engine,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<array{path: string, message: string}> leer = gültig
     */
    public function validate(mixed $conditions, mixed $actions): array
    {
        $errors = [];
        if ($conditions !== null && $conditions !== []) {
            $this->node($conditions, 'conditions', 0, $errors);
        }

        if (!\is_array($actions) || $actions === [] || !array_is_list($actions)) {
            $errors[] = ['path' => 'actions', 'message' => 'Mindestens eine Aktion angeben'];

            return $errors;
        }
        $known = $this->stationIds();
        foreach ($actions as $i => $action) {
            $path = 'actions/' . $i;
            if (!\is_array($action) || !\in_array($action['type'] ?? null, self::ACTIONS, true)) {
                $errors[] = ['path' => $path . '/type', 'message' => 'Unbekannte Aktion (erlaubt: ' . implode(', ', self::ACTIONS) . ')'];
                continue;
            }
            $type = $action['type'];
            if ($type !== 'setPriority') {
                $this->station($action['stationId'] ?? null, $path . '/stationId', $known, $errors);
            }
            if ($type === 'replaceStation') {
                $this->station($action['withStationId'] ?? null, $path . '/withStationId', $known, $errors);
            }
            if ($type === 'setNote' && (!\is_string($action['note'] ?? null) || trim($action['note']) === '')) {
                $errors[] = ['path' => $path . '/note', 'message' => 'Hinweis fehlt'];
            }
            if (isset($action['note']) && (!\is_string($action['note']) || mb_strlen($action['note']) > 500)) {
                $errors[] = ['path' => $path . '/note', 'message' => 'Hinweis: Text bis 500 Zeichen'];
            }
            if ($type === 'setPriority' && !\is_int($action['value'] ?? null)) {
                $errors[] = ['path' => $path . '/value', 'message' => 'Priorität muss eine ganze Zahl sein'];
            }
        }

        return $errors;
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     */
    private function node(mixed $node, string $path, int $depth, array &$errors): void
    {
        if (!\is_array($node)) {
            $errors[] = ['path' => $path, 'message' => 'Bedingung muss ein Objekt sein'];

            return;
        }
        $type = $node['type'] ?? null;
        if ($type === 'all' || $type === 'any') {
            if ($depth >= self::MAX_DEPTH) {
                $errors[] = ['path' => $path, 'message' => 'Zu tief verschachtelt (höchstens ' . self::MAX_DEPTH . ' Ebenen)'];

                return;
            }
            $children = $node['conditions'] ?? null;
            if (!\is_array($children) || !array_is_list($children)) {
                $errors[] = ['path' => $path . '/conditions', 'message' => 'Liste von Bedingungen erwartet'];

                return;
            }
            foreach ($children as $i => $child) {
                $this->node($child, $path . '/conditions/' . $i, $depth + 1, $errors);
            }

            return;
        }
        $condition = \is_string($type) ? $this->engine->condition($type) : null;
        if ($condition === null) {
            $errors[] = ['path' => $path . '/type', 'message' => 'Unbekannter Bedingungstyp (erlaubt: all, any, ' . implode(', ', $this->engine->conditionTypes()) . ')'];

            return;
        }
        foreach ($condition->validate($node) as $message) {
            $errors[] = ['path' => $path, 'message' => $message];
        }
    }

    /**
     * @param array<string, true>                        $known
     * @param list<array{path: string, message: string}> $errors
     */
    private function station(mixed $id, string $path, array $known, array &$errors): void
    {
        if (!\is_string($id) || !Uuid::isValid($id)) {
            $errors[] = ['path' => $path, 'message' => 'Station fehlt'];
        } elseif (!isset($known[strtolower($id)])) {
            $errors[] = ['path' => $path, 'message' => 'Station unbekannt'];
        }
    }

    /**
     * @return array<string, true>
     */
    private function stationIds(): array
    {
        return array_fill_keys($this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_station'), true);
    }
}
