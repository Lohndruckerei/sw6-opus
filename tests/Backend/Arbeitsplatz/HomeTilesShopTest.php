<?php
// Shop-Test Startseiten-Kacheln (Stationen Stufe 5, Ordo-Vertrag 1.25 5.16.4): HomeTileRules rein funktional und HomeTileService gegen
// die echte Datenbank mit einem nachgebauten Ereignis (keine Ordo-Klasse). Schreibt nur eigene Testzeilen, räumt auf.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Arbeitsplatz/HomeTilesShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=HomeTilesShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Service\Home\HomeTileRules;
use Lohndruckerei\Opus\Service\Home\HomeTileService;
use Lohndruckerei\Opus\Subscriber\HomeTileSubscriber;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\Dotenv\Dotenv;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create('prod', false, $classLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);
$user = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($user);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);
$nobody = new Context(new AdminApiSource($user)); // ohne Rechte
$out = '/tmp/opus-out/'; @mkdir($out);

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};

/** Nachbau von Ordos Ereignis (nur die Getter aus 5.16.4), damit Opus ohne Ordo-Klasse geprüft wird */
final class FakeHomeTilesEvent
{
    public array $tiles = [];

    public function __construct(private array $stations, private Context $context)
    {
    }

    public function getStations(): array { return $this->stations; }
    public function getContext(): Context { return $this->context; }
    public function getTimeZone(): \DateTimeZone { return new \DateTimeZone('Europe/Berlin'); }
    public function getScope(): string { return 'overall'; }
    public function addTile(array $tile, ?string $stationId = null, string $section = 'metrics'): void
    {
        $this->tiles[] = ['tile' => $tile, 'stationId' => $stationId, 'section' => $section];
    }
}
/** Nachbau von Ordos Ereignis ab 1.32 (5.20.6): Modus, wants, Einstellungen, addWidget */
final class FakeWidgetEvent
{
    public array $tiles = [];
    public array $widgets = [];

    public function __construct(private array $stations, private Context $context, private string $mode, private ?array $requested = null)
    {
    }

    public function getStations(): array { return $this->stations; }
    public function getContext(): Context { return $this->context; }
    public function getTimeZone(): \DateTimeZone { return new \DateTimeZone('Europe/Berlin'); }
    public function getMode(): string { return $this->mode; }
    public function isCatalog(): bool { return $this->mode === 'catalog'; }
    public function wants(string $plugin, string $key): bool { return $this->mode !== 'catalog' && ($this->requested === null || array_key_exists($plugin . '.' . $key, $this->requested)); }
    public function getWidgetSettings(string $plugin, string $key): array { return $this->requested[$plugin . '.' . $key] ?? []; }
    public function addWidget(array $definition): void { $this->widgets[] = $definition; }
    public function addTile(array $tile, ?string $stationId = null, string $section = 'metrics'): void
    {
        $this->tiles[] = ['tile' => $tile, 'stationId' => $stationId, 'section' => $section];
    }
}
$byKey = fn (array $tiles, string $key, ?string $station = null) => array_values(array_filter($tiles, fn ($t) => $t['tile']['key'] === $key && $t['stationId'] === $station))[0] ?? null;

// --- 1. Regeln rein funktional
$a = '0196000000007000900000000000f101'; $b = '0196000000007000900000000000f102'; $cc = '0196000000007000900000000000f103';
$own = HomeTileRules::ownStations([
    ['id' => 's1', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => ['opusStationIds' => [strtoupper($a), $a, 'kaputt']]],
    ['id' => 's2', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => json_encode(['opusStationIds' => [$b, $cc]])],
    ['id' => 's3', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => []],
    ['id' => 's4', 'plugin' => 'proba', 'typeKey' => 'proba.check', 'config' => ['opusStationIds' => [$a]]],
    ['id' => 's5', 'plugin' => 'ordo', 'typeKey' => 'list:ld.ordo.workspace/production'],
]);
$check(array_column($own, 'id') === ['s1', 's2'], 'nur eigene Stationen mit Maschine (fremde Plugins, Listen, leere Konfiguration nicht)', array_column($own, 'id'));
$check($own[0]['machines'] === [$a], 'Maschinen ohne Doppelte, Kleinbuchstaben, ungültige IDs verworfen', $own[0]['machines']);
$check(HomeTileRules::machinesOf($own, null) === [$a, $b, $cc], 'alle Maschinen ohne Zuordnung');
$check(HomeTileRules::machinesOf($own, [$b]) === [$b], 'nur zugeordnete Maschinen (Mitarbeiter ↔ Station)');
$check(HomeTileRules::tiles([]) === [], 'ohne Maschinen keine Kacheln');
$m = HomeTileRules::machines([['id' => strtoupper($a), 'name' => 'Laminator', 'shortName' => 'LAM', 'capacity' => '2', 'waiting' => '2', 'inProgress' => '1', 'blocked' => '0', 'doneToday' => '0']]);
$check($m[$a]['open'] === 3 && $m[$a]['over'] === true && $m[$a]['capacity'] === 2, 'offen = wartet + in Arbeit + angehalten, über Kapazität', $m);
$m = HomeTileRules::machines([['id' => $a, 'name' => 'X', 'shortName' => 'X', 'capacity' => '0', 'waiting' => 5]]);
$check($m[$a]['capacity'] === null && $m[$a]['over'] === false, 'Kapazität 0 = ohne');

