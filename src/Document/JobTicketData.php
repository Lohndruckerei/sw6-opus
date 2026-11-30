<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

/**
 * Inhalt des Laufzettels für die Vorlage `@LdOpus/documents/job_ticket.html.twig` (Variable `ldOpus`).
 * Baut aus der Job-Akte (JobReader::format, Vertragsform) die Zeilen; nie Preise, EK oder Marge.
 * Texte in der Sprache der Bestellung (de, sonst en) unter `labels`.
 */
final class JobTicketData
{
    private const LABELS = [
        'de' => [
            'title' => 'Laufzettel', 'job' => 'Job', 'order' => 'Bestellung', 'order_date' => 'vom', 'customer' => 'Kunde',
            'position' => 'Position', 'quantity' => 'Menge', 'due' => 'Termin', 'express' => 'EXPRESS', 'priority' => 'Priorität',
            'configuration' => 'Konfiguration', 'material' => 'Material', 'format' => 'Format', 'motifs' => 'Motive',
            'route' => 'Route', 'station' => 'Station', 'note' => 'Hinweis', 'done' => 'erledigt', 'by' => 'von',
            'attachment' => 'Anlage', 'job_sheet' => 'Auftragsblatt Druckdaten', 'no_job_sheet' => 'kein Auftragsblatt aus Proba',
            'scan' => 'QR-Code = Job-ID (Suche im Arbeitsplatz)', 'printed' => 'gedruckt', 'pieces' => 'Stück',
            'status' => ['waiting' => 'offen', 'in_progress' => 'in Arbeit', 'done' => 'fertig', 'blocked' => 'gesperrt', 'skipped' => 'übersprungen'],
        ],
        'en' => [
            'title' => 'Job ticket', 'job' => 'Job', 'order' => 'Order', 'order_date' => 'of', 'customer' => 'Customer',
            'position' => 'Item', 'quantity' => 'Quantity', 'due' => 'Due', 'express' => 'EXPRESS', 'priority' => 'Priority',
            'configuration' => 'Configuration', 'material' => 'Material', 'format' => 'Format', 'motifs' => 'Motifs',
            'route' => 'Route', 'station' => 'Station', 'note' => 'Note', 'done' => 'done', 'by' => 'by',
            'attachment' => 'Attachment', 'job_sheet' => 'Artwork job sheet', 'no_job_sheet' => 'no job sheet from Proba',
            'scan' => 'QR code = job ID (search in the workplace)', 'printed' => 'printed', 'pieces' => 'pcs',
            'status' => ['waiting' => 'open', 'in_progress' => 'in progress', 'done' => 'done', 'blocked' => 'blocked', 'skipped' => 'skipped'],
        ],
    ];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>      $job      Akte in Vertragsform (JobReader::format)
     * @param array<string, mixed>|null $jobSheet {documentNumber, documentId} von Probas Auftragsblatt
     *
     * @return array<string, mixed>
     */
    public static function build(array $job, ?array $jobSheet, ?string $qrDataUri, string $locale, \DateTimeInterface $printedAt): array
    {
        $de = str_starts_with(strtolower($locale), 'de');
        $labels = self::LABELS[$de ? 'de' : 'en'];
        $date = static fn (?string $iso, bool $withTime = false) => $iso === null ? null
            : (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format($de ? ($withTime ? 'd.m.Y H:i' : 'd.m.Y') : ($withTime ? 'Y-m-d H:i' : 'Y-m-d'));

        $li = $job['lineItem'] ?? [];
        $configuration = [];
        if (($li['material']['label'] ?? null) !== null) {
            $configuration[] = ['label' => $labels['material'], 'value' => $li['material']['label']];
        }
        if (($li['format'] ?? null) !== null) {
            $configuration[] = ['label' => $labels['format'], 'value' => self::number($li['format']['widthMm']) . ' × ' . self::number($li['format']['heightMm']) . ' mm'];
        }
        if (($li['motifs'] ?? null) !== null) {
            $configuration[] = ['label' => $labels['motifs'], 'value' => (string) $li['motifs']];
        }
        foreach ($li['options'] ?? [] as $option) {
            $configuration[] = ['label' => $option['groupLabel'], 'value' => $option['valueLabel']];
        }

        $route = [];
        foreach ($job['steps'] ?? [] as $step) {
            $route[] = [
                'position' => $step['position'],
                'shortName' => $step['station']['shortName'],
                'name' => $step['station']['name'],
                'note' => $step['note'],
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
            'qr' => $qrDataUri,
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
            'configuration' => $configuration,
            'route' => $route,
            'jobSheet' => $jobSheet !== null && ($jobSheet['documentNumber'] ?? null) !== null
                ? ['number' => $jobSheet['documentNumber']]
                : null,
            'printedAt' => $date(\DateTimeImmutable::createFromInterface($printedAt)->format(\DATE_ATOM), true),
        ];
    }

    private static function number(mixed $value): string
    {
        $float = (float) $value;

        return $float === floor($float) ? (string) (int) $float : rtrim(rtrim(number_format($float, 1, ',', ''), '0'), ',');
    }
}
