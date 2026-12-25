<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Routing\SettingCatalog;

/**
 * 0.11 (N9): Prüfliste am Schritt (admin-job.schema.json#/$defs/stepChecklist, README 0.11).
 *
 * Sollwerte werden beim Lesen aus dem Job aufgelöst (Stückzahl je Motiv, Einstellung vom letzten nicht übersprungenen
 * Schritt, Option und Material nach dem aktuellen Stand, 0.32 CurrentConfiguration). Gespeichert am Schritt (Spalte checklist):
 * - nach „Fertig“: {required, items, checkedAt, checkedBy} – eingefroren
 * - bei gemeldeter Abweichung: {failed: [key, …]} – diese Punkte stehen mit ok false, bis der Schritt freigegeben wird
 */
class ChecklistResolver
{
    /** @var array<string, array{label: string, labelEn: ?string, checklist: list<array<string, mixed>>, required: bool, station: ?array<string, mixed>}>|null */
    private ?array $processes = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $types = null;

    private readonly CurrentConfiguration $current;

    public function __construct(
        private readonly Connection $connection,
        private readonly SettingCatalog $settingCatalog,
        ?CurrentConfiguration $current = null,
    ) {
        $this->current = $current ?? new CurrentConfiguration($connection, $settingCatalog);
    }

    /**
     * Zwischenspeicher leeren (nach Änderungen an Prozessen in derselben Anfrage, z. B. in Tests).
     */
    public function reset(): void
    {
        $this->processes = null;
        $this->types = null;
        $this->current->reset();
    }

    /**
     * @param list<OpusJobStepEntity> $sorted alle Schritte des Jobs in Reihenfolge
     *
     * @return array{required: bool, items: list<array<string, mixed>>, checkedAt: ?string, checkedBy: ?array<string, mixed>}|null
     */
    public function forStep(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, bool $german): ?array
    {
        $stored = $step->getChecklist();
        if (\is_array($stored) && \is_array($stored['items'] ?? null)) {
            return [
                'required' => (bool) ($stored['required'] ?? true),
                'items' => array_values(array_filter($stored['items'], 'is_array')),
                'checkedAt' => \is_string($stored['checkedAt'] ?? null) ? $stored['checkedAt'] : null,
                'checkedBy' => \is_array($stored['checkedBy'] ?? null) ? $stored['checkedBy'] : null,
            ];
        }
        // fertige Schritte ohne gespeichertes Ergebnis (vor 0.11, per Integration erledigt, übersprungen): keine Liste
        if (\in_array($step->getStatus(), StepStatus::COMPLETED, true)) {
            return null;
        }
        $process = $step->getProcessId() !== null ? ($this->processes()[strtolower($step->getProcessId())] ?? null) : null;
        if ($process === null || $process['checklist'] === []) {
            return null;
        }
        $failed = \is_array($stored['failed'] ?? null) ? array_flip(array_filter($stored['failed'], 'is_string')) : [];
        $items = [];
        foreach ($process['checklist'] as $def) {
            foreach ($this->resolve($def, $job, $sorted, $german) as $item) {
                $item['ok'] = isset($failed[$item['key']]) ? false : null;
                $items[] = $item;
            }
        }

        return $items === [] ? null : ['required' => $process['required'], 'items' => $items, 'checkedAt' => null, 'checkedBy' => null];
    }

    /**
     * 0.11: Zahl der abzuhakenden Zeilen für das Kennzeichen am Listeneintrag (queueItem.checklist).
     *
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array{required: bool, count: int}|null
     */
    public function mark(OpusJobEntity $job, OpusJobStepEntity $step, array $sorted): ?array
    {
        $list = $this->forStep($job, $step, $sorted, true);

        return $list === null ? null : ['required' => $list['required'], 'count' => \count($list['items'])];
    }

