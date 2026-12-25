<?php
// Shop-Test „Produktionsweg“ (Vertrag 0.31): Weg lesen, Vorschau, speichern, Stufen und Rechte, Anweisungen, Abweichungen von der
// Bestellung, Ereignisse, Sammelform, mehrere Arbeitsgänge verlegen, Station abschalten, Umleiten behält den Plan, Migration.
// Läuft nur gegen eine Testdatenbank (Name endet auf _test, Kopie aus einem Dump): Der Test schaltet fremde Prozesse, Stationen und
// Regeln dort ab und räumt nicht auf. Ereignisse gehen an einen eigenen Dispatcher, nichts an Ordo, Vectura oder Flows.
// Antworten und Ereignisse landen in /tmp/opus-out-route (Prüfung gegen docs/contract mit check-output.py).
//
// Aufruf: bash .github/scripts/wttest.sh ProductionRouteShopTest   (aus dem Worktree, ohne den Hauptordner zu wechseln)
declare(strict_types=1);

use Lohndruckerei\Opus\Document\JobTicketData;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Migration\Migration1796002700OpusProductionRoute;
use Lohndruckerei\Opus\Routing\MachineChooser;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\Route\RelocateService;
use Lohndruckerei\Opus\Service\Route\RouteAccess;
use Lohndruckerei\Opus\Service\Route\RoutePlanner;
use Lohndruckerei\Opus\Service\Route\RouteService;
use Lohndruckerei\Opus\Service\SettingTypeService;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\GangSubscriber;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\EventDispatcher\EventDispatcher;

set_exception_handler(function (\Throwable $e): void {
    echo 'FEHLER Abbruch: ' . $e->getMessage() . ' ' . (method_exists($e, 'getMeta') ? json_encode($e->getMeta(), JSON_UNESCAPED_UNICODE) : '') . PHP_EOL . $e->getTraceAsString() . PHP_EOL;
    exit(1);
});
chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create('prod', false, $classLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);
if (!str_ends_with((string) $conn->fetchOne('SELECT DATABASE()'), '_test')) {
    echo 'FEHLER nur gegen eine Testdatenbank (…_test)' . PHP_EOL;
    exit(9);
}

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . substr((string) json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 1500)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$fails = function (callable $fn): ?array {
    try { $fn(); } catch (\Lohndruckerei\Opus\Service\OpusException $e) { return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'detail' => $e->getMessage(), 'meta' => $e->getMeta()]; }
    return null;
};
$out = '/tmp/opus-out-route/';
@mkdir($out, 0777, true);
array_map('unlink', glob($out . '*') ?: []);
$dump = function (string $def, string $name, mixed $data) use ($out): void { file_put_contents($out . $def . '--' . $name . '.json', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); };
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

// --- Migration: Vorgaben, zweimal ausführbar, überschreibt nichts
(new Migration1796002700OpusProductionRoute())->update($conn);
$levels = fn () => $conn->fetchAllKeyValue('SELECT name, route_level FROM ld_opus_process ORDER BY position, name');
$report = fn () => $conn->fetchAllKeyValue('SELECT `key`, report_deviation FROM ld_opus_setting_type ORDER BY `key`');
echo 'Vorgaben: ' . json_encode([$levels(), $report()], JSON_UNESCAPED_UNICODE) . PHP_EOL;
$conn->executeStatement("UPDATE ld_opus_process SET route_level = 'full' WHERE name = 'Verpackung'");
$first = [$levels(), $report()];
(new Migration1796002700OpusProductionRoute())->update($conn);
$check([$levels(), $report()] === $first && ($first[0]['Verpackung'] ?? null) === 'full', 'Migration ein zweites Mal: Werte des Benutzers bleiben');
$check(count(array_intersect_key($first[1], ['print_marks' => 1, 'cut_marks' => 1])) === 2, 'Druckmarken und Schneidmarken angelegt', $first[1]);

// --- Fremdes abschalten (nur Testdatenbank)
$conn->executeStatement('UPDATE ld_opus_routing_rule SET active = 0');
$conn->executeStatement('UPDATE ld_opus_process SET active = 0');
$conn->executeStatement("UPDATE ld_opus_station SET active = 0, code = CONCAT('alt_', LEFT(LOWER(HEX(id)), 20))");

// Dienste mit eigenem Dispatcher und eigener Zuordnung (statt Ordo)
$ordo = new class() {
    public array $assigned = [];
    public array $workspaces = [];
    public array $stations = [];
    public function station(string $id): ?array { return $this->stations[$id] ?? null; }
    public function isConfigured(): bool { return true; }
    private static function row(array $ids, bool $edit): array { return ['id' => str_repeat('e', 32), 'typeKey' => 'opus.station', 'edit' => $edit, 'config' => ['opusStationIds' => $ids]]; }
    public function stationsOfUser(string $userId): array { return [self::row($this->assigned, true)]; }
    public function stationsWithWorkspace(string $plugin): array { return [self::row($this->workspaces, true)]; }
};
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$o = $c->get(StepService::class);
$actors = $prop($o, 'actorResolver');
$access = new StationAccess($conn, $ordo);
$routeAccess = new RouteAccess($conn, $access);
$jobRepo = $c->get('ld_opus_job.repository');
$stepRepo = $c->get('ld_opus_job_step.repository');
$gangReader = new GangReader($conn, $jobRepo, $access);
$stationReader = new StationReader($conn, $access, $actors);
$or = $c->get(JobReader::class);
$reader = new JobReader($jobRepo, $actors, $stationReader, $conn, $access, $prop($or, 'settingCatalog'), $prop($or, 'checklistResolver'), $gangReader, $routeAccess);
$builder = new StepEventBuilder($gangReader);
$engine = $c->get(RoutingEngine::class);
$chooser = $prop($o, 'machineChooser');
$steps = new StepService($stepRepo, $jobRepo, $c->get('ld_opus_log.repository'), $reader, $actors, $conn, $dispatcher, $access, $engine, $chooser, $prop($o, 'checklistResolver'), $builder);
$jobService = new JobService($jobRepo, $actors, $conn, $dispatcher, $engine);
$gangs = new GangService($conn, $gangReader, $steps, $builder, $actors, $access, $dispatcher);
$dispatcher->addSubscriber(new GangSubscriber($gangs, $gangReader, new \Psr\Log\NullLogger()));
$planner = new RoutePlanner($conn, $chooser, $engine, $jobService, $access);
$routes = new RouteService($jobRepo, $stepRepo, $conn, $planner, $routeAccess, $steps, $reader, $stationReader, $gangReader, $gangs, $actors);
$relocate = new RelocateService($conn, $planner, $routes, $routeAccess, $steps, $builder, $reader, $stationReader, $gangReader, $gangs, $actors);
$check($c->get(RouteService::class) instanceof RouteService && $c->get(RelocateService::class) instanceof RelocateService
    && $c->get(\Lohndruckerei\Opus\Controller\Admin\OpusRouteController::class) !== null, 'Dienste und Controller im Container');
$router = $c->get('router')->getRouteCollection();
$check(count(array_filter(['job.route', 'job.route.save', 'job.route.preview', 'station.relocate-preview', 'station.relocate'], fn ($r) => $router->get('api.action.ld-opus.' . $r) !== null)) === 5, 'fünf neue API-Routen');

