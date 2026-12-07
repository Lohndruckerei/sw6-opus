<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\PrintSpec;
use Shopware\Core\Framework\Context;

/**
 * Bedingungstypen mit Anzeige und Auswahlhilfe für die Pflege der Regeln
 * (Admin-API 0.2: admin-routing.schema.json#/$defs/routingConditionsResponse).
 *
 * vocabulary (Kern 0.10.1, ab 0.12.2 über Mensuras VocabularyProvider, siehe MensuraVocabulary): aus Mensura, wenn der
 * Dienst da ist (source mensura) – technischer Name und Name in der Sprache des Benutzers, ohne Preise und ohne
 * Fremdschlüssel; dazu die Schlüssel aus den Konfigurationen vorhandener Jobs (alte Werte). Ohne Dienst oder bei einem
 * Fehler nur die Jobs (source jobs, läuft ohne Mensura; Punkt 5), ohne beides none.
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
        // 0.15: Druckangaben aus Mensura (PrintSpec), Hilfetext vom Arbeitsplatz (F4)
        'print' => ['kind' => 'printKeys', 'operators' => ['in', 'notIn'], 'dimensions' => [], 'unit' => null,
            'de' => ['Druck', 'Wie gedruckt wird (Angaben aus dem Konfigurator), z. B. Weißdruck partiell oder beidseitig. Ohne Angabe aus dem Konfigurator trifft die Bedingung nie zu, z. B. bei älteren Bestellungen.'],
            'en' => ['Print', 'How it is printed (details from the configurator), e.g. partial white or double-sided. Without details from the configurator the condition never applies, e.g. for older orders.']],
    ];

    public function __construct(
        private readonly RoutingEngine $engine,
        private readonly ActorResolver $actorResolver,
        private readonly Connection $connection,
        private readonly MensuraVocabulary $mensuraVocabulary,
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
        $result = $this->vocabularyWithSource($german);

        // 0.15: vocabulary.print – feste Liste, unabhängig von source
        return ['types' => $types, 'vocabulary' => $result['vocabulary'] + ['print' => PrintSpec::vocabulary($german)], 'source' => $result['source']];
    }

    /**
     * @return array{calculation: list<array{key: string, label: string}>, material: list<array{key: string, label: string}>, options: list<array{group: string, label: string, values: list<array{key: string, label: string}>}>}
     */
    public function vocabulary(bool $german = true): array
    {
        return $this->vocabularyWithSource($german)['vocabulary'];
    }

    /**
     * Mensura zuerst (Name in der Sprache des Benutzers), dann ergänzend die Schlüssel aus den Jobs.
     *
     * @return array{vocabulary: array<string, mixed>, source: string}
     */
    public function vocabularyWithSource(bool $german = true): array
    {
        $calc = [];
        $material = [];
        $groups = [];
        $mensura = $this->mensuraVocabulary->read($german);
        if ($mensura !== null) {
            [$calc, $material, $groups] = $mensura;
        }
        $fromMensura = $calc !== [] || $material !== [] || $groups !== [];
        $this->fromJobs($calc, $material, $groups);
        $empty = $calc === [] && $material === [] && $groups === [];

        return ['vocabulary' => self::lists($calc, $material, $groups), 'source' => $fromMensura ? 'mensura' : ($empty ? 'none' : 'jobs')];
    }

    /**
     * Schlüssel aus den Konfigurationen der neuesten Jobs ergänzen (vorhandene Einträge bleiben, z. B. Namen aus Mensura).
     *
     * @param array<string, string> $calc
     * @param array<string, string> $material
     * @param array<string, array{label: string, values: array<string, string>}> $groups
     */
    private function fromJobs(array &$calc, array &$material, array &$groups): void
    {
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
    }

    /**
     * @param array<string, string> $calc
     * @param array<string, string> $material
     * @param array<string, array{label: string, values: array<string, string>}> $groups
     *
     * @return array{calculation: list<array{key: string, label: string}>, material: list<array{key: string, label: string}>, options: list<array{group: string, label: string, values: list<array{key: string, label: string}>}>}
     */
    private static function lists(array $calc, array $material, array $groups): array
    {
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
