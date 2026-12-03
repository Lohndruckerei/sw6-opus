<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Doctrine\DBAL\Connection;

/**
 * 0.7: Automatische Maschinenwahl je Prozess (KONZEPT-STATIONEN §5, README 0.7), ohne Auslastung.
 *
 * 1. Kandidaten = aktive Stationen des Prozesses (inaktive stehen mit result inactive in der Liste).
 * 2. Fähigkeit: für jede von einer Regel gesetzte Einstellung, die mindestens ein aktiver Kandidat in capabilities pflegt,
 *    fallen die Kandidaten heraus, die den Wert nicht können (bzw. den Schlüssel nicht pflegen).
 * 3. excludeStation streicht; 4. bleiben bevorzugte übrig, nur diese.
 * 5. Eine übrig → only (bzw. preferred); mehrere → Standardstation (default), sonst die erste nach Reihenfolge (first).
 * 6. Keine → Schritt ohne Maschine (none, „bitte in RIP wählen“). Von einer Stationsaktion festgelegt → pinned.
 */
class MachineChooser
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SettingCatalog $settingCatalog,
    ) {
    }

    /**
     * Stationen, Prozesse und Einstellungsarten für einen Lauf.
     *
     * @return array{stations: array<string, array<string, mixed>>, processes: array<string, array<string, mixed>>, settingTypes: array<string, array<string, mixed>>}
     */
    public function load(): array
    {
        $stations = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, short_name, code, position, color, icon, active, LOWER(HEX(process_id)) AS process_id, capabilities, defaults
             FROM ld_opus_station ORDER BY position, name'
        ) as $index => $row) {
            $row['active'] = (bool) $row['active'];
            $row['process_id'] = $row['process_id'] ?: null;
            $row['capabilities'] = self::map($row['capabilities']);
            $row['defaults'] = self::map($row['defaults']);
            $stations[$row['id']] = $row + ['order' => $index];
        }
        $processes = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, name, name_en, position, mode, LOWER(HEX(default_station_id)) AS default_station_id, active
             FROM ld_opus_process ORDER BY position, name'
        ) as $index => $row) {
            $row['active'] = (bool) $row['active'];
            $row['default_station_id'] = $row['default_station_id'] ?: null;
            $processes[$row['id']] = $row + ['order' => $index, 'stationIds' => []];
        }
        foreach ($stations as $sid => $station) {
            if ($station['process_id'] !== null && isset($processes[$station['process_id']])) {
                $processes[$station['process_id']]['stationIds'][] = $sid;
            }
        }

        return ['stations' => $stations, 'processes' => $processes, 'settingTypes' => $this->settingCatalog->types()];
    }

    /**
     * @param array<string, mixed> $entry {settings: key → {value, origin}, prefer: sid → origin, exclude: sid → origin, pinned: ?sid}
     * @param array<string, mixed> $data  aus load()
     *
     * @return array{stationId: ?string, machine: array{reason: string, candidates: list<array<string, mixed>>, info: ?string, infoText: array{de-DE: ?string, en-GB: ?string}}}
     */
    public function choose(string $processId, array $entry, array $data, bool $german): array
    {
        $stations = $data['stations'];
        $process = $data['processes'][$processId] ?? null;
        $ids = $process['stationIds'] ?? [];
        $results = [];
        $active = array_values(array_filter($ids, static fn (string $sid) => $stations[$sid]['active']));
        foreach ($ids as $sid) {
            if (!$stations[$sid]['active']) {
                $results[$sid] = ['result' => 'inactive'];
            }
        }

        // Fähigkeit
        foreach ($entry['settings'] ?? [] as $key => $setting) {
            $maintained = array_filter($active, static fn (string $sid) => \array_key_exists($key, $stations[$sid]['capabilities']));
            if ($maintained === []) {
                continue;
            }
            $type = $data['settingTypes'][$key] ?? null;
            foreach ($active as $sid) {
                if (isset($results[$sid])) {
                    continue;
                }
                $capability = $stations[$sid]['capabilities'][$key] ?? null;
                if ($capability === null || !SettingCatalog::capable($type, $capability, $setting['value'])) {
                    $results[$sid] = ['result' => 'capability', 'settingKey' => (string) $key];
                }
            }
        }
        // Ausschließen
        foreach ($entry['exclude'] ?? [] as $sid => $origin) {
            if (\in_array($sid, $active, true) && !isset($results[$sid])) {
                $results[$sid] = ['result' => 'excluded', 'ruleId' => $origin['ruleId'] ?? null, 'ruleName' => $origin['ruleName'] ?? null];
            }
        }
        $left = array_values(array_filter($active, static fn (string $sid) => !isset($results[$sid])));
        // Bevorzugen
        $preferred = array_values(array_filter($left, static fn (string $sid) => isset($entry['prefer'][$sid])));
        $preferApplied = false;
        if ($preferred !== []) {
            $origin = $entry['prefer'][$preferred[0]];
            foreach ($left as $sid) {
                if (!\in_array($sid, $preferred, true)) {
                    $results[$sid] = ['result' => 'not_preferred', 'ruleId' => $origin['ruleId'] ?? null, 'ruleName' => $origin['ruleName'] ?? null];
                }
            }
            $left = $preferred;
            $preferApplied = true;
        }

        $default = $process['default_station_id'] ?? null;
        [$chosen, $reason] = match (true) {
            $left === [] => [null, 'none'],
            \count($left) === 1 => [$left[0], $preferApplied ? 'preferred' : 'only'],
            $default !== null && \in_array($default, $left, true) => [$default, 'default'],
            default => [$left[0], $preferApplied ? 'preferred' : 'first'],
        };
        foreach ($left as $sid) {
            $results[$sid] = ['result' => $sid === $chosen ? 'chosen' : 'candidate'];
        }

        $pinned = $entry['pinned'] ?? null;
        if ($pinned !== null) {
            foreach ($results as $sid => $r) {
                if ($r['result'] === 'chosen') {
                    $results[$sid] = ['result' => 'candidate'];
                }
            }
            $results[$pinned] = ['result' => 'chosen'];
            $chosen = $pinned;
            $reason = 'pinned';
        }

        $candidates = [];
        foreach ($ids as $sid) {
            $r = $results[$sid] ?? ['result' => 'candidate'];
            $candidates[] = [
                'stationId' => $sid,
                'name' => (string) $stations[$sid]['name'],
                'shortName' => (string) $stations[$sid]['short_name'],
                'result' => $r['result'],
                'settingKey' => $r['settingKey'] ?? null,
                'ruleId' => $r['ruleId'] ?? null,
                'ruleName' => $r['ruleName'] ?? null,
            ];
        }
        if ($pinned !== null && !\in_array($pinned, $ids, true) && isset($stations[$pinned])) {
            $candidates[] = ['stationId' => $pinned, 'name' => (string) $stations[$pinned]['name'], 'shortName' => (string) $stations[$pinned]['short_name'], 'result' => 'chosen', 'settingKey' => null, 'ruleId' => null, 'ruleName' => null];
        }

        // 0.7.1: beide Sprachen im Schnappschuss am Schritt (infoText, intern); JobReader gibt info in der Sprache des Benutzers aus
        $infoDe = self::info($reason, $chosen, $candidates, $entry, $process, $data, true);
        $infoEn = self::info($reason, $chosen, $candidates, $entry, $process, $data, false);

        return [
            'stationId' => $chosen,
            'machine' => ['reason' => $reason, 'candidates' => $candidates, 'info' => $german ? $infoDe : $infoEn, 'infoText' => ['de-DE' => $infoDe, 'en-GB' => $infoEn]],
        ];
    }

    /**
     * Satz zur Wahl in der Sprache des Benutzers (machineChoice.info).
     *
     * @param list<array<string, mixed>> $candidates
     * @param array<string, mixed>       $entry
     * @param array<string, mixed>|null  $process
     * @param array<string, mixed>       $data
     */
    public static function info(string $reason, ?string $chosen, array $candidates, array $entry, ?array $process, array $data, bool $german): ?string
    {
        $processName = $process !== null ? RoutingEngine::processLabel($process, $german) : '';
        $stationName = $chosen !== null ? (string) ($data['stations'][$chosen]['name'] ?? '') : '';
        if ($reason === 'none') {
            $keys = array_values(array_unique(array_filter(array_column($candidates, 'settingKey'))));
            if ($keys !== [] && isset($entry['settings'][$keys[0]])) {
                $type = $data['settingTypes'][$keys[0]] ?? null;
                $value = SettingCatalog::valueLabel($type, $entry['settings'][$keys[0]]['value'], $german);
                $label = SettingCatalog::label($type, $keys[0], $german);

                return $german
                    ? \sprintf('%s %s kann keine Station von %s – bitte in RIP wählen', $label, $value, $processName)
                    : \sprintf('No %s station can do %s %s – please choose in RIP', $processName, $label, $value);
            }

            return $german
                ? \sprintf('Keine passende Maschine für %s – bitte in RIP wählen', $processName)
                : \sprintf('No suitable machine for %s – please choose in RIP', $processName);
        }
        if ($reason === 'only' || $reason === 'preferred') {
            $failed = array_values(array_filter($candidates, static fn (array $c) => $c['result'] === 'capability'));
            if ($failed !== [] && isset($entry['settings'][$failed[0]['settingKey']])) {
                $key = (string) $failed[0]['settingKey'];
                $type = $data['settingTypes'][$key] ?? null;
                $value = SettingCatalog::valueLabel($type, $entry['settings'][$key]['value'], $german);

                return $german
                    ? \sprintf('%s %s kann nur %s', SettingCatalog::label($type, $key, true), $value, $stationName)
                    : \sprintf('Only %s can do %s %s', $stationName, SettingCatalog::label($type, $key, false), $value);
            }
            if ($reason === 'preferred') {
                return $german ? \sprintf('%s bevorzugt', $stationName) : \sprintf('%s preferred', $stationName);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $json): array
    {
        $value = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($value) && !array_is_list($value) ? $value : [];
    }
}
