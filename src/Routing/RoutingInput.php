<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Lohndruckerei\Opus\Service\PrintSpec;

/**
 * Was die Regeln sehen: nur technische Schlüssel aus der Konfiguration (Schnappschuss in Vertragsform, siehe
 * JobService::configuration), damit Umbenennungen in Mensura nichts brechen.
 */
final class RoutingInput
{
    /**
     * @param array<string, string> $options Gruppe → Wert (technische Namen)
     * @param array<string, mixed>  $raw     Roh-Payload aus Mensura (für eigene Bedingungen)
     * @param array{jobNumber: string, processes: array<string, array{stationId: ?string, stationName: ?string, settings: array<string, mixed>}>}|null $repeat
     *        0.9: Vorauftrag (gefundener Job): je Prozess Station und Einstellungen des maßgeblichen Schritts
     * @param array<string, array{groupLabel: ?string, valueLabel: ?string}> $optionLabels
     *        0.10: Namen aus der Bestellung je Gruppe (nur für setSettingFromOrder; Bedingungen sehen sie nicht)
     * @param array{sides: ?int, white: ?string, whiteOrder: ?string}|null $print 0.15: Druckangaben (PrintSpec), null = keine Angabe
     */
    public function __construct(
        public readonly ?string $calculation,
        public readonly ?string $material,
        public readonly array $options,
        public readonly ?float $widthMm,
        public readonly ?float $heightMm,
        public readonly int $quantity,
        public readonly ?int $motifs,
        public readonly bool $express,
        public readonly array $raw = [],
        public readonly ?array $repeat = null,
        public readonly ?string $materialLabel = null,
        public readonly array $optionLabels = [],
        public readonly ?array $print = null,
    ) {
    }

    /**
     * 0.9: dieselbe Eingabe mit Vorauftrag (Regeln sehen ihn nicht; er wirkt nur auf Einstellungen und Maschinenwahl).
     *
     * @param array{jobNumber: string, processes: array<string, array{stationId: ?string, stationName: ?string, settings: array<string, mixed>}>}|null $repeat
     */
    public function withRepeat(?array $repeat): self
    {
        return new self($this->calculation, $this->material, $this->options, $this->widthMm, $this->heightMm, $this->quantity, $this->motifs, $this->express, $this->raw, $repeat, $this->materialLabel, $this->optionLabels, $this->print);
    }

    /**
     * @param array<string, mixed>|null $configuration Schnappschuss am Job bzw. JobService::configuration()
     */
    public static function fromConfiguration(?array $configuration, int $quantity, bool $express): self
    {
        $configuration ??= [];
        $options = [];
        $optionLabels = [];
        $text = static fn (mixed $v) => \is_string($v) && trim($v) !== '' ? $v : null;
        foreach ($configuration['options'] ?? [] as $option) {
            if (\is_array($option) && isset($option['group'], $option['value'])) {
                $options[(string) $option['group']] = (string) $option['value'];
                $optionLabels[(string) $option['group']] = ['groupLabel' => $text($option['groupLabel'] ?? null), 'valueLabel' => $text($option['valueLabel'] ?? null)];
            }
        }
        $format = \is_array($configuration['format'] ?? null) ? $configuration['format'] : [];

        return new self(
            $configuration['calculation']['key'] ?? null,
            $configuration['material']['key'] ?? null,
            $options,
            isset($format['widthMm']) ? (float) $format['widthMm'] : null,
            isset($format['heightMm']) ? (float) $format['heightMm'] : null,
            max(1, $quantity),
            isset($configuration['motifs']) ? (int) $configuration['motifs'] : null,
            $express,
            \is_array($configuration['mensura'] ?? null) ? $configuration['mensura'] : [],
            null,
            $text($configuration['material']['label'] ?? null),
            $optionLabels,
            PrintSpec::fromConfiguration($configuration),
        );
    }

    /**
     * Maß für Formatbedingungen: width, height, longSide, shortSide (mm) oder area (m² je Stück).
     */
    public function dimension(string $dimension): ?float
    {
        if ($this->widthMm === null || $this->heightMm === null) {
            return null;
        }

        return match ($dimension) {
            'width' => $this->widthMm,
            'height' => $this->heightMm,
            'longSide' => max($this->widthMm, $this->heightMm),
            'shortSide' => min($this->widthMm, $this->heightMm),
            'area' => $this->widthMm * $this->heightMm / 1_000_000,
            default => null,
        };
    }
}