    /**
     * Ein Prüfpunkt des Prozesses → Zeilen im Job (Stückzahl bei mehreren Motiven: je Motiv eine Zeile).
     *
     * @param array<string, mixed>    $def    checklistItemDef
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return list<array<string, mixed>>
     */
    private function resolve(array $def, OpusJobEntity $job, array $sorted, bool $german): array
    {
        $config = $job->getConfiguration() ?? [];
        $own = self::text($def['label'] ?? null, $german);
        $empty = self::text($def['emptyLabel'] ?? null, $german) ?? '–';
        $base = ['key' => (string) $def['key'], 'itemKey' => (string) $def['key'], 'type' => (string) $def['type'], 'motif' => null, 'source' => null];
        $hint = \is_string($def['rerouteProcessId'] ?? null) ? $this->hint($def['rerouteProcessId'], $german) : null;
        $pieces = $german ? 'Stk' : 'pcs';

        switch ($def['type']) {
            case 'quantity':
                $quantity = max(1, (int) ($job->getQuantity() ?? 1));
                $motifs = isset($config['motifs']) ? (int) $config['motifs'] : 1;
                $label = $own ?? ($german ? 'Stückzahl' : 'Quantity');
                // G-8 (Gesamttest 21.12.): Format der Position an der Stückzahl, damit beim Verpacken auch die Größe geprüft wird
                $format = self::formatLabel($config, $german);
                $suffix = $format !== null ? ' (' . $format . ')' : '';
                $plain = $label;
                $label .= $suffix;
                if ($motifs < 2) {
                    return [$base + ['label' => $label, 'expected' => $quantity, 'expectedLabel' => $quantity . ' ' . $pieces, 'rerouteHint' => $hint]];
                }
                $perMotif = (int) ($config['mensura']['perMotif'] ?? 0);
                $even = $perMotif >= 1 && $perMotif * $motifs === $quantity;
                $rows = [];
                for ($n = 1; $n <= $motifs; ++$n) {
                    $rows[] = [
                        'key' => $def['key'] . '.' . $n,
                        'label' => $german ? \sprintf('%s Motiv %d von %d', $plain, $n, $motifs) . $suffix : \sprintf('%s design %d of %d', $plain, $n, $motifs) . $suffix,
                        'expected' => $even ? $perMotif : null,
                        'expectedLabel' => $even ? $perMotif . ' ' . $pieces : ($german
                            ? \sprintf('Teilmenge – gesamt %d Stk, freie Aufteilung', $quantity)
                            : \sprintf('Part – %d pcs in total, free split', $quantity)),
                        'motif' => ['number' => $n, 'of' => $motifs, 'name' => null],
                        'rerouteHint' => $hint,
                    ] + $base;
                }

                return $rows;

            case 'material':
                $material = $this->current->material($job, null, $german); // 0.32: aktueller Stand statt Bestellung
                if ($material === null && !empty($def['hideIfEmpty'])) {
                    return [];
                }

                return [$base + [
                    'label' => $own ?? 'Material',
                    'expected' => $material !== null ? (string) $material['key'] : null,
                    'expectedLabel' => $material !== null ? (string) ($material['label'] ?? $material['key']) : $empty,
                    'rerouteHint' => $hint,
                ]];

            case 'option':
                $group = (string) ($def['group'] ?? '');
                $option = null;
                foreach ($config['options'] ?? [] as $o) {
                    if (\is_array($o) && ($o['group'] ?? null) === $group) {
                        $option = $o;
                        break;
                    }
                }
                // 0.32: im Weg geändert? Dann gilt der neue Wert
                $row = array_column($this->current->rows($job, $german), null, 'key')['option:' . $group] ?? null;
                if (($row['ordered'] ?? null) !== null) {
                    $option = ['value' => $row['value'], 'valueLabel' => $row['value'], 'groupLabel' => $row['label']];
                }
                if ($option === null && !empty($def['hideIfEmpty'])) {
                    return [];
                }

                return [$base + [
                    'label' => $own ?? (string) ($option['groupLabel'] ?? $group),
                    'expected' => $option !== null ? (string) $option['value'] : null,
                    'expectedLabel' => $option !== null ? (string) ($option['valueLabel'] ?? $option['value']) : $empty,
                    'rerouteHint' => $hint,
                ]];

            case 'setting':
                $key = (string) ($def['settingKey'] ?? '');
                $type = $this->types()[$key] ?? null;
                [$value, $from] = self::settingValue($sorted, $key);
                $has = $from !== null && $value !== null && $value !== '' && $value !== false;
                if (!$has && !empty($def['hideIfEmpty'])) {
                    return [];
                }
                $source = null;
                if ($from !== null) {
                    $process = $from->getProcessId() !== null ? ($this->processes()[strtolower($from->getProcessId())] ?? null) : null;
                    $source = [
                        'stepId' => $from->getId(),
                        'processLabel' => $process !== null ? self::processLabel($process, $german) : null,
                        'stationName' => $from->getStation()?->getName(),
                    ];
                    $hint ??= $from->getProcessId() !== null ? $this->hint($from->getProcessId(), $german) : null;
                }

                return [[
                    'label' => $own ?? SettingCatalog::label($type, $key, $german),
                    'expected' => $has ? $value : null,
                    'expectedLabel' => $has ? SettingCatalog::valueLabel($type, $value, $german) : $empty,
                    'source' => $source,
                    'rerouteHint' => $hint,
                ] + $base];

            default: // text
                return [$base + ['label' => $own ?? '', 'expected' => null, 'expectedLabel' => '', 'rerouteHint' => $hint]];
        }
    }

