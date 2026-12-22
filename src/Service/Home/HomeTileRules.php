<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service\Home;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, admin-api.md 5.16.4; DESIGN 7.20/7.23): Opus-Kacheln für die Startseiten, rein funktional.
 *
 * Rollengruppe `production`, Kennzahl „Auslastung je Maschine bzw. Arbeitsschritt“. Gezählt wird je Opus-Station (Maschine oder
 * Arbeitsschritt) wie die Zähler des Arbeitsplatzes: offen = wartet und dran + in Arbeit + angehalten (Jobs nicht abgebrochen).
 * Berücksichtigt werden nur die Maschinen der **eigenen** Ordo-Stationen dieser Startseite (Typ `opus.station`, `config.opusStationIds`).
 * - `opus.load` „Auslastung“: offene Schritte gesamt, Zeilen = die 5 vollsten Maschinen, Balken = alle Maschinen
 * - `opus.done_today` „Heute erledigt“: heute fertig gemeldete Schritte, Zeilen und Balken wie oben
 * - `opus.over_capacity` „Über Kapazität“ (Abschnitt „Braucht Aufmerksamkeit“, nur wenn es eine gibt): offen > Kapazität;
 *   Wert = Anzahl Maschinen, Zeilen = Schritte über der Kapazität je Maschine
 * U1 (Korrekturen vor Neuaufbau): Die frühere zweite Kachel „Auslastung“ je Ordo-Station (`opus.station_load`) entfällt. Sie
 * wiederholte an der Station, was `opus.load` schon zeigt (dieselben Maschinen, derselbe Wert); die Station selbst trägt ihren Zähler.
 * Ordo zeigt auf der Kachel-Startseite (GET /home) „heute fällig“ und „angehalten“ selbst; Opus doppelt das dort nicht.
 * Ordo 1.32 (5.20): Widgets „Heute fällig je Maschine“ (`opus.due_today`, ★, Einstellung Station) und „Sammelformen bereit“
 * (`opus.gangs_ready`, ★) nur auf der Widget-Startseite; ihre Texte sind fertig übersetzt (Bibliothek ohne Snippets).
 * Die Texte der übrigen Kacheln sind Snippet-Schlüssel (die Startseite übersetzt),
 * Maschinennamen bleiben, wie sie sind.
 */
final class HomeTileRules
{
    public const EVENT = 'ordo.home_tiles.collect';
    public const PLUGIN = 'opus';
    public const STATION_TYPE = 'opus.station';
    public const ROLE_GROUP = 'production';
    public const PRIVILEGE = 'ld_opus.viewer';

    public const TILE_LOAD = 'opus.load';
    public const TILE_DONE = 'opus.done_today';
    public const TILE_OVER = 'opus.over_capacity';

    public const WORKSPACE_ROUTE = 'ld.opus.workspace';

    /** Ordo 1.32 (admin-api.md 5.20): ★-Widgets der Produktion; Schlüssel ohne Präfix, Ordo setzt `opus.` davor */
    public const WIDGET_DUE = 'due_today';
    public const WIDGET_GANGS = 'gangs_ready';
    public const AREA = 'production';

    private const MAX_ROWS = 5;
    private const MAX_SERIES = 31;

    private function __construct()
    {
    }

