<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Service\ActorResolver;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;

/**
 * Bedingungstypen mit Anzeige und Auswahlhilfe für die Pflege der Regeln
 * (Admin-API 0.2: admin-routing.schema.json#/$defs/routingConditionsResponse).
 *
 * vocabulary (Kern 0.10.1): aus Mensura, wenn das Plugin aktiv ist (source mensura) – nur lesend technischer Name und
 * Name in der Sprache des Benutzers aus den Mensura-Tabellen, ohne Preise und ohne Fremdschlüssel; dazu die Schlüssel aus
 * den Konfigurationen vorhandener Jobs (alte Werte). Fehlen die Tabellen oder schlägt die Abfrage fehl, nur die Jobs
 * (source jobs, läuft ohne Mensura; Punkt 5), ohne beides none.
 * Eigene Bedingungstypen (Tag opus.routing_condition) erscheinen als kind custom.
 */
class RoutingConditionCatalog
{
    private const JOBS_SCANNED = 2000;

    /** Präfix der Mensura-Tabellen (nur lesend; im Shop-Test umgestellt, um fehlende Tabellen zu simulieren) */
    private string $mensuraTables = 'ld_mensura_';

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
        $result = $this->vocabularyWithSource($german);

        return ['types' => $types, 'vocabulary' => $result['vocabulary'], 'source' => $result['source']];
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
        $mensura = $this->mensura($german);
        if ($mensura !== null) {
            [$calc, $material, $groups] = $mensura;
        }
        $fromMensura = $calc !== [] || $material !== [] || $groups !== [];
        $this->fromJobs($calc, $material, $groups);
        $empty = $calc === [] && $material === [] && $groups === [];

        return ['vocabulary' => self::lists($calc, $material, $groups), 'source' => $fromMensura ? 'mensura' : ($empty ? 'none' : 'jobs')];
    }

    /**
     * Nur lesend aus den Mensura-Tabellen; null, wenn Mensura nicht aktiv ist, Tabellen fehlen oder die Abfrage scheitert.
     *
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{label: string, values: array<string, string>}>}|null
     */
    private function mensura(bool $german): ?array
    {
        try {
            if ((int) $this->connection->fetchOne("SELECT active FROM plugin WHERE name = 'LdMensura'") !== 1) {
                return null;
            }
            $t = $this->mensuraTables;
            $system = (string) hex2bin(Defaults::LANGUAGE_SYSTEM);
            $lang = $this->connection->fetchOne(
                'SELECT l.id FROM language l JOIN locale lo ON lo.id = l.locale_id WHERE lo.code = ? LIMIT 1',
                [$german ? 'de-DE' : 'en-GB'],
            );
            $params = ['lang' => \is_string($lang) ? $lang : $system, 'sys' => $system];
            $name = static fn (string $a) => "COALESCE(NULLIF(TRIM({$a}u.name), ''), NULLIF(TRIM({$a}s.name), ''), {$a}.technical_name)";
            $join = static fn (string $table, string $a) => " LEFT JOIN `{$t}{$table}_translation` {$a}u ON {$a}u.`{$t}{$table}_id` = {$a}.id AND {$a}u.language_id = :lang"
                . " LEFT JOIN `{$t}{$table}_translation` {$a}s ON {$a}s.`{$t}{$table}_id` = {$a}.id AND {$a}s.language_id = :sys";

            $calc = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT technical_name AS k, COALESCE(NULLIF(TRIM(name), ''), technical_name) AS label FROM `{$t}calculation` WHERE active = 1 OR active IS NULL"
            ) as $row) {
                $calc[(string) $row['k']] ??= (string) $row['label'];
            }
            $material = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT m.technical_name AS k, {$name('m')} AS label FROM `{$t}material` m" . $join('material', 'm') . ' WHERE m.active = 1 OR m.active IS NULL',
                $params,
            ) as $row) {
                $material[(string) $row['k']] ??= (string) $row['label'];
            }
            $groups = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT g.technical_name AS g, {$name('g')} AS glabel, v.technical_name AS k, {$name('v')} AS label FROM `{$t}option_value` v JOIN `{$t}option_group` g ON g.id = v.option_group_id"
                . $join('option_group', 'g') . $join('option_value', 'v') . ' ORDER BY g.position, v.position',
                $params,
            ) as $row) {
                $g = (string) $row['g'];
                $groups[$g]['label'] ??= (string) $row['glabel'];
                $groups[$g]['values'][(string) $row['k']] ??= (string) $row['label'];
            }

            return [$calc, $material, $groups];
        } catch (\Throwable) {
            return null;
        }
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
