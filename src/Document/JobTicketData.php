<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

use Lohndruckerei\Opus\Service\JobReader;

/**
 * Inhalt des Laufzettels für die Vorlage `@LdOpus/documents/job_ticket.html.twig` (Variable `ldOpus`).
 * Baut aus der Job-Akte (JobReader::format, Vertragsform) die Zeilen; nie Preise, EK oder Marge.
 * Texte in der Sprache der Bestellung (de, sonst en) unter `labels`.
 */
final class JobTicketData
{
    private const LABELS = [
        'de' => [
            'locale' => 'de-DE', 'changed_title' => 'GEÄNDERT', 'now' => 'gilt jetzt', 'ordered_value' => 'bestellt', 'changed_by' => 'geändert von', 'ordered_title' => 'Bestellt', 'ordered_help' => 'So war die Position bestellt. Produziert wird nach „Konfiguration“.', 'as_ordered' => 'wie bestellt', 'by_hand' => 'keine Angabe in der Bestellung', 'state' => 'Stand', 'revision' => 'Revision', 'preview' => 'Vorschau',
            'title' => 'Laufzettel', 'job' => 'Arbeitsauftrag', 'order' => 'Bestellung', 'order_date' => 'vom', 'customer' => 'Kunde',
            'position' => 'Position', 'quantity' => 'Menge', 'due' => 'Termin', 'express' => 'EXPRESS', 'priority' => 'Priorität',
            'configuration' => 'Konfiguration', 'material' => 'Material', 'format' => 'Format', 'motifs' => 'Motive',
            'route' => 'Route', 'station' => 'Station', 'note' => 'Hinweis', 'done' => 'erledigt', 'by' => 'von',
            'repeat' => 'Vorauftrag', 'repeat_line' => 'Wie %s (Arbeitsauftrag %s)', 'print' => 'Druck laut Bestellung',
            'repeat_not_found' => '%s nicht intern gefertigt', 'repeat_setting' => 'wie Vorauftrag', 'order_setting' => 'aus Bestellung',
            'version' => 'Datenversion',
            'instruction' => 'Anweisung', 'instruction_all' => 'Anweisung für alle Stationen', 'deviation' => 'bestellt: %s', 'deviations' => 'Weicht von der Bestellung ab', 'no_machine' => 'Maschine noch offen',
            'gang' => 'Sammelform', 'gang_text' => 'Diese Positionen werden zusammen gerippt und gedruckt (gleiche Folie, gleiches Laminat).', 'share' => 'Anteil', 'gang_this' => 'dieser Arbeitsauftrag', 'gang_orders' => 'Aus mehreren Bestellungen – je Arbeitsauftrag Bestellung, Kunde und Termin.',
            'attachment' => 'Anlage', 'job_sheet' => 'Auftragsblatt Druckdaten', 'no_job_sheet' => 'kein Auftragsblatt aus Proba',
            'scan' => 'QR-Code = Arbeitsauftrags-ID (Suche im Arbeitsplatz)', 'scanBar' => 'Scannen an der Station = Arbeitsgang fertig', 'printed' => 'gedruckt', 'pieces' => 'Stück',
            'status' => ['waiting' => 'offen', 'in_progress' => 'in Arbeit', 'done' => 'fertig', 'blocked' => 'gesperrt', 'skipped' => 'übersprungen'],
        ],
        'en' => [
            'locale' => 'en-GB', 'changed_title' => 'CHANGED', 'now' => 'valid now', 'ordered_value' => 'ordered', 'changed_by' => 'changed by', 'ordered_title' => 'Ordered', 'ordered_help' => 'This is how the item was ordered. Production follows “Configuration”.', 'as_ordered' => 'as ordered', 'by_hand' => 'not specified in the order', 'state' => 'State', 'revision' => 'revision', 'preview' => 'Preview',
            'title' => 'Job ticket', 'job' => 'Work order', 'order' => 'Order', 'order_date' => 'of', 'customer' => 'Customer',
            'position' => 'Item', 'quantity' => 'Quantity', 'due' => 'Due', 'express' => 'EXPRESS', 'priority' => 'Priority',
            'configuration' => 'Configuration', 'material' => 'Material', 'format' => 'Format', 'motifs' => 'Motifs',
            'route' => 'Route', 'station' => 'Station', 'note' => 'Note', 'done' => 'done', 'by' => 'by',
            'repeat' => 'Previous order', 'repeat_line' => 'As %s (work order %s)', 'print' => 'Print as ordered',
            'repeat_not_found' => '%s not produced in-house', 'repeat_setting' => 'as previous order', 'order_setting' => 'from order',
            'version' => 'Artwork version',
            'instruction' => 'Instruction', 'instruction_all' => 'Instruction for all stations', 'deviation' => 'ordered: %s', 'deviations' => 'Differs from the order', 'no_machine' => 'Machine not chosen yet',
            'gang' => 'Gang form', 'gang_text' => 'These items are ripped and printed together (same film, same laminate).', 'share' => 'Share', 'gang_this' => 'this work order', 'gang_orders' => 'From several orders – order, customer and due date per work order.',
            'attachment' => 'Attachment', 'job_sheet' => 'Artwork job sheet', 'no_job_sheet' => 'no job sheet from Proba',
            'scan' => 'QR code = job ID (search in the workplace)', 'scanBar' => 'Scan at the station = step done', 'printed' => 'printed', 'pieces' => 'pcs',
            'status' => ['waiting' => 'open', 'in_progress' => 'in progress', 'done' => 'done', 'blocked' => 'blocked', 'skipped' => 'skipped'],
        ],
    ];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>      $job      Akte in Vertragsform (JobReader::format)
     * @param array<string, mixed>|null $jobSheet {documentNumber, documentId} von Probas Auftragsblatt
     * @param array{code: string, label: string, color: string}|null $kind 0.14: Job-Art für den Chip
     * @param array<string, array{orderNumber: ?string, customer: string, dueAt: ?\DateTimeInterface, express: bool}> $gangOrders
     *        0.25: je Mitglied der Sammelform Bestellung, Kunde, Termin (GangReader::orderInfoForJobs)
     *
     * @return array<string, mixed>
     */
    public static function build(array $job, ?array $jobSheet, ?string $qrDataUri, string $locale, \DateTimeInterface $printedAt, ?array $kind = null, array $gangOrders = []): array
    {
        $de = str_starts_with(strtolower($locale), 'de');
        $labels = self::LABELS[$de ? 'de' : 'en'];
        $date = static fn (?string $iso, bool $withTime = false) => $iso === null ? null
            : (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format($de ? ($withTime ? 'd.m.Y H:i' : 'd.m.Y') : ($withTime ? 'Y-m-d H:i' : 'Y-m-d'));

        $li = $job['lineItem'] ?? [];
        $configuration = [];
        // 0.9: Folgeauftrag, ab 0.15 „Wie 10042 - 1 (Job 10042 - 1)“ (Klammer: Nummer des früheren Jobs)
        $repeat = $job['repeatOf'] ?? null;
        if (\is_array($repeat)) {
            $reference = JobReader::repeatReference($repeat, $de);
            $configuration[] = ['label' => $labels['repeat'], 'value' => $repeat['found']
                ? \sprintf($labels['repeat_line'], $reference, $repeat['jobNumber'])
                : \sprintf($labels['repeat_not_found'], $reference)];
        }
        // 0.14: Datenversion (nicht Teil der Jobnummer); Chip und Hinweiszeile stehen im Kopf
        if (($job['version'] ?? null) !== null) {
            $configuration[] = ['label' => $labels['version'], 'value' => (string) $job['version']];
        }
        // 0.32: aktueller Stand (JobReader, CurrentConfiguration); Menge und Kalkulation stehen im Kopf bzw. interessieren hier nicht
        foreach ($job['configuration'] ?? [] as $row) {
            if (!\in_array($row['key'], ['calculation', 'quantity'], true)) {
                $configuration[] = ['label' => $labels[$row['key']] ?? $row['label'], 'value' => $row['value'] . ($row['ordered'] !== null ? ' (' . \sprintf($labels['deviation'], $row['ordered']) . ')' : ''), 'changed' => $row['ordered'] !== null];
            }
        }

        $ordered = [];
        if (array_filter($job['configuration'] ?? [], static fn (array $row) => $row['ordered'] !== null) !== []) {
            foreach ($job['configuration'] as $row) {
                $ordered[] = ['label' => $labels[$row['key']] ?? $row['label'], 'value' => $row['ordered'] ?? $row['value'], 'changed' => $row['ordered'] !== null];
            }
        }

        $route = [];
        foreach ($job['steps'] ?? [] as $step) {
            $route[] = [
                'position' => $step['position'],
                'shortName' => $step['station']['shortName'] ?? '',
                'name' => $step['station']['name'] ?? trim(($step['process']['label'] ?? '') . ' (' . $labels['no_machine'] . ')'),
                'note' => $step['note'],
                // 0.31: Anweisung der Kollegen für diesen Schritt
                'instruction' => self::instruction($step['instruction'] ?? null),
                // 0.9: Einstellungen am Schritt, übernommene mit „wie Vorauftrag“
                'settings' => array_map(static fn (array $setting) => $setting['label'] . ': ' . self::settingValue($setting['valueLabel'] ?? $setting['value'])
                    . (($setting['origin']['type'] ?? null) === 'repeat' ? ' (' . $labels['repeat_setting'] . ')' : '')
                    . (\is_array($setting['origin']['orderSource'] ?? null) ? ' (' . $labels['order_setting'] . ')' : '')
                    . (\is_array($setting['deviation'] ?? null) ? ' (' . \sprintf($labels['deviation'], $setting['deviation']['orderedLabel']) . ')' : ''), $step['settings'] ?? []),
                // 0.11: Prüfliste – je Punkt ein Kästchen mit Sollwert (je Motiv eine Zeile)
                'checks' => array_map(static fn (array $item) => [
                    'label' => (string) $item['label'],
                    'expected' => (string) ($item['expectedLabel'] ?? ''),
                    'ok' => ($item['ok'] ?? null) === true,
                ], \is_array($step['checklist'] ?? null) ? $step['checklist']['items'] : []),
                'status' => $labels['status'][$step['status']] ?? $step['status'],
                'done' => \in_array($step['status'], ['done', 'skipped'], true),
                'finished' => $step['finishedAt'] !== null
                    ? trim($date($step['finishedAt'], true) . ' ' . ($step['finishedBy'] !== null ? $labels['by'] . ' ' . $step['finishedBy']['name'] : ''))
                    : null,
            ];
        }

        return [
            'labels' => $labels,
            'title' => $labels['title'],
            'jobId' => $job['id'],
            'jobNumber' => $job['jobNumber'],
            // 0.14: Chip der Art und Hinweiszeile des Ersatzes in der Sprache des Laufzettels
            'kind' => $kind,
            'replacementSummary' => \is_array($job['replacement'] ?? null) ? JobReader::replacement($job['replacement'], $job['baseNumber'] ?? null, $de)['summary'] ?? null : null,
            'qr' => $qrDataUri,
            // 0.29 (W2): Strichcode Code 128 mit der Jobnummer für 1D-Handscanner
            'barcode' => Code128::dataUri((string) $job['jobNumber']),
            'order' => [
                'number' => $job['order']['orderNumber'] ?? '',
                'date' => $date($job['order']['orderDate'] ?? null),
                'customer' => trim(($job['customer']['company'] ?? '') !== '' ? $job['customer']['company'] . ' · ' . $job['customer']['name'] : ($job['customer']['name'] ?? '')),
            ],
            'position' => [
                'number' => $li['position'] ?? null,
                'label' => $li['label'] ?? '',
                'quantity' => $li['quantity'] ?? null,
            ],
            'dueDate' => $date($job['dueDate'] ?? null),
            'express' => (bool) ($job['express'] ?? false),
            'priority' => (int) ($job['priority'] ?? 0),
            // 0.31: Anweisung für alle Stationen (Kasten oben) und Abweichungen von der Bestellung
            'instruction' => self::instruction($job['instruction'] ?? null),
            'deviations' => array_map(static fn (array $d) => $d['label'][$de ? 'de-DE' : 'en-GB'] . ': ' . $d['ordered'][$de ? 'de-DE' : 'en-GB'] . ' → ' . $d['changed'][$de ? 'de-DE' : 'en-GB'], $job['orderDeviations'] ?? []),
            'configuration' => $configuration,
            // 0.33: Änderungen mit Wert jetzt, bestellt, wer, wann, Anweisung; dazu die ganze bestellte Konfiguration ([] = wie bestellt)
            'changes' => self::changes($job, $labels, $date),
            'ordered' => $ordered,
            'revision' => (int) ($job['revision'] ?? 0),
            'route' => $route,
            // 0.21: Sammelform mit allen aktiven Positionen
            'gang' => self::gang($job, $de, $gangOrders),
            'jobSheet' => $jobSheet !== null && ($jobSheet['documentNumber'] ?? null) !== null
                ? ['number' => $jobSheet['documentNumber']]
                : null,
            'printedAt' => $date(\DateTimeImmutable::createFromInterface($printedAt)->format(\DATE_ATOM), true),
        ];
    }

    /**
     * 0.21: Kasten „Sammelform“ – Nummer und alle aktiven Mitglieder (Jobnummer, Bezeichnung, Menge, Format, Anteil).
     * 0.25: bei mehreren Bestellungen je Mitglied zusätzlich Bestellung, Kunde und Termin (`order`, sonst null).
     *
     * @param array<string, mixed>                                                                          $job
     * @param array<string, array{orderNumber: ?string, customer: string, dueAt: ?\DateTimeInterface, express: bool}> $orderInfo
     *
     * @return array<string, mixed>|null
     */
    private static function gang(array $job, bool $de, array $orderInfo = []): ?array
    {
        $multiple = \count($job['gang']['orders'] ?? []) > 1;
        $gang = $job['gang'] ?? null;
        if (!\is_array($gang) || ($gang['status'] ?? null) !== 'open') {
            return null;
        }
        $rows = [];
        foreach ($gang['members'] ?? [] as $m) {
            if (($m['leftAt'] ?? null) !== null) {
                continue;
            }
            $f = $m['lineItem']['format'] ?? null;
            $rows[] = [
                'jobNumber' => (string) $m['jobNumber'],
                'label' => (string) ($m['lineItem']['label'] ?? ''),
                'quantity' => (int) ($m['lineItem']['quantity'] ?? 0),
                'format' => \is_array($f) ? self::number($f['widthMm']) . ' × ' . self::number($f['heightMm']) . ' mm' : '',
                'share' => number_format((float) ($m['share'] ?? 0) * 100, 0, $de ? ',' : '.', '') . ' %',
                'self' => $m['jobId'] === $job['id'],
                'order' => $multiple && isset($orderInfo[$m['jobId']]) ? self::gangOrder($orderInfo[$m['jobId']]) : null,
            ];
        }

        return ['number' => (string) $gang['number'], 'multipleOrders' => $multiple, 'rows' => $rows];
    }

    /**
     * @param array{orderNumber: ?string, customer: string, dueAt: ?\DateTimeInterface, express: bool} $info
     *
     * @return array{number: string, customer: string, dueDate: ?string, express: bool}
     */
    private static function gangOrder(array $info): array
    {
        return [
            'number' => (string) ($info['orderNumber'] ?? ''),
            'customer' => $info['customer'],
            'dueDate' => $info['dueAt'] !== null
                ? \DateTimeImmutable::createFromInterface($info['dueAt'])->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y')
                : null,
            'express' => $info['express'],
        ];
    }

    /**
     * Alles, was von Hand anders ist: Abweichungen von der Bestellung und Einstellungen, zu denen die Bestellung nichts sagt (z. B. Weiß).
     *
     * @param array<string, mixed>                 $job
     * @param array<string, mixed>                 $labels
     * @param \Closure(?string, bool=): ?string    $date
     *
     * @return list<array{label: string, value: string, ordered: string, by: string, at: ?string, instruction: ?string}>
     */
    private static function changes(array $job, array $labels, \Closure $date): array
    {
        $steps = array_values(array_filter($job['steps'] ?? [], static fn (array $s) => $s['status'] !== 'skipped'));
        $rows = $job['configuration'] ?? [];
        $changes = [];
        foreach ($rows as $row) {
            if ($row['ordered'] === null) {
                continue;
            }
            $texts = [];
            foreach ($steps as $step) {
                foreach ($step['settings'] ?? [] as $setting) {
                    if (\is_array($setting['deviation'] ?? null) && self::settingValue($setting['valueLabel'] ?? $setting['value']) === $row['value'] && ($step['instruction']['text'] ?? '') !== '') {
                        $texts[$step['id']] = (string) $step['instruction']['text'];
                    }
                }
            }
            $changes[] = ['label' => $labels[$row['key']] ?? $row['label'], 'value' => $row['value'], 'ordered' => $row['ordered'], 'by' => (string) ($row['by'] ?? ''),
                'at' => $date($row['at'] ?? null, true), 'instruction' => $texts === [] ? null : implode(' · ', array_unique($texts))];
        }
        // auch weggelassene und zusätzliche Schritte („Laminat: 3J matt → entfällt“)
        foreach ($job['orderDeviations'] ?? [] as $d) {
            $text = static fn (string $field): string => (string) ($d[$field][$labels['locale']] ?? '');
            $same = array_filter($changes, static fn (array $c) => $c['label'] === $text('label') || ($c['value'] === $text('changed') && $c['ordered'] === $text('ordered')));
            if ($same === []) {
                $changes[] = ['label' => $text('label'), 'value' => $text('changed'), 'ordered' => $text('ordered'), 'by' => (string) ($d['by']['name'] ?? ''), 'at' => $date($d['at'] ?? null, true), 'instruction' => null];
            }
        }
        $known = array_merge(array_column($changes, 'value'), array_column($rows, 'value'), array_column($rows, 'ordered'));
        foreach ($steps as $step) {
            foreach ($step['settings'] ?? [] as $setting) {
                $value = self::settingValue($setting['valueLabel'] ?? $setting['value']);
                if (($setting['origin']['type'] ?? null) !== 'manual' || \is_array($setting['deviation'] ?? null) || \in_array($value, $known, true)) {
                    continue;
                }
                $changes[] = ['label' => trim(($step['process']['label'] ?? '') . ' – ' . $setting['label'], ' –'), 'value' => $value, 'ordered' => $labels['by_hand'],
                    'by' => (string) ($setting['origin']['by']['name'] ?? ''), 'at' => $date($setting['origin']['at'] ?? null, true),
                    'instruction' => ($step['instruction']['text'] ?? '') !== '' ? (string) $step['instruction']['text'] : null];
            }
        }

        return $changes;
    }

    /**
     * @return array{text: string, by: string}|null
     */
    private static function instruction(mixed $instruction): ?array
    {
        return \is_array($instruction) && ($instruction['text'] ?? '') !== ''
            ? ['text' => (string) $instruction['text'], 'by' => (string) ($instruction['by']['name'] ?? '')] : null;
    }

    private static function settingValue(mixed $value): string
    {
        return match (true) {
            \is_bool($value) => $value ? '✓' : '–',
            \is_scalar($value) => (string) $value,
            default => json_encode($value, \JSON_UNESCAPED_UNICODE) ?: '',
        };
    }

    private static function number(mixed $value): string
    {
        $float = (float) $value;

        return $float === floor($float) ? (string) (int) $float : rtrim(rtrim(number_format($float, 1, ',', ''), '0'), ',');
    }
}