    /** Opus-Maschinen einer Ordo-Station (`config.opusStationIds`, Kleinbuchstaben, ohne Doppelte); Konfiguration auch als JSON-Text */
    public static function machineIds(array $station): array
    {
        $config = $station['config'] ?? null;
        if (\is_string($config)) {
            $config = json_decode($config, true);
        }
        $ids = [];
        foreach (\is_array($config) ? (array) ($config['opusStationIds'] ?? []) : [] as $id) {
            if (\is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1) {
                $ids[strtolower($id)] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Eigene Stationen der Startseite: Plugin `opus`, Typ `opus.station`, mit mindestens einer Maschine.
     *
     * @param list<array<string, mixed>> $stations getStations()
     *
     * @return list<array<string, mixed>> mit zusätzlich `machines` (list<string>)
     */
    public static function ownStations(array $stations): array
    {
        $own = [];
        foreach ($stations as $station) {
            if (!\is_array($station) || ($station['plugin'] ?? null) !== self::PLUGIN || ($station['typeKey'] ?? null) !== self::STATION_TYPE
                || !\is_string($station['id'] ?? null)) {
                continue;
            }
            $machines = self::machineIds($station);
            if ($machines !== []) {
                $own[] = $station + ['machines' => $machines];
            }
        }

        return $own;
    }

    /**
     * Alle Maschinen der eigenen Stationen, nur die sichtbaren (`$visible` null = alle, Zuordnung Mitarbeiter ↔ Station).
     *
     * @param list<array<string, mixed>> $ownStations
     * @param list<string>|null          $visible
     *
     * @return list<string>
     */
    public static function machinesOf(array $ownStations, ?array $visible): array
    {
        $ids = [];
        foreach ($ownStations as $station) {
            foreach ($station['machines'] as $id) {
                if ($visible === null || \in_array($id, $visible, true)) {
                    $ids[$id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * Zeilen der einen Abfrage → Maschinen in der Reihenfolge der Abfrage (Position, Name).
     *
     * @param list<array<string, mixed>> $rows `id`, `name`, `shortName`, `capacity`, `waiting`, `inProgress`, `blocked`, `doneToday`
     *
     * @return array<string, array{id: string, name: string, shortName: string, capacity: ?int, waiting: int, inProgress: int, blocked: int, open: int, doneToday: int, over: bool}>
     */
    public static function machines(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $id = strtolower((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $capacity = isset($row['capacity']) && (int) $row['capacity'] >= 1 ? (int) $row['capacity'] : null;
            $waiting = (int) ($row['waiting'] ?? 0);
            $inProgress = (int) ($row['inProgress'] ?? 0);
            $blocked = (int) ($row['blocked'] ?? 0);
            $open = $waiting + $inProgress + $blocked;
            $name = trim((string) ($row['name'] ?? ''));
            $short = trim((string) ($row['shortName'] ?? ''));
            $result[$id] = [
                'id' => $id,
                'name' => $name !== '' ? $name : $short,
                'shortName' => $short !== '' ? $short : $name,
                'capacity' => $capacity,
                'waiting' => $waiting,
                'inProgress' => $inProgress,
                'blocked' => $blocked,
                'open' => $open,
                'doneToday' => (int) ($row['doneToday'] ?? 0),
                // Widget „Heute fällig“: wartet, dran und Termin heute, überfällig oder ohne Termin (wie der Filter „Heute fällig“ an der Maschine)
                'dueToday' => (int) ($row['dueToday'] ?? 0),
                'overdue' => (int) ($row['overdue'] ?? 0),
                // wie die Stationskachel im Arbeitsplatz: mehr offen als Kapazität
                'over' => $capacity !== null && $open > $capacity,
            ];
        }

        return $result;
    }

    /**
     * Kennzahlen der Rolle (ohne Station).
     *
     * @param array<string, array<string, mixed>> $machines machines()
     *
     * @return list<array{tile: array<string, mixed>, section: string}>
     */
    public static function tiles(array $machines): array
    {
        if ($machines === []) {
            return [];
        }
        $open = array_sum(array_column($machines, 'open'));
        $done = array_sum(array_column($machines, 'doneToday'));
        $over = array_values(array_filter($machines, static fn (array $m): bool => $m['over']));
        $busiest = self::top($machines, 'open', 1)[0] ?? null;

        $result = [
            ['section' => 'metrics', 'tile' => self::tile(self::TILE_LOAD, 'ld-opus.home.load', 'regular-cog', $open, $over !== [] ? 'warn' : 'ok',
                'ld-opus.home.loadHint', $busiest !== null && $busiest['open'] > 0 ? self::to($busiest['id']) : self::to(null), 10,
                self::rows(self::top($machines, 'open'), 'open'), self::series($machines, 'open'))],
            ['section' => 'metrics', 'tile' => self::tile(self::TILE_DONE, 'ld-opus.home.doneToday', 'regular-checkmark', $done, $done > 0 ? 'ok' : 'muted',
                'ld-opus.home.doneTodayHint', self::to(null), 20, self::rows(self::top($machines, 'doneToday'), 'doneToday'), self::series($machines, 'doneToday'))],
        ];
        if ($over !== []) {
            usort($over, static fn (array $a, array $b): int => ($b['open'] - $b['capacity']) <=> ($a['open'] - $a['capacity']));
            $result[] = ['section' => 'attention', 'tile' => self::tile(self::TILE_OVER, 'ld-opus.home.overCapacity', 'regular-exclamation-triangle',
                \count($over), 'warn', 'ld-opus.home.overCapacityHint', self::to($over[0]['id']), 15,
                array_map(static fn (array $m): array => ['label' => $m['name'], 'value' => $m['open'] - $m['capacity'], 'to' => self::to($m['id'])],
                    \array_slice($over, 0, self::MAX_ROWS)))];
        }

        return $result;
    }

    /**
     * Ordo 1.32 (5.20.2): Definitionen der Opus-Widgets für die Bibliothek; Texte fertig in der Sprache des Benutzers.
     *
     * @return list<array<string, mixed>>
     */
    public static function widgetDefinitions(bool $german): array
    {
        $t = static fn (string $de, string $en): string => $german ? $de : $en;

        return [
            ['key' => self::WIDGET_DUE, 'plugin' => self::PLUGIN, 'area' => self::AREA, 'kind' => 'tile',
                'label' => $t('Heute fällig je Maschine', 'Due today per machine'),
                'description' => $t('Wartende Arbeitsaufträge, die heute fällig oder überfällig sind oder keinen Termin haben, je Maschine. Wie der Filter „Heute fällig“ an der Maschine; Klick öffnet die Maschine.',
                    'Waiting work orders due today, overdue or without a due date, per machine. Same as the “Due today” filter at the machine; click opens the machine.'),
                'size' => 'M', 'sizes' => ['S', 'M'], 'standard' => true, 'settings' => ['station'], 'privilege' => self::PRIVILEGE,
                'to' => self::to(null), 'order' => 10],
            ['key' => self::WIDGET_GANGS, 'plugin' => self::PLUGIN, 'area' => self::AREA, 'kind' => 'tile',
                'label' => $t('Sammelformen bereit', 'Gang forms ready'),
                'description' => $t('Offene Sammelformen mit der Maschine, an der sie gerade stehen. Klick öffnet die Maschine mit den Sammelformen.',
                    'Open gang forms with the machine they are currently at. Click opens the machine with its gang forms.'),
                'size' => 'M', 'sizes' => ['S', 'M'], 'standard' => true, 'settings' => [], 'privilege' => self::PRIVILEGE,
                'to' => self::to(null), 'order' => 20],
        ];
    }

    /**
     * Ordo 1.32: Daten „Heute fällig je Maschine“. Wert = Summe, Zeilen = Maschinen mit fälligen Jobs (meiste zuerst).
     *
     * @param array<string, array<string, mixed>> $machines machines()
     */
    public static function dueTile(array $machines, bool $german): array
    {
        $due = array_sum(array_column($machines, 'dueToday'));
        $overdue = array_sum(array_column($machines, 'overdue'));
        $top = self::top($machines, 'dueToday', 1)[0] ?? null;
        $hint = $overdue > 0
            ? ($german ? sprintf('davon %d überfällig', $overdue) : sprintf('%d of them overdue', $overdue))
            : ($german ? 'wartet und ist dran' : 'waiting and ready');

        return self::tile('opus.' . self::WIDGET_DUE, $german ? 'Heute fällig' : 'Due today', 'regular-calendar', $due,
            $overdue > 0 ? 'warn' : ($due > 0 ? 'ok' : 'muted'), $hint, self::to($top['id'] ?? null), 10,
            self::rows(self::top($machines, 'dueToday'), 'dueToday'));
    }

    /**
     * Ordo 1.32: Daten „Sammelformen bereit“ aus den offenen Sammelformen; nur die an sichtbaren Maschinen.
     *
     * @param list<array<string, mixed>>          $gangs    `id`, `number`, `material`, `stationId`, `members`
     * @param array<string, array<string, mixed>> $machines machines() (sichtbare Maschinen)
     */
    public static function gangTile(array $gangs, array $machines, bool $german): array
    {
        $rows = [];
        foreach ($gangs as $gang) {
            $station = strtolower((string) ($gang['stationId'] ?? ''));
            if (!isset($machines[$station])) {
                continue;
            }
            $material = trim((string) ($gang['material'] ?? ''));
            $rows[] = ['label' => trim((string) ($gang['number'] ?? '')) . ' · ' . $machines[$station]['name'] . ($material !== '' ? ' · ' . $material : ''),
                'value' => (int) ($gang['members'] ?? 0), 'to' => self::to($station)];
        }

        return self::tile('opus.' . self::WIDGET_GANGS, $german ? 'Sammelformen bereit' : 'Gang forms ready', 'regular-layer-group', \count($rows),
            $rows !== [] ? 'ok' : 'muted', $german ? 'Zahl rechts = Arbeitsaufträge in der Sammelform' : 'number on the right = jobs in the gang form',
            $rows[0]['to'] ?? self::to(null), 20, \array_slice($rows, 0, self::MAX_ROWS));
    }

    /** Ziel im Opus-Arbeitsplatz (Admin-Route); ohne Maschine die Startansicht */
    public static function to(?string $machineId): array
    {
        return ['name' => self::WORKSPACE_ROUTE, 'params' => $machineId !== null ? ['stationId' => $machineId] : (object) [], 'query' => (object) []];
    }

    /**
     * Die vollsten Maschinen nach `$field` (absteigend, bei Gleichstand Reihenfolge der Abfrage), nur mit Wert > 0.
     *
     * @param array<array-key, array<string, mixed>> $machines
     *
     * @return list<array<string, mixed>>
     */
    private static function top(array $machines, string $field, int $limit = self::MAX_ROWS): array
    {
        $list = array_values(array_filter($machines, static fn (array $m): bool => $m[$field] > 0));
        $order = array_flip(array_column($list, 'id'));
        usort($list, static fn (array $a, array $b): int => [$b[$field], $order[$a['id']]] <=> [$a[$field], $order[$b['id']]]);

        return \array_slice($list, 0, $limit);
    }

    /** @param list<array<string, mixed>> $machines */
    private static function rows(array $machines, string $field): array
    {
        return array_map(static fn (array $m): array => ['label' => $m['name'], 'value' => $m[$field], 'to' => self::to($m['id'])], $machines);
    }

    /**
     * Balken je Maschine (Kürzel), nur wenn es mehr als eine Maschine gibt.
     *
     * @param array<string, array<string, mixed>> $machines
     */
    private static function series(array $machines, string $field): array
    {
        if (\count($machines) < 2) {
            return [];
        }

        return array_map(static fn (array $m): array => ['label' => $m['shortName'], 'value' => $m[$field]], \array_slice(array_values($machines), 0, self::MAX_SERIES));
    }

    private static function tile(string $key, string $label, string $icon, int|float $value, string $state, ?string $hint, ?array $to, int $order,
        array $rows = [], array $series = []): array
    {
        return array_filter([
            'key' => $key,
            'plugin' => self::PLUGIN,
            'label' => $label,
            'icon' => $icon,
            'value' => $value,
            'format' => 'number',
            'state' => $state,
            'hint' => $hint,
            'rows' => $rows,
            'series' => $series,
            'to' => $to,
            'privilege' => self::PRIVILEGE,
            'order' => $order,
        ], static fn ($v): bool => $v !== null && $v !== []);
    }
}
