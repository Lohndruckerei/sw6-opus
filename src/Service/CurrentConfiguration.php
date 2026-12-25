<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\SettingCatalog;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Symfony\Contracts\Service\ResetInterface;

/**
 * 0.32: Was gilt gerade für diesen Auftrag? Der Schnappschuss der Bestellung, überlagert mit den Änderungen aus dem
 * Produktionsweg (job.orderDeviations, Abweichung an der Einstellung des Schritts). Einzige Stelle dafür: Karte, Akte,
 * Laufzettel, Prüfliste und Sammelform fragen hier.
 *
 * Welche Einstellungsart zu welchem Merkmal der Bestellung gehört, sagen die Regeln „Einstellung aus der Bestellung“
 * (wie bei OrderDeviations); Namen von Einstellungsarten sind nirgends fest verdrahtet.
 */
class CurrentConfiguration implements ResetInterface
{
    private const MATERIAL = 'material';

    /** @var array<string, array{material: bool, groups: list<string>}>|null Einstellungsart → Quellen in der Bestellung */
    private ?array $sources = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $types = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly SettingCatalog $settingCatalog,
    ) {
    }

    public function reset(): void
    {
        $this->sources = null;
        $this->types = null;
    }

    /**
     * Material, das für diesen Schritt gilt (ohne Schritt: für den Auftrag). `ordered` nur, wenn es von der Bestellung abweicht.
     *
     * @return array{key: string, label: string, ordered: ?string}|null
     */
    public function material(OpusJobEntity $job, ?OpusJobStepEntity $step = null, bool $german = true): ?array
    {
        return $this->materialOf(($job->getConfiguration() ?? [])['material'] ?? null, $step?->getSettings() ?? [], $job->getOrderDeviations(), $german);
    }

    /**
     * Wie material(), aus Rohdaten (Filter der Warteschlange).
     *
     * @param list<mixed> $settings   Einstellungen des Schritts
     * @param list<mixed> $deviations job.orderDeviations
     *
     * @return array{key: string, label: string, ordered: ?string}|null
     */
    public function materialOf(mixed $native, array $settings, array $deviations, bool $german = true): ?array
    {
        $ordered = \is_array($native) && ($native['key'] ?? '') !== '' ? ['key' => (string) $native['key'], 'label' => (string) ($native['label'] ?? $native['key']), 'ordered' => null] : null;
        $locale = $german ? 'de-DE' : 'en-GB';
        foreach ($settings as $setting) {
            if (!\is_array($setting) || !($this->sources()[$setting['key'] ?? '']['material'] ?? false)) {
                continue;
            }
            // der Schritt nennt sein Material selbst
            return \is_array($setting['deviation'] ?? null)
                ? self::changed(SettingCatalog::valueLabel($this->types()[$setting['key']] ?? null, $setting['value'] ?? null, $german), $ordered['label'] ?? (string) ($setting['deviation']['orderedLabel'][$locale] ?? ''))
                : $ordered;
        }
        foreach ($deviations as $item) {
            if (\is_array($item) && ($item['key'] ?? null) === self::MATERIAL) {
                return self::changed((string) ($item['changed'][$locale] ?? ''), $ordered['label'] ?? (string) ($item['ordered'][$locale] ?? ''));
            }
        }

        return $ordered;
    }

    /**
     * Laminat, das gilt; null = keine Angabe dazu im Weg geändert (dann gilt die Bestellung). `key` wie GangReader::laminate().
     *
     * @return array{key: string, label: string}|null
     */
    public function changedLaminate(OpusJobEntity $job): ?array
    {
        foreach ($this->sources() as $key => $source) {
            $groups = array_values(array_intersect(GangReader::LAMINATE_GROUPS, $source['groups']));
            if ($groups === []) {
                continue;
            }
            $carried = false;
            foreach ($job->getSteps() ?? [] as $step) {
                if ($step->getStatus() === StepStatus::SKIPPED) {
                    continue;
                }
                foreach ($step->getSettings() as $setting) {
                    if (!\is_array($setting) || ($setting['key'] ?? null) !== $key) {
                        continue;
                    }
                    $carried = true;
                    if (\is_array($setting['deviation'] ?? null)) {
                        return ['key' => $groups[0] . ':' . strtolower((string) (\is_scalar($setting['value'] ?? null) ? $setting['value'] : '')),
                            'label' => SettingCatalog::valueLabel($this->types()[$key] ?? null, $setting['value'] ?? null, true)];
                    }
                }
            }
            if (!$carried && $this->deviationFor($job, $source) !== null) {
                return ['key' => GangReader::NO_LAMINATE, 'label' => 'ohne'];
            }
        }

        return null;
    }

    /**
     * Ganze Konfiguration als Zeilen in der Sprache des Benutzers (admin-job.schema.json#/$defs/configurationRow).
     *
     * @return list<array{key: string, label: string, value: string, ordered: ?string, by: ?string, at: ?string}>
     */
    public function rows(OpusJobEntity $job, bool $german, ?int $lineQuantity = null): array
    {
        $config = $job->getConfiguration() ?? [];
        $locale = $german ? 'de-DE' : 'en-GB';
        $text = static fn (string $de, string $en): string => $german ? $de : $en;
        $rows = [];
        $add = static function (string $key, string $label, ?string $value) use (&$rows): void {
            if ($value !== null && $value !== '') {
                $rows[$key] = ['key' => $key, 'label' => $label, 'value' => $value, 'ordered' => null, 'by' => null, 'at' => null];
            }
        };
        $add('calculation', $text('Kalkulation', 'Calculation'), self::label($config['calculation'] ?? null));
        $add(self::MATERIAL, 'Material', self::label($config['material'] ?? null));
        if (isset($config['format']['widthMm'], $config['format']['heightMm'])) {
            $number = static fn (mixed $v): string => rtrim(rtrim(number_format((float) $v, 1, $german ? ',' : '.', ''), '0'), ',.');
            $add('format', 'Format', $number($config['format']['widthMm']) . ' × ' . $number($config['format']['heightMm']) . ' mm');
        }
        $add('quantity', $text('Menge', 'Quantity'), (string) max(1, $job->getQuantity() ?? $lineQuantity ?? $job->getOrderLineItem()?->getQuantity() ?? 1));
        $add('motifs', $text('Motive', 'Motifs'), (int) ($config['motifs'] ?? 0) >= 1 ? (string) (int) $config['motifs'] : null);
        foreach ($config['options'] ?? [] as $o) {
            if (\is_array($o) && ($o['group'] ?? '') !== '') {
                $add('option:' . $o['group'], (string) ($o['groupLabel'] ?? $o['group']), (string) ($o['valueLabel'] ?? $o['value'] ?? ''));
            }
        }
        // Druckangaben sind keine Einstellung im Weg: ausdrücklich als Angabe der Bestellung. Wie gedruckt wird, steht am Schritt.
        $add('print', $text('Druck laut Bestellung', 'Print as ordered'), PrintSpec::label(PrintSpec::fromConfiguration($config), $german));

        foreach ($job->getOrderDeviations() as $item) {
            $key = $this->rowFor($item, $rows, $locale);
            $rows[$key] = [
                'key' => $key,
                'label' => $rows[$key]['label'] ?? (string) ($item['label'][$locale] ?? $key),
                'value' => (string) ($item['changed'][$locale] ?? ''),
                'ordered' => $rows[$key]['value'] ?? (string) ($item['ordered'][$locale] ?? ''),
                'by' => $item['by']['name'] ?? null,
                'at' => $item['at'] ?? null,
            ];
        }

        return array_values($rows);
    }

    /**
     * Kennwert für genau das, was die Karte eines Schritts zeigt. Er ändert sich nur, wenn sich daran etwas ändert (anders als
     * job.revision, die bei jedem Handgriff steigt) und ist unabhängig von der Sprache.
     */
    public function version(OpusJobEntity $job, OpusJobStepEntity $step): string
    {
        return substr(hash('sha256', json_encode([
            // Menge nur vom Auftrag: ob die Bestellposition mitgeladen ist, darf nichts ändern
            $job->getQuantity(),
            array_values(array_map(static fn (array $r) => [$r['key'], $r['value'], $r['ordered']], array_filter($this->rows($job, true), static fn (array $r) => $r['key'] !== 'quantity'))),
            $this->material($job, $step),
            $step->getStationId(),
            array_map(static fn (mixed $s) => \is_array($s) ? [$s['key'] ?? null, $s['value'] ?? null] : null, $step->getSettings()),
            $step->getInstruction()['text'] ?? null,
            $job->getInstruction()['text'] ?? null,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    /**
     * 0.33: Kennwert für den Inhalt des Laufzettels: Konfiguration, Anweisungen und geplante Schritte samt Maschine und Einstellungen,
     * nicht der Fortschritt. Beim Drucken gemerkt; ändert er sich, ist der gedruckte Laufzettel veraltet.
     */
    public function ticketVersion(OpusJobEntity $job): string
    {
        $steps = [];
        foreach (StepFlow::sorted($job->getSteps() ?? []) as $step) {
            if ($step->getStatus() !== StepStatus::SKIPPED) {
                $steps[] = [$step->getProcessId(), $step->getStationId(), $step->getInstruction()['text'] ?? null,
                    array_map(static fn (mixed $s) => \is_array($s) ? [$s['key'] ?? null, $s['value'] ?? null] : null, $step->getSettings())];
            }
        }

        return substr(hash('sha256', json_encode([
            $job->getQuantity(), $job->getVersion(), $job->isExpress(), $job->getDueAt()?->format('Y-m-d'),
            array_values(array_map(static fn (array $r) => [$r['key'], $r['value'], $r['ordered']], array_filter($this->rows($job, true), static fn (array $r) => $r['key'] !== 'quantity'))),
            $job->getInstruction()['text'] ?? null,
            $steps,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    /**
     * Zeile, die eine Abweichung ersetzt: Merkmal selbst, sonst eine Optionsgruppe derselben Einstellungsart, sonst gleiche Bezeichnung.
     *
     * @param array<string, mixed>                $item
     * @param array<string, array<string, mixed>> $rows
     */
    private function rowFor(array $item, array $rows, string $locale): string
    {
        $key = (string) ($item['key'] ?? '');
        if (isset($rows[$key])) {
            return $key;
        }
        foreach ($this->sources() as $source) {
            if (\in_array($key, array_map(static fn (string $g) => 'option:' . $g, $source['groups']), true)) {
                foreach ($source['groups'] as $group) {
                    if (isset($rows['option:' . $group])) {
                        return 'option:' . $group;
                    }
                }
            }
        }
        $label = mb_strtolower((string) ($item['label'][$locale] ?? ''));
        foreach ($rows as $row) {
            if ($label !== '' && $row['ordered'] === null && mb_strtolower($row['label']) === $label) {
                return $row['key'];
            }
        }

        return $key;
    }

    /**
     * @param array{material: bool, groups: list<string>} $source
     *
     * @return array<string, mixed>|null
     */
    private function deviationFor(OpusJobEntity $job, array $source): ?array
    {
        $keys = array_map(static fn (string $g) => 'option:' . $g, $source['groups']);
        foreach ($job->getOrderDeviations() as $item) {
            if (\in_array($item['key'] ?? null, $keys, true)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @return array{key: string, label: string, ordered: ?string}
     */
    private static function changed(string $label, string $ordered): array
    {
        return ['key' => 'text:' . substr(hash('sha256', mb_strtolower(trim($label))), 0, 16), 'label' => $label, 'ordered' => $ordered];
    }

    private static function label(mixed $value): ?string
    {
        return \is_array($value) && isset($value['key']) ? (string) ($value['label'] ?? $value['key']) : null;
    }

    /**
     * @return array<string, array{material: bool, groups: list<string>}>
     */
    private function sources(): array
    {
        if ($this->sources !== null) {
            return $this->sources;
        }
        $this->sources = [];
        foreach ($this->connection->fetchFirstColumn('SELECT actions FROM ld_opus_routing_rule ORDER BY active DESC, priority DESC, name') as $actions) {
            foreach (\is_string($actions) ? (json_decode($actions, true) ?: []) : [] as $action) {
                $source = \is_array($action) && ($action['type'] ?? null) === 'setSettingFromOrder' ? RoutingEngine::orderSourceSpec($action['source'] ?? null) : null;
                if ($source === null || !\is_string($action['settingKey'] ?? null)) {
                    continue;
                }
                $entry = $this->sources[$action['settingKey']] ?? ['material' => false, 'groups' => []];
                if ($source['type'] === self::MATERIAL) {
                    $entry['material'] = true;
                } elseif (!\in_array($source['group'], $entry['groups'], true)) {
                    $entry['groups'][] = (string) $source['group'];
                }
                $this->sources[$action['settingKey']] = $entry;
            }
        }

        return $this->sources;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function types(): array
    {
        return $this->types ??= $this->settingCatalog->types();
    }
}