    /**
     * Format der Position aus dem Schnappschuss („600 × 400 mm“), null ohne Format.
     *
     * @param array<string, mixed> $config
     */
    private static function formatLabel(array $config, bool $german): ?string
    {
        $w = $config['format']['widthMm'] ?? null;
        $h = $config['format']['heightMm'] ?? null;
        if (!is_numeric($w) || !is_numeric($h) || (float) $w <= 0 || (float) $h <= 0) {
            return null;
        }
        $n = static fn (mixed $v): string => (float) $v === floor((float) $v)
            ? (string) (int) $v
            : rtrim(rtrim(number_format((float) $v, 1, $german ? ',' : '.', ''), '0'), ',.');

        return $n($w) . ' × ' . $n($h) . ' mm';
    }

    /**
     * Wert der Einstellung vom letzten nicht übersprungenen Schritt, der sie trägt.
     *
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array{0: mixed, 1: ?OpusJobStepEntity}
     */
    private static function settingValue(array $sorted, string $key): array
    {
        foreach (array_reverse($sorted) as $step) {
            if ($step->getStatus() === StepStatus::SKIPPED) {
                continue;
            }
            foreach ($step->getSettings() ?? [] as $s) {
                if (\is_array($s) && ($s['key'] ?? null) === $key && \array_key_exists('value', $s)) {
                    return [\is_scalar($s['value']) || $s['value'] === null ? $s['value'] : null, $step];
                }
            }
        }

        return [null, null];
    }

    /**
     * @return array{processId: string, processLabel: string, station: ?array<string, mixed>}|null
     */
    private function hint(string $processId, bool $german): ?array
    {
        $process = $this->processes()[strtolower($processId)] ?? null;

        return $process === null ? null : ['processId' => strtolower($processId), 'processLabel' => self::processLabel($process, $german), 'station' => $process['station']];
    }

    /**
     * @param array{label: string, labelEn: ?string} $process
     */
    private static function processLabel(array $process, bool $german): string
    {
        return !$german && $process['labelEn'] !== null && $process['labelEn'] !== '' ? $process['labelEn'] : $process['label'];
    }

    private static function text(mixed $translated, bool $german): ?string
    {
        if (!\is_array($translated) || !\is_string($translated['de-DE'] ?? null) || $translated['de-DE'] === '') {
            return null;
        }

        return !$german && \is_string($translated['en-GB'] ?? null) && $translated['en-GB'] !== '' ? $translated['en-GB'] : $translated['de-DE'];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function types(): array
    {
        return $this->types ??= $this->settingCatalog->types();
    }

    /**
     * Prozesse mit Prüfliste und Zielstation für das Umleiten: Standardstation, wenn aktiv, sonst erste aktive nach
     * Reihenfolge, sonst null.
     *
     * @return array<string, array{label: string, labelEn: ?string, checklist: list<array<string, mixed>>, required: bool, station: ?array<string, mixed>}>
     */
    private function processes(): array
    {
        if ($this->processes !== null) {
            return $this->processes;
        }
        $stations = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(process_id)) AS process_id, name, short_name, color, icon FROM ld_opus_station WHERE active = 1 ORDER BY position, name'
        ) as $r) {
            $stations[(string) $r['process_id']][$r['id']] = [
                'id' => $r['id'], 'name' => (string) $r['name'], 'shortName' => (string) $r['short_name'],
                'color' => StationReader::color($r['color']), 'icon' => StationReader::icon($r['icon']),
            ];
        }
        $this->processes = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, name_en, LOWER(HEX(default_station_id)) AS default_station_id, checklist, checklist_required FROM ld_opus_process'
        ) as $r) {
            $own = $stations[$r['id']] ?? [];
            $this->processes[$r['id']] = [
                'label' => (string) $r['name'],
                'labelEn' => $r['name_en'] !== null ? (string) $r['name_en'] : null,
                'checklist' => ProcessService::decodeChecklist($r['checklist']),
                'required' => (bool) $r['checklist_required'],
                'station' => $own[(string) $r['default_station_id']] ?? ($own === [] ? null : reset($own)),
            ];
        }

        return $this->processes;
    }
}