$userId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` ORDER BY admin DESC, created_at LIMIT 1');
$as = function (array $privileges, bool $isAdmin = false) use ($userId): Context {
    $s = new AdminApiSource($userId);
    $s->setIsAdmin($isAdmin);
    $s->setPermissions($privileges);
    return new Context($s);
};
$admin = $as([], true);
$worker = $as(['ld_opus.viewer', 'ld_opus.worker', 'ld_opus.route']);
$chef = $as(['ld_opus.viewer', 'ld_opus.route_all']);
$viewer = $as(['ld_opus.viewer']);
$assign = function (string ...$ids) use ($ordo, $access): void { $ordo->assigned = $ids; $access->reset(); };

// --- Einrichtung
$types = $c->get(SettingTypeService::class);
$procs = $c->get(ProcessService::class);
$stations = $c->get(StationService::class);
$ruleService = $c->get(RoutingRuleService::class);
$opt = fn (string $k, string $n) => ['key' => $k, 'name' => ['de-DE' => $n, 'en-GB' => null], 'active' => true];
$types->create(['key' => 'zr_mode', 'name' => ['de-DE' => 'ZR Druckmodus', 'en-GB' => 'ZR print mode'], 'kind' => 'select', 'options' => [$opt('4c', '4C'), $opt('ws_4c', 'Weiß + 4C')]], $admin);
$types->create(['key' => 'zr_lam', 'name' => ['de-DE' => 'ZR Laminat', 'en-GB' => 'ZR laminate'], 'kind' => 'select', 'options' => [$opt('matt', '3J matt'), $opt('glanz', '3J glänzend')], 'reportDeviation' => true], $admin);
$types->create(['key' => 'zr_mat', 'name' => ['de-DE' => 'ZR Material', 'en-GB' => 'ZR material'], 'kind' => 'text', 'reportDeviation' => true], $admin);
$p = [];
foreach (['rip' => ['ZR RIP', 'full', ['zr_mat']], 'druck' => ['ZR Druck', 'open_steps', ['zr_mode', 'zr_mat', 'cut_marks']], 'lam' => ['ZR Laminieren', 'open_steps', ['zr_lam']],
    'schn' => ['ZR Schneiden', 'open_steps', ['cut_marks']], 'vers' => ['ZR Verpackung', 'view', []]] as $k => [$name, $level, $fields]) {
    $p[$k] = $procs->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9700 + 10 * count($p), 'mode' => in_array($k, ['lam', 'schn'], true) ? 'rule' : 'required', 'routeLevel' => $level, 'fields' => $fields], $admin)['id'];
}
$s = [];
$mk = function (string $k, string $name, string $proc, array $more = []) use (&$s, &$p, $stations, $admin): void {
    $s[$k] = $stations->create(['name' => $name, 'shortName' => 'ZR' . strtoupper($k[0]), 'position' => 9700 + count($s), 'processId' => $p[$proc]] + $more, $admin)['id'];
};
$one = fn (string ...$v) => ['values' => $v];
$mk('rip', 'ZR Rip', 'rip', ['gangs' => true]);
$mk('a', 'ZR Mimaki A', 'druck', ['gangs' => true, 'capabilities' => ['zr_mode' => $one('4c')], 'defaults' => ['zr_mode' => '4c']]);
$mk('b', 'ZR Mimaki B', 'druck', ['gangs' => true, 'capabilities' => ['zr_mode' => $one('4c')]]);
$mk('d', 'ZR Mimaki D', 'druck', ['gangs' => true, 'capabilities' => ['zr_mode' => $one('4c', 'ws_4c')]]);
$mk('l', 'ZR Laminator', 'lam');
$mk('w', 'ZR Wild', 'schn', ['defaults' => ['cut_marks' => 'wild_dots']]);
$mk('v', 'ZR Verpackung', 'vers', ['shipping' => true]);
$ordo->workspaces = array_values(array_diff_key($s, ['b' => 1]));
$cond = fn (string $group, string $value) => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => $group, 'operator' => 'in', 'values' => [$value]]]];
$rule = fn (string $name, ?array $conditions, array $actions, int $prio) => $ruleService->create(['name' => $name, 'description' => 'Test 0.31', 'priority' => $prio, 'active' => true, 'conditions' => $conditions, 'actions' => $actions], $admin)['id'];
$rule('ZR Material', null, array_map(fn ($k) => ['type' => 'setSettingFromOrder', 'processId' => $p[$k], 'settingKey' => 'zr_mat', 'source' => ['type' => 'material']], ['rip', 'druck']), 50);
$rule('ZR Laminat', $cond('laminat', 'matt'), [['type' => 'addProcess', 'processId' => $p['lam']], ['type' => 'setSettingFromOrder', 'processId' => $p['lam'], 'settingKey' => 'zr_lam', 'source' => ['type' => 'option', 'group' => 'laminat']]], 40);
$rule('ZR Schnitt', $cond('schnitt', 'ja'), [['type' => 'addProcess', 'processId' => $p['schn']]], 30);
$conn->executeStatement('UPDATE ld_opus_process SET default_station_id = UNHEX(?) WHERE id = UNHEX(?)', [$s['a'], $p['druck']]);

// Jobs auf kopierten Bestellpositionen einer Bestellung
$src = $conn->fetchAssociative("SELECT LOWER(HEX(oli.order_id)) oid, LOWER(HEX(oli.id)) id FROM order_line_item oli JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.version_id
    WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND oli.parent_id IS NULL ORDER BY oli.created_at DESC LIMIT 1", [Defaults::LIVE_VERSION]);
if ($src === false) { echo 'FEHLER keine Bestellposition in der Testdatenbank' . PHP_EOL; exit(1); }
$cols = $conn->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_line_item' AND EXTRA NOT LIKE '%GENERATED%' AND EXTRA NOT LIKE '%auto_increment%'");
$pos = 900;
$job = function (string $laminate = 'matt', string $cut = 'ja') use (&$pos, $conn, $cols, $src, $jobService): string {
    $id = Uuid::randomHex();
    ++$pos;
    $payload = json_encode(['ldMensura' => ['schema' => 1, 'calculation' => 'zr', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zr-folie', 'name' => 'ZR Folie weiß'],
        'format' => ['width' => 80, 'height' => 80, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1, 'area' => ['total' => 3.2],
        'options' => [['group' => 'laminat', 'groupName' => 'Laminat', 'value' => $laminate, 'valueName' => 'Laminat ' . $laminate], ['group' => 'schnitt', 'groupName' => 'Schnitt', 'value' => $cut, 'valueName' => $cut]]]]);
    $select = array_map(fn ($c) => match ($c) { 'id' => "UNHEX('$id')", 'position' => (string) $pos, 'payload' => $conn->quote($payload), default => '`' . $c . '`' }, $cols);
    $conn->executeStatement(sprintf('INSERT INTO order_line_item (`%s`) SELECT %s FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', implode('`,`', $cols), implode(',', $select)), [$src['id'], Defaults::LIVE_VERSION]);
    return (string) $jobService->createForLineItem($id, Context::createDefaultContext(), 'ZR Test', 'Test Produktionsweg');
};
$at = fn (array $route, string $proc) => array_values(array_filter($route['steps'], fn ($x) => ($x['process']['id'] ?? null) === $p[$proc] && $x['state'] !== 'done'))[0] ?? null;
$field = fn (?array $step, string $key) => array_column($step['fields'] ?? [], null, 'key')[$key] ?? null;
$machine = function (?array $step, string $k) use (&$s): ?array { return array_values(array_filter($step['machines'] ?? [], fn ($m) => $m['station']['id'] === $s[$k]))[0] ?? null; };
// alle wartenden Schritte unverändert, mit Änderungen je Prozess
$write = function (array $route, array $changes = []) use ($p): array {
    $list = [];
    foreach ($route['steps'] as $x) {
        if ($x['status'] !== 'waiting') { continue; }
        $k = array_search($x['process']['id'], $p, true);
        $list[] = ['id' => $x['id']] + ($changes[$k] ?? []);
    }
    return ['expectedRevision' => $route['job']['revision'], 'steps' => $list];
};
$take = function (string $name = '') use (&$events): array { $r = array_values(array_filter($events, fn ($e) => $name === '' || $e->getName() === $name)); return $r; };
$opus = fn ($e) => $e->getValues()['opus'];
$n = 0;
$dumpEvents = function () use (&$events, &$n, $dump, $opus): void {
    foreach ($events as $e) {
        if (in_array($e->getName(), ['opus.route.changed', 'opus.order.deviation_changed'], true)) { $dump('event', 'e' . ++$n, $opus($e)); }
    }
    $events = [];
};
$logCount = fn (string $jobId) => (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'route.changed'", [$jobId]);

try {
    // --- 1. Lesen
    $j1 = $job();
    $r = $routes->read($j1, $admin);
    $dump('routeResponse', 'lesen', $r);
    $names = array_map(fn ($x) => $x['process']['label'], $r['steps']);
    $check($names === ['ZR RIP', 'ZR Druck', 'ZR Laminieren', 'ZR Schneiden', 'ZR Verpackung'], 'Weg in Reihenfolge', $names);
    $check(array_column($r['steps'], 'state') === ['current', 'planned', 'planned', 'planned', 'planned'], 'RIP ist aktuell, Rest geplant', array_column($r['steps'], 'state'));
    $check($r['suggestion']['matches'] === true && $r['warnings'] === array_values(array_filter($r['warnings'], fn ($w) => !$w['confirm'])), 'frischer Job entspricht dem Vorschlag, nichts zu bestätigen', [$r['suggestion'], $r['warnings']]);
    $druck = $at($r, 'druck');
    $check(array_column($druck['fields'], 'key') === ['zr_mode', 'zr_mat', 'cut_marks'], 'Felder des Prozesses in ihrer Reihenfolge', array_column($druck['fields'], 'key'));
    $check(($druck['station']['id'] ?? null) === $s['a'] && $machine($druck, 'a')['selected'] && $machine($druck, 'a')['suggested'] && count($druck['machines']) === 3, 'Maschinen: A gewählt und vorgeschlagen, drei zur Wahl', $druck['machines']);
    $check(($machine($druck, 'b')['issues'][0]['code'] ?? null) === 'without_workspace', 'Mimaki B: keinem Arbeitsplatz zugeordnet', $machine($druck, 'b'));
    $check($at($r, 'vers')['allowedChanges'] === ['instruction'] && $at($r, 'vers')['machines'] === [], 'Verpackung: nur Anweisung', $at($r, 'vers'));
    $check($at($r, 'rip')['allowedChanges'] === ['station', 'settings', 'instruction'], 'aktueller Schritt: nicht verschieben oder weglassen', $at($r, 'rip')['allowedChanges']);

    // --- 2. Vorschau: Weiß gesetzt
    $body = $write($r, ['druck' => ['settings' => ['zr_mode' => 'ws_4c']]]);
    $rev = $r['job']['revision'];
    $pv = $routes->preview($j1, $body, $admin);
    $dump('routeResponse', 'vorschau', $pv);
    $codes = array_column($pv['warnings'], 'code');
    $check(in_array('machine_unsuitable', $codes, true) && $machine($at($pv, 'druck'), 'a')['suitable'] === false && $machine($at($pv, 'druck'), 'd')['suggested'] === true,
        'Vorschau: Mimaki A kann Weiß nicht, D wird vorgeschlagen', $pv['warnings']);
    $check($machine($at($pv, 'druck'), 'a')['issues'][0]['message'] === 'ZR Mimaki A kann „Weiß + 4C“ nicht.', 'Satz aus den Namen der Einrichtung', $machine($at($pv, 'druck'), 'a')['issues']);
    $check($routes->read($j1, $admin)['job']['revision'] === $rev && $logCount($j1) === 0 && $take('opus.route.changed') === [], 'Vorschau ändert nichts');

    // --- 3. Speichern: unpassend ohne Bestätigung 409, mit D, Anweisungen
    $err = $fails(fn () => $routes->save($j1, $body, $admin));
    $check(($err['code'] ?? null) === 'OPUS__ROUTE_CONFIRMATION_REQUIRED' && $err['status'] === 409 && $err['meta']['warnings'] !== [], 'unpassende Maschine ohne Bestätigung → 409', $err);
    $events = [];
    $body = ['instruction' => 'Kunde holt um 15 Uhr ab.', 'reason' => 'Test'] + $write($r, ['druck' => ['stationId' => $s['d'], 'settings' => ['zr_mode' => 'ws_4c', 'cut_marks' => 'wild_dots'], 'instruction' => 'Weiß zweimal drucken.']]);
    $saved = $routes->save($j1, $body, $admin);
    $dump('routeResponse', 'gespeichert', $saved);
    $druck = $at($saved, 'druck');
    $check($druck['station']['id'] === $s['d'] && $field($druck, 'zr_mode')['value'] === 'ws_4c' && $field($druck, 'zr_mode')['origin']['type'] === 'manual' && $field($druck, 'zr_mode')['origin']['by'] !== null,
        'gespeichert: Mimaki D, Weiß von Hand mit Name', $druck);
    $check($field($druck, 'zr_mat')['origin']['type'] === 'rule', 'Material behält die Herkunft Regel', $field($druck, 'zr_mat'));
    $check($saved['instruction']['text'] === 'Kunde holt um 15 Uhr ab.' && $druck['instruction']['text'] === 'Weiß zweimal drucken.', 'beide Anweisungen');
    $check($saved['job']['revision'] === $rev + 1 && $logCount($j1) === 1, 'ein Stand, ein Protokolleintrag');
    $log = $conn->fetchAssociative("SELECT old_value, new_value, reason FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'route.changed'", [$j1]);
    echo 'Protokoll: ' . $log['old_value'] . ' → ' . $log['new_value'] . PHP_EOL;
    $ev = $take('opus.route.changed');
    $check(count($ev) === 1 && $take() === $ev, 'genau ein Ereignis opus.route.changed', array_map(fn ($e) => $e->getName(), $events));
    $rt = $opus($ev[0])['route'] ?? null;
    $check($rt !== null && $rt['changedStepIds'] === [$druck['id']] && $rt['stationChanged'] && $rt['settingsChanged'] && $rt['instructionChanged'] && !$rt['orderChanged'] && !$rt['orderDeviation'] && $rt['revision'] === $rev + 1, 'Ereignis nennt die Änderungen', $rt);
    $check(!str_contains(json_encode($opus($ev[0]), JSON_UNESCAPED_UNICODE), 'zweimal') && !str_contains(json_encode($opus($ev[0]), JSON_UNESCAPED_UNICODE), '15 Uhr'), 'Anweisungen stehen nie im Ereignis');
    $dumpEvents();

    // --- 4. nichts geändert; alter Stand; fehlender Schritt; Verpackung
    $routes->save($j1, $write($saved), $admin);
    $check($routes->read($j1, $admin)['job']['revision'] === $rev + 1 && $events === [] && $logCount($j1) === 1, 'ohne Änderung: kein Stand, kein Protokoll, kein Ereignis');
    $err = $fails(fn () => $routes->save($j1, ['expectedRevision' => $rev] + $write($saved), $admin));
    $check(($err['code'] ?? null) === 'OPUS__JOB_CHANGED' && $err['status'] === 409, 'alter Stand → 409', $err['code'] ?? null);
    $short = $write($saved); array_splice($short['steps'], 2, 1);
    $err = $fails(fn () => $routes->save($j1, $short, $admin));
    $check(($err['status'] ?? null) === 422 && str_contains(json_encode($err, JSON_UNESCAPED_UNICODE), 'ZR Laminieren'), 'fehlender Schritt → 422 mit Name', $err);
    $err = $fails(fn () => $routes->save($j1, $write($saved, ['vers' => ['drop' => true]]), $admin));
    $check(($err['status'] ?? null) === 422, 'Verpackung weglassen → 422', $err);
    $err = $fails(fn () => $routes->save($j1, $write($saved, ['rip' => ['drop' => true]]), $admin));
    $check(($err['status'] ?? null) === 422, 'aktuellen Schritt weglassen → 422', $err);
    $err = $fails(fn () => $routes->save($j1, $write($saved, ['druck' => ['stationId' => $s['l']]]), $admin));
    $check(($err['status'] ?? null) === 422, 'Station eines anderen Prozesses → 422', $err);
    $err = $fails(fn () => $routes->save($j1, $write($saved, ['druck' => ['settings' => ['zr_mode' => 'gibtsnicht']]]), $admin));
    $check(($err['status'] ?? null) === 422, 'unbekannter Wert → 422', $err);
    $last = $write($saved); $last['steps'][] = array_splice($last['steps'], 1, 1)[0];
    $err = $fails(fn () => $routes->save($j1, $last, $admin));
    $check(($err['status'] ?? null) === 422, 'Schritt hinter die Verpackung → 422', $err);

    // --- 5. Zurück auf Vorschlag
    $check($saved['suggestion']['matches'] === false && $saved['suggestion']['steps'] !== [], 'Vorschlag weicht ab', $saved['suggestion']);
    $back = $routes->save($j1, json_decode(json_encode(['expectedRevision' => $saved['job']['revision'], 'steps' => $saved['suggestion']['steps']]), true), $admin);
    $druck = $at($back, 'druck');
    $check($back['suggestion']['matches'] === true && $druck['station']['id'] === $s['a'] && $druck['instruction'] !== null && ($field($druck, 'zr_mode')['value'] ?? null) === '4c', 'zurück auf Vorschlag: A mit Vorgabe 4C, Anweisung bleibt', [$back['suggestion'], $druck['fields'], $druck['station']]);
    $dumpEvents();

    // --- 6. Abweichungen: Laminat geändert, Material an zwei Schritten, Schritt weggelassen und zurückgeholt
    $j2 = $job();
    $r = $routes->read($j2, $admin);
    $body = $write($r, ['lam' => ['settings' => ['zr_lam' => 'glanz']]]);
    $err = $fails(fn () => $routes->save($j2, $body, $admin));
    $dev = array_values(array_filter($err['meta']['warnings'] ?? [], fn ($w) => $w['code'] === 'order_deviation'));
    $check(count($dev) === 1 && $dev[0]['message'] === 'Bestellt ist „3J matt“, geplant „3J glänzend“. Der Auftrag läuft weiter, der Kundenservice bekommt einen Hinweis.', 'Laminat geändert: Warnung mit bestellt und geplant', $err);
    $sv = $routes->save($j2, $body + ['confirmedWarnings' => array_column($dev, 'key')], $admin);
    $dump('routeResponse', 'abweichung', $sv);
    $check(($field($at($sv, 'lam'), 'zr_lam')['deviation']['orderedLabel'] ?? null) === '3J matt', 'Feld zeigt den bestellten Wert', $field($at($sv, 'lam'), 'zr_lam'));
    $ev = $take('opus.order.deviation_changed');
    $d = $opus($ev[0] ?? null ?: throw new RuntimeException('kein Ereignis deviation_changed'))['deviation'];
    $check(count($ev) === 1 && count($d['items']) === 1 && $d['items'][0]['key'] === 'option:laminat' && $d['items'][0]['ordered']['de-DE'] === '3J matt' && $d['items'][0]['changed']['de-DE'] === '3J glänzend' && $d['clearedKeys'] === [], 'Ereignis: Laminat bestellt → geändert', $d);
    $check(($opus($take('opus.route.changed')[0])['route']['orderDeviation'] ?? null) === true, 'route.orderDeviation true');
    $dumpEvents();
    $akte = $reader->job($j2, $admin);
    $dump('job', 'abweichung', $akte);
    $check($akte['orderDeviation'] === true && count($akte['orderDeviations']) === 1 && in_array('editRoute', $akte['allowedActions'], true), 'Akte: Abweichung und Aktion editRoute');
    $status = $c->get(JobStatusProvider::class)->forLineItems([$conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$j2])], Context::createDefaultContext());
    $check(str_contains(json_encode($status), 'option:laminat') && !str_contains(json_encode($status), '"instruction'), 'Lesedienst: Abweichung ja, Anweisung nie');
    // Anweisung allein ändert die Meldung nicht
    $sv = $routes->save($j2, ['expectedRevision' => $sv['job']['revision'], 'instruction' => 'nur Text'], $admin);
    $check($take('opus.order.deviation_changed') === [] && count($take('opus.route.changed')) === 1, 'nur Anweisung: keine neue Meldung zur Abweichung');
    $dumpEvents();
    // Material an RIP und Druck: eine Meldung
    $body = $write($sv, ['rip' => ['settings' => ['zr_mat' => 'Folie transparent']], 'druck' => ['settings' => ['zr_mat' => 'Folie transparent']]]);
    $body['confirmedWarnings'] = array_column($routes->preview($j2, $body, $admin)['warnings'], 'key');
    $sv = $routes->save($j2, $body, $admin);
    $items = $opus($take('opus.order.deviation_changed')[0])['deviation']['items'];
    $check(array_column($items, 'key') === ['material', 'option:laminat'] || array_column($items, 'key') === ['option:laminat', 'material'], 'gleiches Material an zwei Schritten ist eine Meldung', $items);
    $dumpEvents();
    // Laminieren weglassen: „entfällt“, zurückholen: Laminat wieder glänzend
    $body = $write($sv, ['lam' => ['drop' => true]]);
    $pv = $routes->preview($j2, $body, $admin);
    $check(in_array('step_dropped', array_column($pv['warnings'], 'code'), true), 'bestellten Schritt weglassen: Warnung', $pv['warnings']);
    $sv = $routes->save($j2, $body + ['confirmedWarnings' => array_column($pv['warnings'], 'key')], $admin);
    $dump('routeResponse', 'weggelassen', $sv);
    $lam = $at($sv, 'lam');
    $check($lam['state'] === 'dropped' && $lam['status'] === 'skipped' && $lam['allowedChanges'] === ['restore'], 'Laminieren weggelassen, zurückholbar', $lam);
    $items = array_column($opus($take('opus.order.deviation_changed')[0])['deviation']['items'], null, 'key');
    $check(($items['option:laminat']['changed']['de-DE'] ?? null) === 'entfällt', 'Laminat: entfällt', $items);
    $check($take('opus.step.skipped') === [] && ($opus($take('opus.route.changed')[0])['route']['droppedStepIds'] ?? null) === [$lam['id']], 'Weglassen: nur opus.route.changed');
    $dumpEvents();
    $body = $write($sv); array_splice($body['steps'], 2, 0, [['id' => $lam['id'], 'drop' => false, 'settings' => ['zr_lam' => 'matt']]]);
    $sv = $routes->save($j2, $body, $admin);
    $lam = $at($sv, 'lam');
    $d = $opus($take('opus.order.deviation_changed')[0])['deviation'];
    $check($lam['state'] === 'planned' && $field($lam, 'zr_lam')['origin']['type'] === 'rule' && $d['clearedKeys'] === ['option:laminat'], 'zurückgeholt und wie bestellt: Meldung zurückgenommen, Herkunft Regel', [$d, $field($lam, 'zr_lam')]);
    $check(array_map(fn ($x) => $x['process']['label'], $sv['steps']) === $names, 'Reihenfolge nach dem Zurückholen', array_map(fn ($x) => $x['process']['label'], $sv['steps']));
    $dumpEvents();
    // Abbruch: Abweichung hinfällig
    $steps->cancelJob($j2, 'order_cancelled', 'Test', Actor::system(), null, Context::createDefaultContext());
    $d = $opus($take('opus.order.deviation_changed')[0] ?? throw new RuntimeException('kein Ereignis beim Abbruch'))['deviation'];
    $check($d['items'] === [] && $d['clearedKeys'] === ['material'], 'Abbruch: Abweichung hinfällig', $d);
    $dumpEvents();

    // --- 7. Schritt hinzufügen (nicht bestellt), umordnen, Schneiden ohne Einstellung weglassen
    $j3 = $job('ohne', 'ja');
    $r = $routes->read($j3, $admin);
    $check($at($r, 'lam') === null && in_array($p['lam'], array_map(fn ($a) => $a['process']['id'], $r['addable']), true), 'ohne Laminat: Laminieren lässt sich hinzufügen');
    $body = $write($r); array_splice($body['steps'], 3, 0, [['ref' => 'neu-1', 'processId' => $p['lam'], 'settings' => ['zr_lam' => 'matt'], 'instruction' => 'bitte matt']]);
    $pv = $routes->preview($j3, $body, $admin);
    $dump('routeResponse', 'vorschau-neu', $pv);
    $new = array_values(array_filter($pv['steps'], fn ($x) => $x['ref'] === 'neu-1'))[0] ?? null;
    $check($new !== null && $new['id'] === null && $new['station']['id'] === $s['l'] && in_array('order_unusual', array_column($pv['warnings'], 'code'), true), 'Vorschau: neuer Schritt mit Maschine, ungewöhnliche Reihenfolge als Hinweis', [$new['station'] ?? null, $pv['warnings']]);
    $sv = $routes->save($j3, $body + ['confirmedWarnings' => array_column($pv['warnings'], 'key')], $admin);
    $items = $opus($take('opus.order.deviation_changed')[0])['deviation']['items'];
    $check(count($items) === 1 && $items[0]['ordered']['de-DE'] === 'nicht bestellt' && $items[0]['changed']['de-DE'] === '3J matt', 'zusätzlicher Schritt: nicht bestellt → 3J matt', $items);
    $check($at($sv, 'lam')['origin'] === 'manual' && count($opus($take('opus.route.changed')[0])['route']['addedStepIds']) === 1, 'neuer Schritt von Hand');
    $dumpEvents();
    $body = $write($sv, ['schn' => ['drop' => true]]);
    $sv = $routes->save($j3, $body + ['confirmedWarnings' => array_column($routes->preview($j3, $body, $admin)['warnings'], 'key')], $admin);
    $items = array_column($opus($take('opus.order.deviation_changed')[0])['deviation']['items'], null, 'key');
    $check(($items['step:' . $p['schn']]['ordered']['de-DE'] ?? null) === 'bestellt' && $items['step:' . $p['schn']]['changed']['de-DE'] === 'entfällt', 'Schneiden: bestellt → entfällt', $items);
    $dumpEvents();
    $j4 = $job();
    $r = $routes->read($j4, $admin);
    $body = $write($r); [$body['steps'][2], $body['steps'][3]] = [$body['steps'][3], $body['steps'][2]];
    $sv = $routes->save($j4, $body, $admin);
    $check(array_map(fn ($x) => $x['process']['label'], $sv['steps']) === ['ZR RIP', 'ZR Druck', 'ZR Schneiden', 'ZR Laminieren', 'ZR Verpackung'] && $opus($take('opus.route.changed')[0])['route']['orderChanged'] === true
        && $take('opus.order.deviation_changed') === [], 'umordnen: gespeichert, keine Abweichung', array_map(fn ($x) => $x['process']['label'], $sv['steps']));
    $dumpEvents();

    // --- 8. Stufen und Rechte
    $r = $routes->read($j4, $viewer);
    $dump('routeResponse', 'nur-ansehen', $r);
    $check($r['access']['level'] === 'view' && $r['access']['reason'] !== null && $r['addable'] === [] && $r['suggestion']['steps'] === [] && array_filter($r['steps'], fn ($x) => $x['allowedChanges'] !== []) === [], 'nur Leserecht: ansehen', $r['access']);
    $err = $fails(fn () => $routes->save($j4, ['expectedRevision' => $r['job']['revision'], 'instruction' => 'x'], $viewer));
    $check(($err['code'] ?? null) === 'OPUS__ROUTE_NOT_ALLOWED' && $err['status'] === 403, 'nur Leserecht speichert → 403', $err);
    $check($routes->read($j4, $chef)['access'] === ['level' => 'full', 'stationName' => null, 'reason' => null], 'route_all: ganzer Weg ohne eigene Station');
    $assign($s['rip']);
    $a = $routes->read($j4, $worker)['access'];
    $check($a['level'] === 'full' && $a['stationName'] === 'ZR Rip', 'am RIP: ganzer Weg', $a);
    $assign($s['a']);
    $r = $routes->read($j4, $worker);
    $dump('routeResponse', 'offene-schritte', $r);
    $check($r['access']['level'] === 'open_steps' && $r['addable'] === [] && $r['suggestion']['steps'] === [], 'am Druck: offene Schritte, kein Vorschlag mit Umordnen', [$r['access'], $r['suggestion']]);
    $err = $fails(fn () => $routes->save($j4, $write($r, ['lam' => ['drop' => true]]), $worker));
    $check(($err['status'] ?? null) === 403 && $err['detail'] === 'An „ZR Mimaki A“ lassen sich Maschine, Einstellungen und Anweisungen ändern, aber keine Schritte weglassen.', 'am Druck weglassen → 403 mit Satz', $err);
    $sv = $routes->save($j4, $write($r, ['druck' => ['instruction' => 'vom Drucker']]), $worker);
    $check($at($sv, 'druck')['instruction']['text'] === 'vom Drucker', 'am Druck: Anweisung geht');
    $assign($s['v']);
    $a = $routes->read($j4, $worker)['access'];
    $check($a['level'] === 'view' && $a['reason'] === 'Hier nur ansehen: An „ZR Verpackung“ lässt sich der Weg nicht ändern.', 'Verpackung: nur ansehen mit Satz', $a);
    $assign($s['b']);
    $check($routes->read($j4, $worker)['access']['level'] === 'view', 'Station ohne Schritt dieses Jobs: nur ansehen');
    $stations->update($s['a'], ['routeLevel' => 'view'], $admin);
    $assign($s['a']);
    $check($routes->read($j4, $worker)['access']['level'] === 'view', 'eigene Stufe der Station geht vor');
    $stations->update($s['a'], ['routeLevel' => null], $admin);
    $dumpEvents();

    // --- 9. Laufzettel und Karte
    $sv = $routes->save($j4, ['expectedRevision' => $routes->read($j4, $admin)['job']['revision'], 'instruction' => 'Für alle'], $admin);
    $ticket = JobTicketData::build($reader->job($j4, $admin), null, null, 'de-DE', new DateTimeImmutable());
    $check(($ticket['instruction']['text'] ?? null) === 'Für alle' && in_array('vom Drucker', array_map(fn ($x) => $x['instruction']['text'] ?? null, $ticket['route']), true), 'Laufzettel: Kasten oben und Zeile am Schritt');
    $html = $c->get('twig')->render('@LdOpus/documents/job_ticket.html.twig', ['ldOpus' => $ticket, 'config' => ['documentNumber' => 'T', 'title' => 'T'], 'locale' => 'de-DE', 'context' => Context::createDefaultContext()]);
    $check(str_contains($html, 'Anweisung für alle Stationen') && str_contains($html, 'Anweisung: vom Drucker'), 'Laufzettel-Vorlage zeigt beide Anweisungen');
    $rip = $at($routes->read($j4, $admin), 'rip');
    $steps->start($rip['id'], 'waiting', $admin);
    $steps->finish($rip['id'], 'in_progress', null, $admin);
    $queue = $reader->queue($s['a'], [], $admin);
    $card = array_values(array_filter($queue['waiting'], fn ($q) => $q['job']['id'] === $j4))[0] ?? null;
    $dump('queueItem', 'karte', $card);
    $check(($card['instructions']['step']['text'] ?? null) === 'vom Drucker' && ($card['instructions']['job']['text'] ?? null) === 'Für alle' && $card['orderDeviation'] === false, 'Karte zeigt die Anweisungen', $card['instructions'] ?? null);
    $assign($s['rip']);
    $check($routes->read($j4, $worker)['access']['level'] === 'full', 'nach dem eigenen „Fertig“ am RIP weiter planbar');
    $events = [];

    // --- 10. aktueller Schritt wartet: andere Maschine → step.ready an der neuen; Umleiten behält den Plan
    $r = $routes->read($j4, $admin);
    $check($at($r, 'druck')['state'] === 'current', 'Druck ist dran');
    $sv = $routes->save($j4, $write($r, ['druck' => ['stationId' => $s['d'], 'settings' => ['zr_mode' => 'ws_4c']]]), $admin);
    $ready = $take('opus.step.ready');
    $check(count($ready) === 1 && $opus($ready[0])['stationId'] === $s['d'], 'Maschinenwechsel am aktuellen Schritt meldet opus.step.ready an der neuen', array_map(fn ($e) => $e->getName(), $events));
    $dumpEvents();
    $druckId = $at($sv, 'druck')['id'];
    $steps->start($druckId, 'waiting', $admin);
    $r = $routes->read($j4, $admin);
    $check($at($r, 'druck')['allowedChanges'] === ['instruction'], 'laufender Schritt: nur Anweisung');
    $err = $fails(fn () => $routes->save($j4, ['expectedRevision' => $r['job']['revision'], 'steps' => [['id' => $druckId, 'stationId' => $s['a']], ...$write($r)['steps']]], $admin));
    $check(($err['status'] ?? null) === 422, 'laufender Schritt an andere Maschine → 422', $err);
    $steps->finish($druckId, 'in_progress', null, $admin);
    $r = $routes->read($j4, $admin);
    $cur = $at($r, 'schn');
    $steps->start($cur['id'], 'waiting', $admin);
    $akte = $steps->reroute($cur['id'], 'in_progress', $reader->job($j4, $admin)['revision'], $s['d'], 'reprint', 'Neudruck', 'recommended', $admin);
    $newDruck = array_values(array_filter($akte['steps'], fn ($x) => ($x['process']['id'] ?? null) === $p['druck'] && $x['status'] === 'waiting'))[0] ?? null;
    $check(($newDruck['instruction']['text'] ?? null) === 'vom Drucker' && (array_column($newDruck['settings'], 'value', 'key')['zr_mode'] ?? null) === 'ws_4c', 'Umleiten zurück: Weiß und Anweisung kommen mit', $newDruck);
    $dump('job', 'umgeleitet', $akte);
    $dumpEvents();

    // --- 11. Sammelform
    [$g1, $g2] = [$job(), $job()];
    $gang = $gangs->create(['stationId' => $s['rip'], 'jobIds' => [$g1, $g2]], $admin)['gang'];
    $events = [];
    $r = $routes->read($g1, $admin);
    $dump('routeResponse', 'sammelform', $r);
    $check(($r['gang']['id'] ?? null) === $gang['id'] && count($r['gang']['jobs']) === 1 && $at($r, 'druck')['shared'] === true, 'Sammelform und gemeinsamer Schritt', $r['gang']);
    $body = $write($r, ['druck' => ['stationId' => $s['d']]]);
    $err = $fails(fn () => $routes->save($g1, $body, $admin));
    $check(($err['code'] ?? null) === 'OPUS__GANG_DECISION_REQUIRED' && ($err['meta']['stepId'] ?? null) === $at($r, 'druck')['id'], 'gemeinsamer Schritt ohne Angabe → 409', $err['code'] ?? $err);
    $err = $fails(fn () => $routes->save($g1, $body + ['gang' => ['scope' => 'gang', 'expectedRevision' => $r['gang']['revision'] + 5]], $admin));
    $check(($err['code'] ?? null) === 'OPUS__GANG_CHANGED', 'veraltete Sammelform → 409', $err['code'] ?? $err);
    $sv = $routes->save($g1, $body + ['gang' => ['scope' => 'gang', 'expectedRevision' => $r['gang']['revision']]], $admin);
    $check($at($sv, 'druck')['station']['id'] === $s['d'] && $at($routes->read($g2, $admin), 'druck')['station']['id'] === $s['d'] && count($take('opus.route.changed')) === 2 && $sv['gang']['revision'] > $r['gang']['revision'], 'für alle: beide Jobs auf D, je Job ein Ereignis', count($events));
    $dumpEvents();
    $sv = $routes->save($g1, $write($sv, ['druck' => ['instruction' => 'nur ich']]), $admin);
    $check($at($routes->read($g2, $admin), 'druck')['instruction'] === null, 'Anweisung ohne Angabe gilt nur für den eigenen Job');
    // ein nicht gemeinsamer Schritt bleibt frei: g2 lässt Laminieren an anderer Maschine? nur eine da → Reihenfolge der eigenen bleibt gemeinsam
    $assign($s['rip']);
    $dumpEvents();
    // gesammelt verlegen: nur zusammen
    $pv = $relocate->preview($s['d'], $admin);
    $dump('relocatePreview', 'sammelform', $pv);
    $ids = array_column($pv['steps'], null, 'stepId');
    $s1 = $at($routes->read($g1, $admin), 'druck')['id']; $s2 = $at($routes->read($g2, $admin), 'druck')['id'];
    $check(($ids[$s1]['gangId'] ?? null) === $gang['id'] && $ids[$s1]['suggestedStationId'] === $s['a'] && $ids[$s2]['suggestedStationId'] === $s['a'], 'Verlegen: Vorschlag A für beide Mitglieder', array_map(fn ($x) => [$x['gangId'], $x['suggestedStationId']], $ids));
    $mv = function (string $id, ?string $to, array $more = []) use (&$ids): array { return ['stepId' => $id, 'toStationId' => $to, 'expectedRevision' => $ids[$id]['revision']] + $more; };
    $res = $relocate->relocate($s['d'], ['moves' => [$mv($s1, $s['a'])]], $admin);
    $dump('relocateResponse', 'getrennt', $res);
    $check($res['results'][0]['result'] === 'gang_split', 'ein Mitglied allein → gang_split', $res);
    $res = $relocate->relocate($s['d'], ['moves' => [$mv($s1, $s['a']), $mv($s2, $s['a'])]], $admin);
    $check(array_column($res['results'], 'result') === ['moved', 'moved'] && ($gangReader->activeForJobs([$g1])[$g1]['gangId'] ?? null) === $gang['id'], 'beide zusammen: verlegt, Sammelform bleibt', $res);
    $dumpEvents();
    $r = $routes->read($g1, $admin);
    $sv = $routes->save($g1, $write($r, ['druck' => ['stationId' => $s['d']]]) + ['gang' => ['scope' => 'leave', 'expectedRevision' => $r['gang']['revision']]], $admin);
    $check($sv['gang'] === null && $at($sv, 'druck')['station']['id'] === $s['d'] && $at($routes->read($g2, $admin), 'druck')['station']['id'] === $s['a'], 'lösen: nur der eigene Job wechselt', $sv['gang']);
    $dumpEvents();

    // --- 12. mehrere verlegen: wartend, laufend, unpassend, später wählen; Abschalten
    [$k1, $k2, $k3] = [$job(), $job(), $job()];
    foreach ([$k1, $k2] as $k) { $rip = $at($routes->read($k, $admin), 'rip'); $steps->start($rip['id'], 'waiting', $admin); $steps->finish($rip['id'], 'in_progress', null, $admin); }
    $r = $routes->read($k2, $admin);
    $routes->save($k2, $write($r, ['druck' => ['instruction' => 'läuft mit']]), $admin);
    $steps->start($at($r, 'druck')['id'], 'waiting', $admin);
    $err = $fails(fn () => $stations->update($s['a'], ['active' => false], $admin));
    $check(($err['code'] ?? null) === 'OPUS__STATION_HAS_WORK' && $err['status'] === 409 && $err['meta']['openWork']['inProgress'] === 1, 'Abschalten mit offener Arbeit → 409 mit Zahlen', $err);
    $events = [];
    $pv = $relocate->preview($s['a'], $admin);
    $dump('relocatePreview', 'station-a', $pv);
    $ids = array_column($pv['steps'], null, 'stepId');
    $flags = array_column($pv['steps'], 'ready');
    $check($flags === array_merge(array_filter($flags), array_filter($flags, fn ($x) => !$x)), 'erst die, die dran sind');
    [$t1, $t2, $t3] = array_map(fn ($k) => $at($routes->read($k, $admin), 'druck')['id'], [$k1, $k2, $k3]);
    $res = $relocate->relocate($s['a'], ['moves' => [$mv($t1, null), $mv($t2, $s['a']), $mv($t3, $s['b'])]], $admin);
    $check(array_column($res['results'], 'result') === ['invalid_target', 'invalid_target', 'unsuitable'], 'kein Ziel obwohl dran, gleiche Station, unpassend', $res);
    $res = $relocate->relocate($s['a'], ['moves' => [['expectedRevision' => 99] + $mv($t1, $s['d'])]], $admin);
    $check($res['results'][0]['result'] === 'changed' && str_ends_with($res['results'][0]['message'], 'wurde gerade geändert, bitte noch einmal versuchen.'), 'alter Stand → changed', $res);
    $moves = [$mv($t1, $s['d']), $mv($t2, $s['d']), $mv($t3, null)];
    foreach ($ids as $id => $row) { if (!in_array($id, [$t1, $t2, $t3], true)) { $moves[] = $mv($id, $s['d']); } }
    $res = $relocate->relocate($s['a'], ['moves' => $moves], $admin);
    $dump('relocateResponse', 'verlegt', $res);
    $check(array_unique(array_column($res['results'], 'result')) === ['moved'] && array_sum($res['openWork']) === 0, 'alle verlegt, Station leer', $res);
    $check($at($routes->read($k1, $admin), 'druck')['id'] === $t1 && $at($routes->read($k1, $admin), 'druck')['station']['id'] === $s['d'], 'wartender Schritt behält seine ID');
    $x = $at($routes->read($k2, $admin), 'druck');
    $check($x['id'] !== $t2 && $x['station']['id'] === $s['d'] && ($x['instruction']['text'] ?? null) === 'läuft mit' && $take('opus.step.rerouted') !== [], 'laufender Schritt umgeleitet, Anweisung geht mit', $x);
    $check($at($routes->read($k3, $admin), 'druck')['station'] === null, 'kommender Schritt: Maschine später wählen');
    $dumpEvents();
    $check($fails(fn () => $stations->update($s['a'], ['active' => false], $admin)) === null, 'leere Station lässt sich abschalten');
    $assign($s['l']);
    $err = $fails(fn () => $relocate->preview($s['d'], $worker));
    $check(($err['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED' && $err['status'] === 403, 'fremde Station verlegen → 403', $err);
    $assign($s['d']);
    $check($fails(fn () => $relocate->preview($s['d'], $worker)) === null, 'eigene Station mit Stufe „offene Schritte“ → erlaubt');

    // --- 12b. Ersatz: Hinweis, wenn der Weg des ursprünglichen Jobs von Hand geändert war
    [$o1, $o2, $e1] = [$job(), $job(), $job()];
    $r = $routes->read($o1, $admin);
    $routes->save($o1, $write($r, ['schn' => ['settings' => ['cut_marks' => 'none']]]), $admin);
    $mark = function (string $original) use ($conn, $e1, $reader, $admin): array {
        $conn->executeStatement('UPDATE ld_opus_job SET replacement = ? WHERE id = UNHEX(?)', [json_encode(['source' => 'reprint', 'reason' => 'Test', 'quantity' => 1,
            'originalJob' => ['jobId' => $original, 'jobNumber' => 'X', 'status' => 'done'], 'requestedAt' => '2026-12-25T10:00:00+01:00']), $e1]);
        return $reader->job($e1, $admin)['replacement'];
    };
    $check($mark($o1)['originalRouteChanged'] === true && $mark($o2)['originalRouteChanged'] === false, 'Ersatz: originalRouteChanged nur bei von Hand geändertem Weg');
    $check(($field($at($routes->read($e1, $admin), 'schn'), 'cut_marks')['suggestion'] ?? null) === 'wild_dots', 'Ersatz: Vorschlag nach den heutigen Regeln');
    $dumpEvents();

    // --- 13. neue Station ist sofort wählbar
    $mk('n', 'ZR Mimaki Neu', 'druck', ['capabilities' => ['zr_mode' => $one('4c', 'ws_4c')]]);
    $x = $at($routes->read($k3, $admin), 'druck');
    $check($machine($x, 'n') !== null && $machine($x, 'a') === null, 'neue Station wählbar, abgeschaltete nicht mehr', array_column(array_column($x['machines'], 'station'), 'name'));

    // --- 13b. 0.32: aktuelle Konfiguration überall gleich
    $new = 'Folie transparent';
    $k1 = $job();
    $conn->executeStatement("UPDATE ld_opus_process SET checklist = ? WHERE id = UNHEX(?)", [json_encode([['key' => 'material', 'type' => 'material', 'label' => null, 'emptyLabel' => null, 'settingKey' => null, 'group' => null, 'hideIfEmpty' => false, 'rerouteProcessId' => null],
        ['key' => 'lam', 'type' => 'option', 'label' => null, 'emptyLabel' => null, 'settingKey' => null, 'group' => 'laminat', 'hideIfEmpty' => false, 'rerouteProcessId' => null]]), $p['druck']]);
    $prop($or, 'checklistResolver')->reset();
    $cardAt = fn (string $st, string $id, Context $ctx) => array_values(array_filter($reader->queue($st, [], $ctx)['waiting'], fn ($q) => $q['job']['id'] === $id))[0] ?? null;
    $old = $cardAt($s['rip'], $k1, $admin);
    $check($old['material'] === ['key' => 'zr-folie', 'label' => 'ZR Folie weiß', 'ordered' => null] && preg_match('/^[0-9a-f]{16}$/', $old['configurationVersion']) === 1, 'frischer Auftrag: Karte zeigt das bestellte Material', $old['material']);
    $check($cardAt($s['rip'], $k1, $admin)['configurationVersion'] === $old['configurationVersion']
        && array_column($reader->job($k1, $admin)['steps'], 'configurationVersion', 'id')[$old['stepId']] === $old['configurationVersion'], 'Kennwert bleibt gleich und ist in Akte und Karte derselbe');
    $save = function (string $id, array $changes, array $more = []) use ($routes, $write, $admin): array {
        $b = $write($routes->read($id, $admin), $changes) + $more;
        $b['confirmedWarnings'] = array_column($routes->preview($id, array_diff_key($b, ['gang' => 1]), $admin)['warnings'], 'key');
        try {
            return $routes->save($id, $b, $admin);
        } catch (\Lohndruckerei\Opus\Service\OpusException $e) {
            // Sammelform: Warnungen der anderen Mitglieder kommen erst beim Speichern
            $b['confirmedWarnings'] = array_column($e->getMeta()['warnings'] ?? throw $e, 'key');
            return $routes->save($id, $b, $admin);
        }
    };
    // nur am RIP geändert: Druck bekommt es mit, schon in der Vorschau
    $pv = $routes->preview($k1, $write($routes->read($k1, $admin), ['rip' => ['settings' => ['zr_mat' => $new]]]), $admin);
    $check($field($at($pv, 'druck'), 'zr_mat')['value'] === $new, 'Material am RIP geändert: Vorschau zeigt es auch am Druck', $field($at($pv, 'druck'), 'zr_mat'));
    $sv = $save($k1, ['rip' => ['settings' => ['zr_mat' => $new]], 'lam' => ['settings' => ['zr_lam' => 'glanz']]]);
    $check($field($at($sv, 'druck'), 'zr_mat')['value'] === $new && $field($at($sv, 'druck'), 'zr_mat')['origin']['type'] === 'manual', 'gespeichert: Druck hat das neue Material', $at($sv, 'druck')['fields']);
    $pr = $at($sv, 'druck')['station']['id'];
    $assign($pr);
    // veralteter Stand
    $err = $fails(fn () => $steps->start($old['stepId'], 'waiting', $admin, $old['configurationVersion']));
    $check(($err['code'] ?? null) === 'OPUS__CONFIGURATION_CHANGED' && $err['status'] === 409 && ($err['meta']['job']['configuration'] ?? []) !== [], 'Start mit altem Stand → 409 mit neuer Akte', $err['code'] ?? $err);
    $err = $fails(fn () => $steps->finish($old['stepId'], 'waiting', null, $admin, null, $old['configurationVersion']));
    $check(($err['code'] ?? null) === 'OPUS__CONFIGURATION_CHANGED', 'direkt „Fertig“ mit altem Stand → 409', $err['code'] ?? $err);
    $check($conn->fetchOne('SELECT status FROM ld_opus_job_step WHERE id = UNHEX(?)', [$old['stepId']]) === 'waiting', 'nichts gestartet');
    $now = $cardAt($s['rip'], $k1, $admin);
    $work = fn () => array_values($c->get(JobStatusProvider::class)->forLineItems([$conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$k1])], Context::createDefaultContext()))[0]['currentWork'];
    $check($work() === null, 'wartender Schritt: currentWork null');
    $steps->start($now['stepId'], 'waiting', $admin, $now['configurationVersion']);
    $check(($work()['startedAt'] ?? null) !== null && array_key_exists('byName', $work()), 'laufender Schritt: currentWork nennt Zeit und Person', $work());
    $steps->finish($now['stepId'], 'in_progress', null, $admin, null, $old['configurationVersion']);
    $check(true, 'Start mit aktuellem Stand geht; „Fertig“ eines laufenden Schritts fragt nicht nach');
    // dieselben Werte auf Karte (nur ansehen), Akte, Laufzettel, Prüfliste
    $card = $cardAt($pr, $k1, $viewer);
    $dump('queueItem', 'konfiguration', $card);
    $check(($card['material']['label'] ?? null) === $new && $card['material']['ordered'] === 'ZR Folie weiß', 'Karte am Druck, nur ansehen: neues Material, „bestellt: ZR Folie weiß“', $card['material'] ?? null);
    $check((array_column($card['settings'], 'deviation', 'key')['zr_mat']['orderedLabel'] ?? null) === 'ZR Folie weiß', 'Einstellung auf der Karte nennt das Bestellte', $card['settings']);
    $akte = $reader->job($k1, $viewer);
    $dump('job', 'konfiguration', $akte);
    $rows = array_column($akte['configuration'], null, 'key');
    $check($rows['material']['value'] === $new && $rows['material']['ordered'] === 'ZR Folie weiß' && $rows['material']['by'] !== null, 'Akte: Material', $rows['material']);
    $check($rows['option:laminat']['value'] === '3J glänzend' && $rows['option:laminat']['ordered'] === 'Laminat matt' && !isset($rows['setting:zr_lam']), 'Akte: Laminat in der Zeile der Bestellung', $rows);
    $check($rows['format']['value'] === '80 × 80 mm' && $rows['quantity']['ordered'] === null && isset($rows['option:schnitt']) && $akte['lineItem']['material']['label'] === 'ZR Folie weiß', 'übrige Werte unverändert, lineItem bleibt die Bestellung', $rows);
    $ticket = array_column(JobTicketData::build($akte, null, null, 'de-DE', new \DateTimeImmutable())['configuration'], 'value', 'label');
    $check($ticket['Material'] === $new . ' (bestellt: ZR Folie weiß)' && $ticket['Laminat'] === '3J glänzend (bestellt: Laminat matt)', 'Laufzettel: dieselben Werte', $ticket);
    // 0.33: Änderungen und „Bestellt“ auf dem Laufzettel, veraltet nach einer Änderung
    $sheet = JobTicketData::build($akte, null, null, 'de-DE', new \DateTimeImmutable());
    $changes = array_column($sheet['changes'], null, 'label');
    $check(($changes['Material']['value'] ?? null) === $new && $changes['Material']['ordered'] === 'ZR Folie weiß' && $changes['Material']['by'] !== '' && $changes['Material']['at'] !== null
        && ($changes['Laminat']['ordered'] ?? null) === 'Laminat matt' && count($sheet['changes']) === 2, 'Laufzettel: jede Änderung einmal, mit jetzt, bestellt, wer, wann', $sheet['changes']);
    $check((array_column($sheet['ordered'], 'value', 'label')['Material'] ?? null) === 'ZR Folie weiß' && count($sheet['ordered']) === count($akte['configuration']), 'Laufzettel: ganze bestellte Konfiguration', $sheet['ordered']);
    $clean = JobTicketData::build($reader->job($k2 = $job(), $admin), null, null, 'de-DE', new \DateTimeImmutable());
    $check($clean['changes'] === [] && $clean['ordered'] === [], 'ohne Änderung: „wie bestellt“', [$clean['changes'], $clean['ordered']]);
    $print = fn (string $id) => $conn->executeStatement('UPDATE ld_opus_job SET ticket = ? WHERE id = UNHEX(?)', [json_encode(['documentId' => str_repeat('a', 32), 'documentNumber' => '1', 'deepLinkCode' => 'x', 'createdAt' => '2026-12-25T10:00:00+01:00', 'createdBy' => null, 'qr' => true, 'jobSheet' => null, 'version' => $reader->ticketVersion($reader->load($id, $admin))]), $id]);
    $outdated = function (string $id) use ($reader, $admin, $s): array {
        $q = $reader->queue($s['rip'], [], $admin);
        $cards = array_column(array_map(fn ($x) => [$x['job']['id'], $x['ticketOutdated']], [...$q['waiting'], ...$q['inProgress']]), 1, 0);
        return [$reader->job($id, $admin)['ticket']['outdated'], $cards[$id] ?? null];
    };
    $check($reader->job($k2, $admin)['ticket'] === null && $cardAt($s['rip'], $k2, $admin)['ticketOutdated'] === false, 'nie gedruckt: nicht veraltet');
    $print($k2);
    $check($outdated($k2) === [false, false], 'gedruckt: aktuell', $outdated($k2));
    $first = $at($routes->read($k2, $admin), 'rip'); $steps->start($first['id'], 'waiting', $admin);
    $check($outdated($k2) === [false, false], 'nur begonnen: Laufzettel bleibt aktuell');
    $save($k2, ['druck' => ['settings' => ['zr_mat' => $new]]]);
    $check($outdated($k2) === [true, true], 'geändert: Karte und Akte melden „veraltet“', $outdated($k2));
    $print($k2);
    $check($outdated($k2) === [false, false], 'neu gedruckt: wieder aktuell');
    $list = array_column(array_values(array_filter($akte['steps'], fn ($x) => $x['id'] === $card['stepId']))[0]['checklist']['items'] ?? [], 'expectedLabel', 'key');
    $check($list === ['material' => $new, 'lam' => '3J glänzend'], 'Prüfliste: Sollwerte nach dem aktuellen Stand', $list);
    // Filter und Suche der Liste
    $in = fn (array $req) => in_array($k1, array_map(fn ($q) => $q['job']['id'], $reader->queue($pr, $req, $admin)['waiting']), true);
    $check($in(['materials' => [$card['material']['key']]]) && !$in(['materials' => ['zr-folie']]) && $in(['term' => 'transparent']) && !$in(['term' => 'folie weiß']), 'Filter und Suche nach dem aktuellen Material');
    // Sammelform am Druck: unterschiedliches aktuelles Material nie, gleiches ja
    $toPrint = function (array $changes) use ($job, $save, $pr, $at, $routes, $steps, $admin): string {
        $id = $job(); $save($id, array_replace_recursive(['druck' => ['stationId' => $pr]], $changes));
        $x = $at($routes->read($id, $admin), 'rip'); $steps->start($x['id'], 'waiting', $admin); $steps->finish($x['id'], 'in_progress', null, $admin); return $id; };
    $plain = $toPrint([]); $same = $toPrint(['rip' => ['settings' => ['zr_mat' => mb_strtoupper($new)]], 'lam' => ['settings' => ['zr_lam' => 'glanz']]]); $onlyMat = $toPrint(['rip' => ['settings' => ['zr_mat' => $new]]]);
    $err = $fails(fn () => $gangs->create(['stationId' => $pr, 'jobIds' => [$plain, $k1]], $admin));
    $check(($err['status'] ?? null) === 422 && str_contains(json_encode($err, JSON_UNESCAPED_UNICODE), 'anderes Material (' . $new), 'Sammelform mit verschiedenem aktuellem Material → abgelehnt', $err);
    $err = $fails(fn () => $gangs->create(['stationId' => $pr, 'jobIds' => [$k1, $onlyMat]], $admin));
    $check(($err['status'] ?? null) === 422 && str_contains(json_encode($err, JSON_UNESCAPED_UNICODE), 'anderes Laminat'), 'gleiches Material, anderes aktuelles Laminat → abgelehnt', $err);
    $cand = $gangs->candidates($pr, $admin);
    $group = array_values(array_filter($cand['suggestions'], fn ($g) => in_array($k1, array_column($g['jobs'], 'jobId'), true)))[0] ?? ['jobs' => []];
    $check(array_diff([$k1, $same], array_column($group['jobs'], 'jobId')) === [] && !array_intersect([$plain, $onlyMat], array_column($group['jobs'], 'jobId')), 'Vorschlag: nur Aufträge mit gleichem aktuellem Stand', $group);
    $gg = $gangs->create(['stationId' => $pr, 'jobIds' => [$k1, $same]], $admin)['gang'];
    $check($gg['material']['label'] === $new && $gg['laminate']['label'] === '3J glänzend', 'Sammelform zeigt das aktuelle Material und Laminat', [$gg['material'], $gg['laminate']]);
    $check(GangReader::sameMaterial('text:1', 'Folie A', 'id:2', 'folie a ') && !GangReader::sameMaterial('id:1', 'Folie A', 'id:2', 'Folie A') && !GangReader::sameMaterial('text:1', 'Folie A', 'id:2', 'Folie B'), 'eingetragenes Material gilt bei gleichem Namen als gleich');
    // Sammelform am RIP gemeinsam geändert: Kopf der Sammelform zieht mit, gemeinsamer Start mit altem Stand geht nicht
    [$h1, $h2] = [$job(), $job()];
    $hg = $gangs->create(['stationId' => $s['rip'], 'jobIds' => [$h1, $h2]], $admin)['gang'];
    $save($h1, ['rip' => ['settings' => ['zr_mat' => $new]]], ['gang' => ['scope' => 'gang', 'expectedRevision' => $hg['revision']]]);
    $check($gangReader->format($hg['id'], $admin)['material']['label'] === $new && $cardAt($s['rip'], $h2, $admin)['material']['label'] === $new
        && $field($at($routes->read($h2, $admin), 'druck'), 'zr_mat')['value'] === $new, 'für alle geändert: Sammelform und zweites Mitglied haben das neue Material');
    $err = $fails(fn () => $gangs->start($hg['id'], ['stationId' => $s['rip'], 'expectedRevision' => $hg['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__GANG_CHANGED', 'gemeinsamer Start mit altem Stand → 409', $err['code'] ?? $err);
    // Laminieren weggelassen → entfällt; zurück auf bestellt → Hinweis weg
    $w = $job();
    $save($w, ['lam' => ['drop' => true]]);
    $rows = array_column($reader->job($w, $admin)['configuration'], null, 'key');
    $dropped = array_column(JobTicketData::build($reader->job($w, $admin), null, null, 'de-DE', new \DateTimeImmutable())['changes'], 'value', 'label');
    $check($dropped === ['Laminat' => 'entfällt'], 'Laufzettel: weggelassenes Laminat steht einmal unter „GEÄNDERT“', $dropped);
    $check($rows['option:laminat']['value'] === 'entfällt' && $rows['option:laminat']['ordered'] === 'Laminat matt' && $gangReader->sheet($reader->load($w, $admin))['laminate']['key'] === GangReader::NO_LAMINATE, 'Laminieren weggelassen: „entfällt“, zählt als ohne Laminat', $rows['option:laminat']);
    $save($w, ['rip' => ['settings' => ['zr_mat' => $new]]]);
    $save($w, ['rip' => ['settings' => ['zr_mat' => 'ZR Folie weiß']]]);
    $back = $cardAt($s['rip'], $w, $admin);
    $check($back['material']['ordered'] === null && $back['material']['key'] === 'zr-folie' && $field($at($routes->read($w, $admin), 'druck'), 'zr_mat')['value'] === 'ZR Folie weiß', 'zurück auf das bestellte Material: keine Abweichung mehr, auch am Druck', $back['material']);
    // eigener Wert an einem Schritt gilt
    $x = $job();
    $sv = $save($x, ['rip' => ['settings' => ['zr_mat' => $new]], 'druck' => ['settings' => ['zr_mat' => 'Folie grau']]]);
    $check($field($at($sv, 'druck'), 'zr_mat')['value'] === 'Folie grau', 'nennt der Aufrufer für den Druck einen eigenen Wert, gilt der');
    $conn->executeStatement('UPDATE ld_opus_process SET checklist = NULL WHERE id = UNHEX(?)', [$p['druck']]);
    $prop($or, 'checklistResolver')->reset();
    $events = [];

    // --- 14. Ordo „Verschieben“ (Ordo-Vertrag 1.52, 5.34): nachgebaute Ereignisse, nur die Methodennamen zählen
    $dumpEvents();
    $assign($s['rip']);
    $os = [];
    foreach (['rip' => ['rip'], 'a2' => ['n'], 'bd' => ['b', 'd'], 'lam' => ['l'], 'schn' => ['w'], 'pack' => ['v']] as $k => $list) {
        $os[$k] = ['id' => Uuid::randomHex(), 'typeKey' => 'opus.station', 'plugin' => 'opus', 'name' => 'ZR O ' . $k, 'config' => ['opusStationIds' => array_map(fn ($x) => $s[$x], $list)], 'section' => 'production'];
    }
    $ordo->stations = array_column($os, null, 'id');
    $ordo->workspaces[] = $s['n'];
    $access->reset();
    $moveSvc = new \Lohndruckerei\Opus\Service\Route\OrdoMoveService($conn, $planner, $routes, $steps, $builder, $reader, $gangReader, $gangs, $actors);
    $path = new \Lohndruckerei\Opus\Service\OrdoPathService($conn, $reader, $steps, $builder, $jobService, $actors, $gangs, $gangReader, $ordo, $moveSvc, $relocate);
    $check($prop($c->get(\Lohndruckerei\Opus\Service\OrdoPathService::class), 'moveService') !== null && $prop($c->get(\Lohndruckerei\Opus\Service\OrdoPathService::class), 'relocateService') !== null, 'Container reicht die neuen Dienste durch');
    $logger = new class() extends \Psr\Log\AbstractLogger { public array $e = []; public function log($level, \Stringable|string $message, array $context = []): void { $this->e[] = $message . ' ' . (isset($context['exception']) ? $context['exception']->getMessage() . ' ' . basename($context['exception']->getFile()) . ':' . $context['exception']->getLine() : ''); } };
    $pathSub = new \Lohndruckerei\Opus\Subscriber\OrdoPathSubscriber($path, $logger);
    $posSub = new \Lohndruckerei\Opus\Subscriber\OrdoPositionSubscriber($steps, $logger, $jobService, $conn, null, $path);
    $line = fn (string $job) => $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$job]);
    $pid = str_repeat('b', 32);
    $collect = function (string $job) use ($pathSub, $pid, $admin, $line, $os): object {
        $e = new class([['positionId' => $pid, 'lineItemId' => $line($job)]], array_values($os), $admin) {
            public array $steps = []; public array $warn = []; public array $sections = [];
            public function __construct(private array $positions, private array $stations, private Context $context) {}
            public function getPositions(): array { return $this->positions; }
            public function getStations(string $type): array { return $type === 'opus.station' ? $this->stations : []; }
            public function getContext(): Context { return $this->context; }
            public function addSteps(string $plugin, string $section, string $positionId, array $steps): void { array_push($this->steps, ...$steps); }
            public function warnTarget(string $positionId, string $stationId, string $code, string $text): void { $this->warn[$stationId][$code] = $text; }
            public function setStationSection(string $stationId, string $section): void { $this->sections[$stationId] = $section; }
        };
        $pathSub->onCollect($e);

        return $e;
    };
    $exec = function (string $action, string $job, ?array $to, ?string $moveId = null, ?string $undoOf = null, ?string $stepKey = null) use ($pathSub, $pid, $admin, $line, $at, $routes) {
        if ($stepKey === null) {
            $cur = array_values(array_filter($routes->read($job, $admin)['steps'], fn ($x) => $x['state'] === 'current'))[0]['id'] ?? null;
            $stepKey = $cur !== null ? 'opus:step:' . $cur : '';
        }
        $e = new class($action, $stepKey, $to, $moveId, $undoOf, ['positionId' => $pid, 'lineItemId' => $line($job)], $admin) {
            public bool $handled = false; public ?string $error = null; public string $eventId;
            public function __construct(private string $action, private string $stepKey, private ?array $to, private ?string $moveId, private ?string $undoOf, private array $position, private Context $context) { $this->eventId = Uuid::randomHex(); }
            public function getAction(): string { return $this->action; }
            public function getPlugin(): string { return 'opus'; }
            public function getStepKey(): string { return $this->stepKey; }
            public function getTargetKey(): ?string { return $this->to !== null ? 'station:' . $this->to['id'] : null; }
            public function getTargetStation(): ?array { return $this->to; }
            public function getFromStation(): ?array { return null; }
            public function getMoveId(): ?string { return $this->moveId; }
            public function getUndoOfMoveId(): ?string { return $this->undoOf; }
            public function getReason(): ?string { return 'Maschine belegt'; }
            public function getPosition(): array { return $this->position; }
            public function getEventId(): string { return $this->eventId; }
            public function getContext(): Context { return $this->context; }
            public function handled(array $result = []): void { $this->handled = true; }
            public function fail(string $message): void { $this->error = $message; }
        };
        $pathSub->onExecute($e);

        return $e;
    };
    $rows = fn (string $job) => $conn->fetchAllAssociative('SELECT HEX(id) id, status, HEX(station_id) st, position, settings, instruction, skip_reason, reroute, started_at, ready_at, machine, manual FROM ld_opus_job_step WHERE job_id = UNHEX(?) ORDER BY position, id', [$job]);
    $offRoute = fn (string $job) => $conn->fetchOne('SELECT off_route FROM ld_opus_job WHERE id = UNHEX(?)', [$job]);
    $ripDone = function (string $job) use ($routes, $steps, $at, $admin): void { $x = $at($routes->read($job, $admin), 'rip'); $steps->start($x['id'], 'waiting', $admin); $steps->finish($x['id'], 'in_progress', null, $admin); };
    $drucker = function (string $k) use ($job, $routes, $write, $ripDone, $admin, $s): string { $j = $job(); $r = $routes->read($j, $admin); $routes->save($j, $write($r, ['druck' => ['stationId' => $s[$k], 'settings' => ['zr_mode' => 'ws_4c'], 'instruction' => 'zweimal']]), $admin); $ripDone($j); return $j; };

    $m1 = $drucker('n');
    $events = [];
    $e = $collect($m1);
    $druckStep = array_values(array_filter($e->steps, fn ($x) => $x['state'] === 'current'))[0] ?? null;
    $check(($druckStep['alternatives'] ?? null) === [$os['bd']['id']], 'alternatives: die andere Druck-Station, nicht die eigene', $druckStep);
    $check($e->sections[$os['pack']['id']] === 'shipping' && $e->sections[$os['bd']['id']] === 'production', 'Abschnitt je Station', $e->sections);
    $check(!isset($e->warn[$os['bd']['id']]), 'Station mit B und D: D kann Weiß, keine Warnung', $e->warn);
    $check(($e->warn[$os['schn']['id']]['skips'] ?? null) === 'Wird übersprungen: ZR Druck, ZR Laminieren', 'Sprung nach vorn: Warnung nennt die Schritte', $e->warn);
    $onlyB = $os['bd']; $onlyB['config']['opusStationIds'] = [$s['b']];
    $w = $moveSvc->describe([$pid => $reader->load($m1, $admin)], [$onlyB], true)['warnings'];
    $check(count($w) === 1 && $w[0][2] === 'unsuitable' && $w[0][3] === 'ZR Mimaki B kann „Weiß + 4C“ nicht.', 'nur B: Warnung aus den Fähigkeiten', $w);

    // gleiche Arbeit, wartet: derselbe Schritt, kein „Weg verlassen“, dann rückgängig
    $before = $rows($m1);
    $id1 = $at($routes->read($m1, $admin), 'druck')['id'];
    $mv1 = Uuid::randomHex();
    $e = $exec('move', $m1, $os['bd'], $mv1);
    $x = $at($routes->read($m1, $admin), 'druck');
    $check($e->handled && $x['id'] === $id1 && $x['station']['id'] === $s['d'] && !$offRoute($m1), 'Maschinenwechsel aus Ordo: derselbe Schritt an D, Weg nicht verlassen', [$e->error, $x['station']]);
    $check(($opus($take('opus.route.changed')[0])['eventId'] ?? null) === $e->eventId && $take('opus.step.rerouted') === [] && $opus($take('opus.step.ready')[0])['stationId'] === $s['d'], 'Ereignis trägt Ordos eventId, step.ready an D');
    $dumpEvents();
    $u = $exec('move', $m1, $os['a2'], Uuid::randomHex(), $mv1);
    $after = $rows($m1);
    $check($u->handled && array_column($after, 'st', 'id') === array_column($before, 'st', 'id') && $after === $before, 'Rückgängig: Weg genau wie davor', [$u->error, array_diff_assoc(array_map('json_encode', $after), array_map('json_encode', $before))]);
    $check(count($take('opus.route.changed')) === 1 && ($opus($take('opus.route.changed')[0])['eventId'] ?? null) === $u->eventId && $opus($take('opus.step.ready')[0])['stationId'] === $s['n'], 'Rückgängig meldet route.changed und step.ready an der alten Maschine');
    $dumpEvents();
    $check($exec('move', $m1, $os['a2'], null, $mv1)->error !== null, 'zweimal rückgängig → Satz');

    // nach vorn: überspringen, rückgängig holt alles zurück; begonnen → kein Rückgängig
    $mv2 = Uuid::randomHex();
    $e = $exec('relocate', $m1, $os['schn'], $mv2, null, '');
    $r = $routes->read($m1, $admin);
    $check($e->handled && $at($r, 'schn')['state'] === 'current' && $offRoute($m1) !== null && count(array_filter($r['steps'], fn ($x) => $x['status'] === 'skipped')) === 2, 'relocate nach vorn ohne Schrittschlüssel: Druck und Laminieren übersprungen', [$e->error, array_column($r['steps'], 'status')]);
    $u = $exec('relocate', $m1, $os['a2'], null, $mv2);
    $check($u->handled && $rows($m1) === $before && !$offRoute($m1), 'Rückgängig holt übersprungene Schritte zurück', $u->error);
    $mv3 = Uuid::randomHex();
    $exec('relocate', $m1, $os['schn'], $mv3);
    $steps->start($at($routes->read($m1, $admin), 'schn')['id'], 'waiting', $admin);
    $u = $exec('relocate', $m1, $os['a2'], null, $mv3);
    $check(!$u->handled && str_starts_with((string) $u->error, 'Rückgängig geht nicht mehr'), 'begonnen: Rückgängig → Satz', $u->error);

    // zurück: neue Schritte, Einstellungen und Anweisung kommen mit, laufender Schritt wird bei Rückgängig wieder laufend
    $running = $rows($m1);
    $mv4 = Uuid::randomHex();
    $e = $exec('back', $m1, $os['bd'], $mv4);
    $x = $at($routes->read($m1, $admin), 'druck');
    $check($e->handled && $x['station']['id'] === $s['d'] && ($x['instruction']['text'] ?? null) === 'zweimal' && $field($x, 'zr_mode')['value'] === 'ws_4c' && count($rows($m1)) > count($running), 'zurück zum Druck: neuer Schritt an D mit Anweisung und Weiß', [$e->error, $x]);
    $u = $exec('move', $m1, $os['schn'], null, $mv4);
    $check($u->handled && $rows($m1) === $running && $reader->job($m1, $admin)['status'] === 'in_progress', 'Rückgängig: eingefügte Schritte weg, Schneiden läuft wieder', $u->error);
    $log = array_column($reader->job($m1, $admin)['log'] ?? [], 'action');
    $check(in_array('route.changed', $log, true), 'Protokoll nennt das Rückgängig', $log);

    // Verpackung nie überspringen; schon am Ziel; kein Auftrag; fertig
    $m2 = $drucker('n');
    $e = $exec('relocate', $m2, $os['a2'], Uuid::randomHex());
    $check($e->handled && $at($routes->read($m2, $admin), 'druck')['station']['id'] === $s['n'], 'schon dort: beantwortet, nichts geändert');
    $e = $exec('relocate', $m2, $os['pack'], $mvP = Uuid::randomHex());
    $check($e->handled && $at($routes->read($m2, $admin), 'vers')['state'] === 'current', 'Produktion → Logistik: Verpackung ist dran', $e->error);
    $e = $exec('relocate', $m2, $os['bd'], Uuid::randomHex());
    $r = $routes->read($m2, $admin);
    $check($e->handled && $at($r, 'druck')['station']['id'] === $s['d'] && end($r['steps'])['process']['id'] === $p['vers'] && end($r['steps'])['status'] === 'waiting', 'Logistik → Produktion: Druck ist dran, Verpackung bleibt am Ende', [$e->error, array_map(fn ($x) => [$x['process']['label'], $x['status']], $r['steps'])]);
    $conn->executeStatement("UPDATE ld_opus_job SET status = 'done' WHERE id = UNHEX(?)", [$m2]);
    $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done' WHERE job_id = UNHEX(?) AND status <> 'skipped'", [$m2]);
    $check($exec('relocate', $m2, $os['bd'], Uuid::randomHex())->error === 'Die Produktion ist abgeschlossen. Bitte „Ersatz produzieren“ nutzen.', 'fertiger Auftrag → Ersatz produzieren');
    $e = $exec('relocate', $m1, ['id' => Uuid::randomHex(), 'typeKey' => 'opus.station', 'config' => ['opusStationIds' => [$s['a']]]], Uuid::randomHex());
    $check($e->error === 'Zu dieser Station gibt es in Opus keine aktive Maschine.', 'abgeschaltete Maschine → Satz', $e->error);

    // Sammelform: Job verlässt sie, Rückgängig mit Satz
    [$q1, $q2] = [$drucker('n'), $drucker('n')];
    $conn->executeStatement('UPDATE ld_opus_station SET gangs = 1 WHERE id = UNHEX(?)', [$s['n']]);
    $gangs->create(['stationId' => $s['n'], 'jobIds' => [$q1, $q2]], $admin);
    $e = $exec('move', $q1, $os['bd'], $mvG = Uuid::randomHex());
    $check($e->handled && $gangReader->activeForJobs([$q1]) === [] && $at($routes->read($q2, $admin), 'druck')['station']['id'] === $s['n'], 'aus der Sammelform verschoben: nur dieser Job', $e->error);
    $u = $exec('move', $q1, $os['a2'], null, $mvG);
    $check(!$u->handled && str_contains((string) $u->error, 'Sammelform SF'), 'Rückgängig mit Sammelform → Satz', $u->error);

    // direkt in die Datenprüfung (moveId, ohne on_hold), nach der Freigabe Neustart am RIP
    $state = fn (string $job, string $from, string $to, ?string $moveId, ?string $after = null) => $posSub->onStateChanged(new class(['lineItemId' => $line($job), 'from' => $from, 'to' => $to, 'reason' => 'Daten fehlerhaft', 'actor' => 'Sepp', 'moveId' => $moveId, 'afterArtworkRequest' => $after, 'customerFrozen' => true]) {
        public function __construct(private array $v) {}
        public function getValues(): array { return ['position' => $this->v]; }
        public function getContext(): Context { return Context::createDefaultContext(); }
    });
    $m3 = $drucker('n');
    $state($m3, 'in_production', 'artwork_check', $mvA = Uuid::randomHex(), $mvA);
    $cur = $at($routes->read($m3, $admin), 'druck');
    $check($cur['status'] === 'blocked' && $conn->fetchOne('SELECT block_reason_code FROM ld_opus_job_step WHERE id = UNHEX(?)', [$cur['id']]) === 'ordo_hold', 'in die Datenprüfung verschoben: Job angehalten', $cur['status']);
    $state($m3, 'artwork_check', 'released', null, $mvA);
    $r = $routes->read($m3, $admin);
    $check($at($r, 'rip')['state'] === 'current' && ($at($r, 'druck')['instruction']['text'] ?? null) === 'zweimal', 'wieder freigegeben: Neustart am RIP, Anweisung bleibt', array_map(fn ($x) => [$x['process']['label'], $x['status']], $r['steps']));

    // Station leeren (ordo.station.relocate)
    [$z1, $z2] = [$drucker('n'), $drucker('n')];
    $steps->start($at($routes->read($z2, $admin), 'druck')['id'], 'waiting', $admin);
    $clear = function (array $from, array $to) use ($pathSub, $admin): object {
        $e = new class($from, $to, $admin) {
            public ?array $result = null;
            public function __construct(private array $from, private array $to, private Context $context) {}
            public function getStation(): array { return $this->from; }
            public function getTargetStation(): array { return $this->to; }
            public function getReason(): ?string { return 'Station abgeschaltet'; }
            public function getActor(): array { return ['userId' => null, 'userName' => 'Test']; }
            public function getContext(): Context { return $this->context; }
            public function handled(int $moved, array $failed = []): void { $this->result = [$moved, $failed]; }
        };
        $pathSub->onStationRelocate($e);

        return $e;
    };
    $e = $clear($os['a2'], $os['lam']);
    $check($e->result[0] === 0 && $e->result[1] !== [] && str_ends_with($e->result[1][0]['error'], 'Am Ziel gibt es keine Maschine für „ZR Druck“.') && $e->result[1][0]['lineItemId'] !== null, 'Station leeren an falsches Ziel: jeder Auftrag mit Satz', $e->result);
    $e = $clear($os['a2'], $os['bd']);
    $check($e->result[0] >= 2 && $e->result[1] === [] && array_sum($stationReader->openWork($s['n'])) === 0 && $at($routes->read($z2, $admin), 'druck')['station']['id'] === $s['d'], 'Station geleert: wartende und laufende an D', $e->result);

    // Anmeldung des Stationstyps
    $t = new class() { public array $types = []; public array $reloc = []; public array $start = [];
        public function addType(array $x): void { $this->types[$x['key']] = $x; } public function addOffer(array $x): void {}
        public function addRelocator(array $x): void { $this->reloc[] = $x['typeKey']; } public function addStartEvents(array $x): void { $this->start = $x; } };
    $pathSub->onStationTypes($t);
    $check($t->types['opus.station']['section'] === 'production' && $t->types['opus.station']['acceptsMove'] === true && $t->reloc === ['opus.station'] && $t->start === ['plugin' => 'opus', 'events' => ['opus.step.started', 'opus.step.finished', 'opus.step.blocked', 'opus.step.skipped', 'opus.step.problem_reported']], 'Stationstyp: Abschnitt, Verlegen, Beginn-Ereignisse', $t);

    // Kennzeichen „hierher verschoben“ auf der Karte
    $info = new class($line($z1)) { public function __construct(private string $li) {} public function forLineItems(array $ids, ?Context $c = null): array { return [$this->li => ['positionId' => str_repeat('b', 32), 'frozen' => false, 'moveIn' => ['moveId' => str_repeat('a', 32), 'fromWorkspaceName' => 'Produktion', 'fromStationName' => 'Druck', 'userName' => 'Sepp', 'reason' => 'Material fehlt', 'text' => null, 'at' => '2026-12-25T10:00:00+01:00', 'canUndo' => true, 'canReturn' => true]]]; } };
    $reader2 = new JobReader($jobRepo, $actors, $stationReader, $conn, $access, $prop($or, 'settingCatalog'), $prop($or, 'checklistResolver'), $gangReader, $routeAccess, $info);
    $cards = array_column($reader2->queue($s['d'], [], $admin)['waiting'], null, 'stepId');
    $card = $cards[$at($routes->read($z1, $admin), 'druck')['id']] ?? null;
    $dump('queueItem', 'verschoben', $card);
    $check(($card['moveIn']['userName'] ?? null) === 'Sepp' && count(array_filter($cards, fn ($x) => $x['moveIn'] !== null)) === 1, 'Karte zeigt „von Produktion, Sepp: Material fehlt“', $card['moveIn'] ?? null);
    $check($logger->e === [], 'keine Fehler im Log der Ordo-Hörer', $logger->e);
    $dumpEvents();
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e::class . ' ' . $e->getMessage() . (method_exists($e, 'getMeta') ? json_encode($e->getMeta(), JSON_UNESCAPED_UNICODE) : '') . ' in ' . basename($e->getFile()) . ':' . $e->getLine(), array_map(fn ($t) => basename($t['file'] ?? '') . ':' . ($t['line'] ?? ''), array_slice($e->getTrace(), 0, 8)));
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