// --- 2. Dienst gegen die Datenbank
$st = ['A' => $a, 'B' => $b, 'C' => $cc];
$jobs = []; foreach (['J1', 'J2', 'J3', 'J4', 'J5', 'J6', 'J7'] as $i => $k) { $jobs[$k] = '0196000000007000900000000000f2' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT); }
$bin = fn (string $h) => hex2bin($h);
try {
    $before = ['stations' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station'), 'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'), 'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step')];
    echo 'Vorher in den Opus-Tabellen: ' . json_encode($before) . PHP_EOL;
    $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
    $yesterday = (new \DateTimeImmutable('today -1 day', new \DateTimeZone('Europe/Berlin')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    foreach ([['A', 'Kachel A', 'KA', 10, 1, 1], ['B', 'Kachel B', 'KB', 20, null, 1], ['C', 'Kachel C', 'KC', 30, null, 0]] as [$k, $name, $short, $pos, $cap, $active]) {
        $conn->insert('ld_opus_station', ['id' => $bin($st[$k]), 'name' => $name, 'short_name' => $short, 'code' => 'ht_' . strtolower($short), 'position' => $pos, 'capacity' => $cap, 'active' => $active, 'created_at' => $now]);
    }
    $item = $conn->fetchAssociative("SELECT oli.id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    foreach ($jobs as $k => $id) {
        $conn->insert('ld_opus_job', ['id' => $bin($id), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => $item['id'], 'order_line_item_version_id' => $item['version_id'], 'job_number' => 'HT-' . $k, 'status' => $k === 'J2' ? 'cancelled' : 'in_progress', 'express' => 0, 'created_at' => $now]);
    }
    $n = 0;
    $step = function (string $job, string $station, int $pos, string $status, ?string $finished = null) use ($conn, $st, $jobs, $bin, $now, &$n): void {
        $conn->insert('ld_opus_job_step', ['id' => $bin('0196000000007000900000000000f3' . str_pad((string) ++$n, 2, '0', STR_PAD_LEFT)), 'job_id' => $bin($jobs[$job]), 'station_id' => $bin($st[$station]), 'position' => $pos, 'status' => $status, 'finished_at' => $finished, 'created_at' => $now]);
    };
    $step('J1', 'A', 1, 'in_progress');
    $step('J1', 'B', 2, 'waiting');            // noch nicht dran → zählt nicht
    $step('J3', 'A', 1, 'waiting');            // dran
    $step('J4', 'A', 1, 'done', $yesterday);   // gestern fertig → zählt nicht
    $step('J4', 'A', 2, 'waiting');            // dran
    $step('J2', 'A', 1, 'waiting');            // Job abgebrochen → zählt nicht
    $step('J5', 'B', 1, 'blocked');
    $step('J6', 'B', 1, 'done', $now);         // heute erledigt
    $step('J7', 'C', 1, 'waiting');            // Maschine inaktiv → zählt nicht

    $stations = [
        ['id' => 'ordo-s1', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => ['opusStationIds' => [$a]]],
        ['id' => 'ordo-s2', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => ['opusStationIds' => [$b, $cc]]],
        ['id' => 'ordo-s3', 'plugin' => 'proba', 'typeKey' => 'proba.check', 'config' => []],
    ];
    $service = $c->get(HomeTileService::class);
    $event = new FakeHomeTilesEvent($stations, $admin);
    $c->get(HomeTileSubscriber::class)->onHomeTiles($event);
    file_put_contents($out . 'home-tiles.json', json_encode($event->tiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $load = $byKey($event->tiles, 'opus.load');
    $check(($load['tile']['value'] ?? null) === 4 && $load['tile']['state'] === 'warn' && $load['section'] === 'metrics', 'Auslastung: 4 offen (A 3, B 1), warn wegen Kapazität', $load);
    $check(array_map(fn ($r) => [$r['label'], $r['value']], $load['tile']['rows'] ?? []) === [['Kachel A', 3], ['Kachel B', 1]], 'Zeilen nach Auslastung', $load['tile']['rows'] ?? null);
    $check(array_map(fn ($s) => [$s['label'], $s['value']], $load['tile']['series'] ?? []) === [['KA', 3], ['KB', 1]], 'Balken je Maschine (Kürzel)', $load['tile']['series'] ?? null);
    $check(($load['tile']['to'] ?? null) == ['name' => 'ld.opus.workspace', 'params' => ['stationId' => $a], 'query' => (object) []], 'Sprung auf die vollste Maschine', $load['tile']['to'] ?? null);
    $check(($load['tile']['privilege'] ?? null) === 'ld_opus.viewer' && ($load['tile']['plugin'] ?? null) === 'opus', 'Kachel trägt plugin und privilege');
    $done = $byKey($event->tiles, 'opus.done_today');
    $check(($done['tile']['value'] ?? null) === 1 && ($done['tile']['rows'][0]['label'] ?? null) === 'Kachel B', 'Heute erledigt: 1 (B), gestern zählt nicht', $done);
    $over = $byKey($event->tiles, 'opus.over_capacity');
    $check(($over['section'] ?? null) === 'attention' && $over['tile']['value'] === 1 && $over['tile']['rows'][0]['value'] === 2, 'Über Kapazität: A mit 2 Schritten darüber, Abschnitt attention', $over);
    // U1: keine zweite Kachel „Auslastung“ je Ordo-Station mehr (opus.station_load entfällt, opus.load zeigt dasselbe)
    $check(array_filter($event->tiles, fn ($t) => ($t['tile']['key'] ?? null) === 'opus.station_load') === [] && \count($event->tiles) === 3, 'Auslastung nur einmal, 3 Kacheln gesamt', \count($event->tiles));
    $check(\count(array_filter($event->tiles, fn ($t) => ($t['tile']['label'] ?? null) === 'ld-opus.home.load')) === 1, 'genau eine Kachel „Auslastung“');
    $check(\count(array_filter($event->tiles, fn ($t) => !\is_int($t['tile']['value']) && !\is_float($t['tile']['value']))) === 0, 'alle Werte Zahlen');

    // --- 3. Widgets (Ordo 1.32, 5.20)
    $todayLocal = fn (string $rel) => (new \DateTimeImmutable($rel, new \DateTimeZone('Europe/Berlin')))->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    $conn->executeStatement('UPDATE ld_opus_job SET due_at = ? WHERE id = UNHEX(?)', [$todayLocal('yesterday'), $jobs['J3']]); // überfällig
    // J4 ohne Termin → zählt wie an der Maschine; J1 an B ist noch nicht dran
    $gangIds = ['0196000000007000900000000000f401', '0196000000007000900000000000f402'];
    foreach ([[$gangIds[0], 'SF-HT-1', 'open', 9901], [$gangIds[1], 'SF-HT-2', 'closed', 9902]] as [$gid, $num, $status, $counter]) {
        $conn->insert('ld_opus_gang', ['id' => $bin($gid), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'number' => $num, 'counter' => $counter,
            'status' => $status, 'material_label' => 'Folie weiß', 'revision' => 1, 'created_by_type' => 'system', 'created_at' => $now]);
    }
    foreach ([[$gangIds[0], 'J1', 1], [$gangIds[0], 'J3', 2], [$gangIds[1], 'J4', 3]] as [$gid, $job, $i]) {
        $conn->insert('ld_opus_gang_job', ['id' => $bin('0196000000007000900000000000f5' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)), 'gang_id' => $bin($gid), 'job_id' => $bin($jobs[$job]),
            'open_job_id' => $bin($jobs[$job]), 'share' => 0.5, 'joined_at' => $now, 'created_at' => $now]);
    }

    $event = new FakeWidgetEvent($stations, $admin, 'catalog');
    $c->get(HomeTileSubscriber::class)->onHomeTiles($event);
    $defs = array_column($event->widgets, null, 'key');
    $check(isset($defs['due_today'], $defs['gangs_ready']) && $event->tiles === [], 'Bibliothek: zwei Widgets gemeldet, keine Zahlen', array_keys($defs));
    $check(($defs['due_today']['standard'] ?? null) === true && $defs['due_today']['size'] === 'M' && $defs['due_today']['settings'] === ['station']
        && $defs['due_today']['area'] === 'production' && $defs['due_today']['privilege'] === 'ld_opus.viewer', '★ Heute fällig: M, Einstellung Station, Bereich Produktion', $defs['due_today'] ?? null);
    $check(($defs['gangs_ready']['standard'] ?? null) === true && ($defs['gangs_ready']['to']['name'] ?? null) === 'ld.opus.workspace', '★ Sammelformen bereit mit Ziel Arbeitsplatz', $defs['gangs_ready'] ?? null);
    $check(!str_contains(json_encode($event->widgets), 'ld-opus.'), 'Texte fertig übersetzt, keine Snippet-Schlüssel');

    $event = new FakeWidgetEvent($stations, $admin, 'widgets', ['opus.due_today' => [], 'opus.gangs_ready' => []]);
    $c->get(HomeTileSubscriber::class)->onHomeTiles($event);
    file_put_contents($out . 'home-widgets.json', json_encode($event->tiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $due = $byKey($event->tiles, 'opus.due_today');
    $check(($due['tile']['value'] ?? null) === 2 && $due['tile']['state'] === 'warn', 'Heute fällig: 2 (J3 überfällig, J4 ohne Termin), warn wegen überfällig', $due);
    $check(array_map(fn ($r) => [$r['label'], $r['value']], $due['tile']['rows'] ?? []) === [['Kachel A', 2]], 'Zeilen je Maschine', $due['tile']['rows'] ?? null);
    $check(str_contains((string) ($due['tile']['hint'] ?? ''), '1 überfällig'), 'Hinweis nennt Überfällige', $due['tile']['hint'] ?? null);
    $check($byKey($event->tiles, 'opus.load') === null, 'nicht angefragte Widgets werden nicht gerechnet');
    $gang = $byKey($event->tiles, 'opus.gangs_ready');
    $check(($gang['tile']['value'] ?? null) === 1 && ($gang['tile']['rows'][0]['value'] ?? null) === 2 && str_starts_with($gang['tile']['rows'][0]['label'] ?? '', 'SF-HT-1 · Kachel A')
        && ($gang['tile']['to']['params']['stationId'] ?? null) === $a, 'Sammelformen: nur offene, an der Maschine des ersten offenen Schritts, 2 Jobs', $gang);

    $conn->executeStatement('UPDATE ld_opus_job SET due_at = ? WHERE id = UNHEX(?)', [$todayLocal('tomorrow'), $jobs['J4']]);
    $event = new FakeWidgetEvent($stations, $admin, 'widgets', ['opus.due_today' => ['stationId' => 'ordo-s2']]);
    $c->get(HomeTileSubscriber::class)->onHomeTiles($event);
    $due = $byKey($event->tiles, 'opus.due_today');
    $check(($due['tile']['value'] ?? null) === 0 && $due['tile']['state'] === 'muted', 'Einstellung Station: nur Maschinen von ordo-s2 (dort nichts fällig)', $due);
    $event = new FakeWidgetEvent($stations, $admin, 'widgets', ['opus.due_today' => ['stationId' => 'ordo-s1']]);
    $c->get(HomeTileSubscriber::class)->onHomeTiles($event);
    $due = $byKey($event->tiles, 'opus.due_today');
    $check(($due['tile']['value'] ?? null) === 1, 'Termin morgen zählt nicht (nur J3 an A)', $due);

    $event = new FakeHomeTilesEvent($stations, $admin);
    $c->get(HomeTileSubscriber::class)->onHomeTiles($event);
    $check($byKey($event->tiles, 'opus.due_today') === null && $byKey($event->tiles, 'opus.gangs_ready') === null && \count($event->tiles) === 3, 'GET /home (ohne Widgets) unverändert: 3 Kacheln');

    $event = new FakeHomeTilesEvent($stations, $nobody);
    $service->collect($event);
    $check($event->tiles === [], 'ohne ld_opus.viewer keine Kacheln');
    $event = new FakeHomeTilesEvent([$stations[2]], $admin);
    $service->collect($event);
    $check($event->tiles === [], 'ohne eigene Station keine Kacheln');
    $broken = new class {
        public function getStations(): array { throw new \RuntimeException('kaputt'); }
        public function getContext(): Context { return Context::createDefaultContext(); }
        public function addTile(array $tile): void {}
    };
    $c->get(HomeTileSubscriber::class)->onHomeTiles($broken);
    $check(true, 'Fehler im Ereignis landet im Log, keine Ausnahme');
} catch (\Throwable $ex) {
    $check(false, 'Ausnahme: ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
} finally {
    foreach ($gangIds ?? [] as $gid) { $conn->executeStatement('DELETE FROM ld_opus_gang_job WHERE gang_id = UNHEX(?)', [$gid]); $conn->executeStatement('DELETE FROM ld_opus_gang WHERE id = UNHEX(?)', [$gid]); }
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job_step WHERE job_id = UNHEX(?)', [$id]); $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    foreach ($st as $id) { $conn->executeStatement('DELETE p FROM ld_opus_process p JOIN ld_opus_station s ON s.process_id = p.id WHERE s.id = UNHEX(?) AND (SELECT COUNT(*) FROM ld_opus_station x WHERE x.process_id = p.id) = 1', [$id]); $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $after = ['stations' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station'), 'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'), 'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step')];
    echo 'Nachher in den Opus-Tabellen: ' . json_encode($after) . (isset($before) && $after === $before ? ' (wie vorher)' : ' ABWEICHUNG') . PHP_EOL;
}
echo "$ok ok, $bad Fehler\n";
exit($bad ? 1 : 0);
