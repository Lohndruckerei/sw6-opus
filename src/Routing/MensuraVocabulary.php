<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

/**
 * Vokabular aus Mensura: Kalkulationen, Materialien und Optionen mit technischem Namen und Namen in der Sprache des
 * Benutzers – ohne Preise und ohne Fremdschlüssel. Genutzt von RoutingConditionCatalog (Auswahlhilfe) und RoutingEngine
 * (Namen in Begründungen).
 *
 * Ab 0.12.2 (R18-2) über Mensuras öffentlichen Dienst `Lohndruckerei\Mensura\Service\Integration\VocabularyProvider`
 * (Mensura INTEGRATION.md 5.1), lose eingebunden (`on-invalid="null"`, ohne Mensura-Klassen); kein Lesen der
 * Mensura-Tabellen mehr. Fehlt der Dienst (Mensura nicht installiert/aktiv oder zu alt), liefert die Antwort kein
 * schema ≥ 1 oder scheitert der Aufruf: null – der Katalog fällt dann auf die Schlüssel aus den Jobs zurück.
 */
class MensuraVocabulary
{
    public function __construct(private ?object $provider = null)
    {
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{label: string, values: array<string, string>}>}|null
     */
    public function read(bool $german): ?array
    {
        if ($this->provider === null || !method_exists($this->provider, 'forLocale')) {
            return null;
        }
        try {
            $answer = $this->provider->forLocale($german ? 'de-DE' : 'en-GB');
        } catch (\Throwable) {
            return null;
        }
        if (!\is_array($answer) || !is_numeric($answer['schema'] ?? null) || (int) $answer['schema'] < 1) {
            return null;
        }
        $groups = [];
        foreach (\is_array($answer['optionGroups'] ?? null) ? $answer['optionGroups'] : [] as $key => $group) {
            if (!\is_array($group)) {
                continue;
            }
            $groups[(string) $key] = [
                'label' => self::text($group['label'] ?? null, (string) $key),
                'values' => self::map($group['values'] ?? null),
            ];
        }

        return [self::map($answer['calculations'] ?? null), self::map($answer['materials'] ?? null), $groups];
    }

    /**
     * @return array<string, string> technischer Name => Name
     */
    private static function map(mixed $list): array
    {
        $map = [];
        foreach (\is_array($list) ? $list : [] as $key => $label) {
            if ((string) $key !== '') {
                $map[(string) $key] = self::text($label, (string) $key);
            }
        }

        return $map;
    }

    private static function text(mixed $label, string $fallback): string
    {
        return \is_string($label) && trim($label) !== '' ? $label : $fallback;
    }
}
