<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

/**
 * 0.15: Druckangaben aus Mensura (ldMensura.print, sw6-mensura/docs/INTEGRATION.md §1) – Werte prüfen, Text und
 * Vokabular aus denselben Bausteinen (README 0.15 „Wortlaut“). Eine Quelle für Akte, Liste, Laufzettel,
 * Regel-Zusammenfassung und vocabulary.print.
 *
 * Werte wörtlich aus Mensura, keine eigenen. Unbekannte Werte gelten wie null. Fehlt print oder hat kein Feld einen
 * Wert, ist das Ergebnis null – dann bleibt alles wie vor 0.15.
 */
final class PrintSpec
{
    public const FIELDS = [
        'sides' => [1, 2],
        'white' => ['none', 'partial', 'full'],
        'whiteOrder' => ['under', 'over', 'only'],
    ];

    private const TEXT = [
        'de' => [
            'field' => ['sides' => 'Bedruckte Seiten', 'white' => 'Weißdruck', 'whiteOrder' => 'Lage des Weiß'],
            'vocabulary' => [
                'sides' => [1 => 'einseitig', 2 => 'beidseitig'],
                'white' => ['none' => 'kein Weiß', 'partial' => 'partiell', 'full' => 'vollflächig'],
                'whiteOrder' => ['under' => 'unter den Farben', 'over' => 'über den Farben (Konterdruck, Day & Night)', 'only' => 'nur Weiß ohne 4C'],
            ],
            'white' => ['none' => 'ohne Weiß', 'partial' => 'Weiß partiell', 'full' => 'Weiß vollflächig'],
            'only' => 'nur Weiß',
        ],
        'en' => [
            'field' => ['sides' => 'Printed sides', 'white' => 'White ink', 'whiteOrder' => 'White position'],
            'vocabulary' => [
                'sides' => [1 => 'single-sided', 2 => 'double-sided'],
                'white' => ['none' => 'none', 'partial' => 'partial', 'full' => 'full'],
                'whiteOrder' => ['under' => 'under the colours', 'over' => 'over the colours (reverse print, day & night)', 'only' => 'white only, no CMYK'],
            ],
            'white' => ['none' => 'no white', 'partial' => 'partial white', 'full' => 'full white'],
            'only' => 'white only',
        ],
    ];

    private function __construct()
    {
    }

    /**
     * Payload bzw. Schnappschuss → {sides, white, whiteOrder} mit geprüften Werten, sonst null.
     *
     * @return array{sides: ?int, white: ?string, whiteOrder: ?string}|null
     */
    public static function normalize(mixed $print): ?array
    {
        if (!\is_array($print)) {
            return null;
        }
        $sides = $print['sides'] ?? null;
        $spec = [
            'sides' => \is_int($sides) && \in_array($sides, self::FIELDS['sides'], true) ? $sides : null,
            'white' => self::known('white', $print['white'] ?? null),
            'whiteOrder' => self::known('whiteOrder', $print['whiteOrder'] ?? null),
        ];

        return $spec === ['sides' => null, 'white' => null, 'whiteOrder' => null] ? null : $spec;
    }

    /**
     * Aus dem Schnappschuss am Job (configuration.print ab 0.15, sonst der gespeicherte Mensura-Payload).
     *
     * @param array<string, mixed>|null $configuration
     *
     * @return array{sides: ?int, white: ?string, whiteOrder: ?string}|null
     */
    public static function fromConfiguration(?array $configuration): ?array
    {
        if ($configuration === null) {
            return null;
        }

        return \array_key_exists('print', $configuration)
            ? self::normalize($configuration['print'])
            : self::normalize(\is_array($configuration['mensura'] ?? null) ? ($configuration['mensura']['print'] ?? null) : null);
    }

    /**
     * Text, z. B. „beidseitig · Weiß partiell unter den Farben“; null ohne Angabe.
     *
     * @param array{sides: ?int, white: ?string, whiteOrder: ?string}|null $spec
     */
    public static function label(?array $spec, bool $german = true): ?string
    {
        if ($spec === null) {
            return null;
        }
        $t = self::TEXT[$german ? 'de' : 'en'];
        $parts = [];
        if ($spec['sides'] !== null) {
            $parts[] = $t['vocabulary']['sides'][$spec['sides']];
        }
        if ($spec['whiteOrder'] === 'only' && $spec['white'] !== 'none') {
            $parts[] = $t['only'];
        } elseif ($spec['white'] !== null) {
            $white = $t['white'][$spec['white']];
            if ($spec['white'] !== 'none' && \in_array($spec['whiteOrder'], ['under', 'over'], true)) {
                $white .= ' ' . $t['vocabulary']['whiteOrder'][$spec['whiteOrder']];
            }
            $parts[] = $white;
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * vocabulary.print (routingConditionsResponse): feste Liste, immer vollständig.
     *
     * @return list<array{field: string, label: string, values: list<array{key: int|string, label: string}>}>
     */
    public static function vocabulary(bool $german = true): array
    {
        $t = self::TEXT[$german ? 'de' : 'en'];
        $list = [];
        foreach (self::FIELDS as $field => $values) {
            $list[] = [
                'field' => $field,
                'label' => $t['field'][$field],
                'values' => array_map(static fn (int|string $v) => ['key' => $v, 'label' => $t['vocabulary'][$field][$v]], $values),
            ];
        }

        return $list;
    }

    public static function fieldLabel(string $field, bool $german = true): string
    {
        return self::TEXT[$german ? 'de' : 'en']['field'][$field] ?? $field;
    }

    public static function valueLabel(string $field, mixed $value, bool $german = true): string
    {
        return self::TEXT[$german ? 'de' : 'en']['vocabulary'][$field][$value] ?? (string) $value;
    }

    private static function known(string $field, mixed $value): ?string
    {
        return \is_string($value) && \in_array($value, self::FIELDS[$field], true) ? $value : null;
    }
}
