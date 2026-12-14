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
    $s1 = $byKey($event->tiles, 'opus.station_load', 'ordo-s1');
    $check(($s1['tile']['format'] ?? null) === 'percent' && $s1['tile']['value'] == 300 && $s1['tile']['state'] === 'warn', 'Station s1: 300 % der Kapazität', $s1);
    $check(array_map(fn ($r) => [$r['label'], $r['value']], $s1['tile']['rows'] ?? []) === [['ld-opus.home.inProgress', 1], ['ld-opus.home.waiting', 2]], 'Station s1: Zeilen nach Zustand', $s1['tile']['rows'] ?? null);
    $s2 = $byKey($event->tiles, 'opus.station_load', 'ordo-s2');
    $check(($s2['tile']['format'] ?? null) === 'number' && $s2['tile']['value'] === 1 && $s2['tile']['state'] === 'ok', 'Station s2: 1 offen ohne Kapazität, inaktive Maschine C fehlt', $s2);
    $check($byKey($event->tiles, 'opus.station_load', 'ordo-s3') === null && \count($event->tiles) === 5, 'keine Kachel an fremder Station, 5 Kacheln gesamt', \count($event->tiles));
    $check(\count(array_filter($event->tiles, fn ($t) => !\is_int($t['tile']['value']) && !\is_float($t['tile']['value']))) === 0, 'alle Werte Zahlen');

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
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job_step WHERE job_id = UNHEX(?)', [$id]); $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    foreach ($st as $id) { $conn->executeStatement('DELETE p FROM ld_opus_process p JOIN ld_opus_station s ON s.process_id = p.id WHERE s.id = UNHEX(?) AND (SELECT COUNT(*) FROM ld_opus_station x WHERE x.process_id = p.id) = 1', [$id]); $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $after = ['stations' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station'), 'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'), 'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step')];
    echo 'Nachher in den Opus-Tabellen: ' . json_encode($after) . (isset($before) && $after === $before ? ' (wie vorher)' : ' ABWEICHUNG') . PHP_EOL;
}
echo "$ok ok, $bad Fehler\n";
exit($bad ? 1 : 0);
