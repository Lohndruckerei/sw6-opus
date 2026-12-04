<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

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
    ) {
    }

    /**
     * 0.9: dieselbe Eingabe mit Vorauftrag (Regeln sehen ihn nicht; er wirkt nur auf Einstellungen und Maschinenwahl).
     *
     * @param array{jobNumber: string, processes: array<string, array{stationId: ?string, stationName: ?string, settings: array<string, mixed>}>}|null $repeat
     */
    public function withRepeat(?array $repeat): self
    {
        return new self($this->calculation, $this->material, $this->options, $this->widthMm, $this->heightMm, $this->quantity, $this->motifs, $this->express, $this->raw, $repeat);
    }

    /**
     * @param array<string, mixed>|null $configuration Schnappschuss am Job bzw. JobService::configuration()
     */
    public static function fromConfiguration(?array $configuration, int $quantity, bool $express): self
    {
        $configuration ??= [];
        $options = [];
        foreach ($configuration['options'] ?? [] as $option) {
            if (\is_array($option) && isset($option['group'], $option['value'])) {
                $options[(string) $option['group']] = (string) $option['value'];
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
