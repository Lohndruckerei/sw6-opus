<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Service\ActorResolver;
use Shopware\Core\Framework\Context;

/**
 * Bedingungstypen mit Anzeige und Auswahlhilfe für die Pflege der Regeln
 * (Admin-API 0.2: admin-routing.schema.json#/$defs/routingConditionsResponse).
 *
 * vocabulary kommt aus den Konfigurationen vorhandener Jobs (source jobs, läuft ohne Mensura; Punkt 5).
 * Eigene Bedingungstypen (Tag opus.routing_condition) erscheinen als kind custom.
 */
class RoutingConditionCatalog
{
    private const JOBS_SCANNED = 2000;

    private const TYPES = [
        'calculation' => ['kind' => 'keys', 'operators' => ['in', 'notIn'], 'dimensions' => [], 'unit' => null,
            'de' => ['Kalkulation', 'Welche Produktart, z. B. Folie oder Platte.'], 'en' => ['Calculation', 'Which product type, e.g. foil or board.']],
        'material' => ['kind' => 'keys', 'operators' => ['in', 'notIn'], 'dimensions' => [], 'unit' => null,
            'de' => ['Material', 'Welches Material, z. B. Folie monomer weiß.'], 'en' => ['Material', 'Which material, e.g. monomeric white foil.']],
        'option' => ['kind' => 'optionKeys', 'operators' => ['in', 'notIn'], 'dimensions' => [], 'unit' => null,
            'de' => ['Option', 'Eine Auswahl im Konfigurator, z. B. Laminat = glänzend.'], 'en' => ['Option', 'A choice in the configurator, e.g. laminate = gloss.']],
        'format' => ['kind' => 'number', 'operators' => ['gt', 'gte', 'lt', 'lte', 'eq'], 'dimensions' => ['width', 'height', 'longSide', 'shortSide', 'area'], 'unit' => 'mm',
            'de' => ['Format', 'Maß eines Stücks, z. B. lange Seite ab 1500 mm oder Fläche über 1 m².'], 'en' => ['Format', 'Size of one piece, e.g. long side from 1500 mm or area above 1 m².']],
        'quantity' => ['kind' => 'number', 'operators' => ['gt', 'gte', 'lt', 'lte', 'eq'], 'dimensions' => [], 'unit' => 'Stück',
            'de' => ['Menge', 'Bestellte Stückzahl der Position, z. B. mehr als 100.'], 'en' => ['Quantity', 'Ordered quantity of the item, e.g. more than 100.']],
        'express' => ['kind' => 'boolean', 'operators' => [], 'dimensions' => [], 'unit' => null,
            'de' => ['Express', 'Ob die Position als Express bestellt wurde.'], 'en' => ['Express', 'Whether the item was ordered as express.']],
    ];

    public function __construct(
        private readonly RoutingEngine $engine,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array{types: list<array<string, mixed>>, vocabulary: array<string, mixed>, source: string}
     */
    public function conditions(Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $types = [];
        foreach ($this->engine->conditionTypes() as $type) {
            $meta = self::TYPES[$type] ?? null;
            if ($meta === null) {
                $types[] = ['type' => $type, 'label' => $type, 'help' => null, 'kind' => 'custom', 'operators' => [], 'dimensions' => [], 'unit' => null, 'fields' => []];
                continue;
            }
            [$label, $help] = $meta[$german ? 'de' : 'en'];
            $unit = $meta['unit'] === 'Stück' && !$german ? 'pcs' : $meta['unit'];
            $types[] = ['type' => $type, 'label' => $label, 'help' => $help, 'kind' => $meta['kind'], 'operators' => $meta['operators'], 'dimensions' => $meta['dimensions'], 'unit' => $unit];
        }
        $vocabulary = $this->vocabulary();
        $empty = $vocabulary['calculation'] === [] && $vocabulary['material'] === [] && $vocabulary['options'] === [];

        return ['types' => $types, 'vocabulary' => $vocabulary, 'source' => $empty ? 'none' : 'jobs'];
    }

    /**
     * Bekannte Schlüssel mit Anzeige aus den Konfigurationen der neuesten Jobs.
     *
     * @return array{calculation: list<array{key: string, label: string}>, material: list<array{key: string, label: string}>, options: list<array{group: string, label: string, values: list<array{key: string, label: string}>}>}
     */
    public function vocabulary(): array
    {
        $calc = [];
        $material = [];
        $groups = [];
        foreach ($this->connection->fetchFirstColumn(
            'SELECT configuration FROM ld_opus_job WHERE configuration IS NOT NULL ORDER BY created_at DESC LIMIT ' . self::JOBS_SCANNED
        ) as $json) {
            $config = \is_string($json) ? json_decode($json, true) : null;
            if (!\is_array($config)) {
                continue;
            }
            foreach (['calculation' => &$calc, 'material' => &$material] as $field => &$list) {
                $entry = $config[$field] ?? null;
                if (\is_array($entry) && \is_string($entry['key'] ?? null) && $entry['key'] !== '') {
                    $list[$entry['key']] ??= (string) ($entry['label'] ?? $entry['key']);
                }
            }
            unset($list);
            foreach ($config['options'] ?? [] as $option) {
                if (!\is_array($option) || !\is_string($option['group'] ?? null) || !isset($option['value']) || $option['group'] === '' || (string) $option['value'] === '') {
                    continue;
                }
                $g = $option['group'];
                $groups[$g]['label'] ??= (string) ($option['groupLabel'] ?? $g);
                $groups[$g]['values'][(string) $option['value']] ??= (string) ($option['valueLabel'] ?? $option['value']);
            }
        }
        $list = static function (array $map): array {
            asort($map, \SORT_NATURAL | \SORT_FLAG_CASE);

            return array_map(static fn ($k, $v) => ['key' => (string) $k, 'label' => $v], array_keys($map), $map);
        };
        uasort($groups, static fn ($a, $b) => strnatcasecmp($a['label'], $b['label']));

        return [
            'calculation' => $list($calc),
            'material' => $list($material),
            'options' => array_map(static fn ($g, $data) => ['group' => (string) $g, 'label' => $data['label'], 'values' => $list($data['values'])], array_keys($groups), $groups),
        ];
    }
}
