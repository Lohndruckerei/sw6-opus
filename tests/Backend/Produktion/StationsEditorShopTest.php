<?php
// Shop-Test Vertrag 0.7 „Stations-Editor Stufe 1“: Migrationspfad (Station ohne Prozess → eigener Prozess), Stationen
// wie vor 0.7 (eigener Prozess folgt), Einstellungsarten und Prozesse pflegen (mit Prüfungen und Protokoll), neue
// Regel-Aktionen, Maschinenwahl im Simulator (Fähigkeit, bevorzugen/ausschließen, Standardstation, ohne Maschine),
// alte Regeln mit addStation/replaceStation wie vorher, Job über JobService (Prozess, Maschine, Einstellungen am
// Schritt), Schritt ohne Maschine (kein Start, Maschine wählen), Ereignisse und JobStatusProvider mit Prozess.
// Legt eigene Prozesse, Stationen, Einstellungsarten, Regeln und Jobs an (Präfix ZE) und räumt alles wieder ab.
// 0.26: Schalter gangs lesen (Vorgabe false), speichern, nicht zusammen mit shipping (422, Pfad gangs).
// Schreibt Antworten nach /tmp/opus-out/v07-*.json, damit sie auf dem Host gegen die Schemas geprüft werden können.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/StationsEditorShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=StationsEditorShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
// Die Migration 1796001200 ist idempotent; der Test führt sie selbst aus, falls database:migrate noch fehlt.
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Migration\Migration1796001100OpusPositionStatus;
use Lohndruckerei\Opus\Migration\Migration1796001200OpusProcesses;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Routing\RoutingSimulator;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\SettingTypeService;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepService;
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

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$fails = function (callable $fn): ?array {
    try { $fn(); return null; } catch (OpusException $e) { $err = iterator_to_array($e->getErrors(), false)[0]; return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'meta' => $err['meta'] ?? []]; }
};
$paths = fn (?array $e) => array_column($e['meta']['errors'] ?? [], 'path');
$out = [];
$save = function (string $name, mixed $data) use (&$out) { $out[$name] = $data; };

(new Migration1796001100OpusPositionStatus())->update($conn);
(new Migration1796001200OpusProcesses())->update($conn);

$stations = $c->get(StationService::class);
$stationReader = $c->get(StationReader::class);
$processes = $c->get(ProcessService::class);
$types = $c->get(SettingTypeService::class);
$rules = $c->get(RoutingRuleService::class);
$simulator = $c->get(RoutingSimulator::class);
$jobService = $c->get(JobService::class);
$jobReader = $c->get(JobReader::class);
$steps = $c->get(StepService::class);
$provider = $c->get(JobStatusProvider::class);
$dispatcher = $c->get('event_dispatcher');
$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$events = [];
$ourJobs = [];
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function (OpusStepEvent $e) use (&$events, &$ourJobs) {
        if (in_array($e->getJobId(), $ourJobs, true)) {
            $events[] = $e->getValues()['opus'];
        }
    });
}
$dispatcher->addListener(OpusStepEvent::JOB_CREATED, function (OpusStepEvent $e) use (&$ourJobs) { $ourJobs[] = $e->getJobId(); }, 100);
$take = function () use (&$events): array { $o = $events; $events = []; return $o; };

$st = []; $pr = []; $ty = []; $ru = []; $jobs = [];
$byId = fn (array $list, string $id) => array_values(array_filter($list, fn ($x) => $x['id'] === $id))[0] ?? null;
// fremde Prozesse/Regeln im Dev-Shop für die Dauer des Tests ausblenden (Stand wird danach wiederhergestellt)
$otherProcesses = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_process WHERE active = 1');
$otherRules = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE active = 1');
foreach ($otherProcesses as $id) { $conn->executeStatement('UPDATE ld_opus_process SET active = 0 WHERE id = UNHEX(?)', [$id]); }
foreach ($otherRules as $id) { $conn->executeStatement('UPDATE ld_opus_routing_rule SET active = 0 WHERE id = UNHEX(?)', [$id]); }

// Sendungsgruppen, die dieser Test über den JobService erzeugt (Versand-Station vorhanden): vorher merken, danach nur
// neue, leere Gruppen löschen – bestehende Gruppen echter Bestellungen bleiben unberührt. Eine Gruppe einer echten
// Bestellung ist nie leer (der Keeper legt sie nur mit einem Job an und entfernt leere selbst).
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
$cleanGroups = function () use ($conn, $groupsBefore): int {
    $empty = static fn () => $conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)');
    foreach (array_diff($empty(), $groupsBefore) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
    }

    return count(array_diff($empty(), $groupsBefore));
};

try {
    // --- Migrationspfad: Station ohne Prozess (wie vor 0.7) → eigener Prozess 1:1
    $legacyId = bin2hex(random_bytes(16));
    $conn->insert('ld_opus_station', ['id' => hex2bin($legacyId), 'name' => 'ZE Alt', 'short_name' => 'ZEALT', 'code' => 'zealt', 'position' => 900, 'active' => 1, 'in_default_route' => 0, 'created_at' => '2026-12-03 08:00:00.000']);
    $st['alt'] = $legacyId;
    Migration1796001200OpusProcesses::assignOwnProcesses($conn);
    $row = $conn->fetchAssociative('SELECT LOWER(HEX(p.id)) AS id, p.name, p.position, p.mode, LOWER(HEX(p.default_station_id)) AS def, p.active FROM ld_opus_station s JOIN ld_opus_process p ON p.id = s.process_id WHERE s.id = UNHEX(?)', [$legacyId]);
    $pr['alt'] = $row['id'] ?? null;
    $check($row !== false && $row['name'] === 'ZE Alt' && (int) $row['position'] === 900 && $row['mode'] === 'rule' && $row['def'] === $legacyId && (int) $row['active'] === 1, 'Migration: eigener Prozess (Name, Position, nur per Regel, Standardstation)', $row);
    Migration1796001200OpusProcesses::assignOwnProcesses($conn);
    $check((int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name = 'ZE Alt'") === 1, 'Migration wiederholbar (kein zweiter Prozess)');
    $alt = $stationReader->station($legacyId, $admin);
    $check($alt['processId'] === $pr['alt'] && $alt['inDefaultRoute'] === false, 'Station liest processId, inDefaultRoute abgeleitet', $alt);

    // --- Station wie vor 0.7 (ohne processId) → eigener Prozess, folgt der Station
    $v = $stations->create(['name' => 'ZE Vorstufe', 'shortName' => 'ZEV', 'position' => 5, 'inDefaultRoute' => true], $admin);
    $st['v'] = $v['id']; $pr['v'] = $v['processId'];
    $p = $processes->process($pr['v'], $admin);
    $check($p['name']['de-DE'] === 'ZE Vorstufe' && $p['mode'] === 'required' && $p['defaultStationId'] === $v['id'] && $v['inDefaultRoute'] === true && $p['stationIds'] === [$v['id']], 'Station ohne processId: eigener Pflichtprozess, Station ist Standard', $p);
    $stations->update($st['v'], ['position' => 6, 'name' => 'ZE Vorstufe 2'], $admin);
    $p = $processes->process($pr['v'], $admin);
    $check($p['position'] === 6 && $p['name']['de-DE'] === 'ZE Vorstufe 2', 'eigener Prozess folgt Position und Name', $p);
    $vv = $stations->update($st['v'], ['inDefaultRoute' => false], $admin);
    $p = $processes->process($pr['v'], $admin);
    $check($p['mode'] === 'rule' && $vv['inDefaultRoute'] === false, 'inDefaultRoute false → Prozess nur per Regel', [$p['mode'], $vv['inDefaultRoute']]);
    $stations->update($st['v'], ['inDefaultRoute' => true], $admin);

    // --- 0.26: Sammelformen je Station (gangs); im finally wieder aus
    try {
        $check(($v['gangs'] ?? null) === false, '0.26: neue Station ohne gangs (Vorgabe false)', $v['gangs'] ?? 'fehlt');
        $vg = $stations->update($st['v'], ['gangs' => true], $admin);
        $check(($vg['gangs'] ?? null) === true && ($stationReader->station($st['v'], $admin)['gangs'] ?? null) === true
            && (int) $conn->fetchOne('SELECT gangs FROM ld_opus_station WHERE id = UNHEX(?)', [$st['v']]) === 1, '0.26: gangs speichern und lesen', $vg['gangs'] ?? null);
        $listed = array_values(array_filter($stationReader->withCounts($admin, true)['stations'], fn ($x) => $x['id'] === $st['v']))[0] ?? null;
        $check(($listed['gangs'] ?? null) === true, '0.26: gangs in der Stationsliste', $listed['gangs'] ?? null);
        $e = $fails(fn () => $stations->update($st['v'], ['gangs' => 'ja'], $admin));
        $check(in_array('gangs', $paths($e), true), '422: gangs kein Ja/Nein', $e);
        $e = $fails(fn () => $stations->update($st['v'], ['shipping' => true], $admin));
        $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && in_array('gangs', $paths($e), true), '0.26: shipping an Station mit gangs → 422, Pfad gangs', $e);
        $e = $fails(fn () => $stations->create(['name' => 'ZE Versand Sammel', 'shortName' => 'ZEVS', 'position' => 98, 'shipping' => true, 'gangs' => true], $admin));
        $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && in_array('gangs', $paths($e), true), '0.26: Anlegen mit gangs und shipping → 422, Pfad gangs', $e);
        $check((int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name = 'ZEVS'") === 0, '0.26: abgelehnte Station nicht angelegt');
        $vg = $stations->update($st['v'], ['gangs' => false], $admin);
        $check(($vg['gangs'] ?? null) === false, '0.26: gangs abwählen', $vg['gangs'] ?? null);
    } finally {
        $conn->executeStatement('UPDATE ld_opus_station SET gangs = 0 WHERE id = UNHEX(?)', [$st['v']]);
    }

    // --- Einstellungsarten
    $t = $types->create(['key' => 'ze_print_mode', 'name' => ['de-DE' => 'ZE Druckmodus', 'en-GB' => 'ZE print mode'], 'kind' => 'select',
        'options' => [['key' => '4c', 'name' => ['de-DE' => '4C']], ['key' => 'ws_4c', 'name' => ['de-DE' => 'WS+4C', 'en-GB' => 'W+4C']], ['key' => 'varnish', 'name' => ['de-DE' => 'Lack']]],
        'help' => ['de-DE' => 'Farbaufbau im RIP. Beispiel: WS+4C für Folie hinter Glas.']], $admin);
    $ty['pm'] = $t['id'];
    $check($t['key'] === 'ze_print_mode' && $t['label'] === 'ZE Druckmodus' && count($t['options']) === 3 && $t['options'][1]['label'] === 'WS+4C' && $t['inUse'] === false && $t['helpText'] !== null, 'Einstellungsart Druckmodus angelegt', $t);
    $save('setting-type', $t);
    $ty['lam'] = $types->create(['key' => 'ze_lamination', 'name' => ['de-DE' => 'ZE Laminat'], 'kind' => 'select', 'options' => [['key' => 'matt', 'name' => ['de-DE' => 'matt']], ['key' => 'structure', 'name' => ['de-DE' => 'Struktur']]]], $admin)['id'];
    $ty['cut'] = $types->create(['key' => 'ze_cut_type', 'name' => ['de-DE' => 'ZE Schnittart'], 'kind' => 'select', 'options' => [['key' => 'straight', 'name' => ['de-DE' => 'gerade']], ['key' => 'contour', 'name' => ['de-DE' => 'Kontur']]]], $admin)['id'];
    $ty['rip'] = $types->create(['key' => 'ze_rip_profile', 'name' => ['de-DE' => 'ZE RIP-Profil'], 'kind' => 'text'], $admin)['id'];
    $ty['w'] = $types->create(['key' => 'ze_width', 'name' => ['de-DE' => 'ZE Breite'], 'kind' => 'number', 'unit' => 'mm'], $admin)['id'];
    $e = $fails(fn () => $types->create(['key' => 'ze_print_mode', 'name' => ['de-DE' => 'doppelt'], 'kind' => 'text'], $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && in_array('key', $paths($e), true), '422: Schlüssel doppelt', $e);
    $e = $fails(fn () => $types->create(['key' => 'ze_x', 'name' => ['de-DE' => 'X'], 'kind' => 'select', 'options' => []], $admin));
    $check(in_array('options', $paths($e), true), '422: Auswahl ohne Werte', $e);
    $e = $fails(fn () => $types->update($ty['pm'], ['kind' => 'text'], $admin));
    $check(in_array('kind', $paths($e), true), '422: Typ ist fest', $e);

    // --- Prozesse und Stationen
    $druck = $processes->create(['name' => ['de-DE' => 'ZE Druck', 'en-GB' => 'ZE Printing'], 'position' => 20], $admin);
    $pr['druck'] = $druck['id'];
    $pr['lam'] = $processes->create(['name' => ['de-DE' => 'ZE Laminieren'], 'position' => 30, 'mode' => 'rule'], $admin)['id'];
    $pr['cut'] = $processes->create(['name' => ['de-DE' => 'ZE Schneiden'], 'position' => 40, 'mode' => 'rule'], $admin)['id'];
    $check($druck['mode'] === 'required' && $druck['label'] === 'ZE Druck' && $druck['stationIds'] === [] && $druck['inUse'] === false, 'Prozess Druck angelegt', $druck);
    $e = $fails(fn () => $processes->create(['name' => ['de-DE' => 'ze druck']], $admin));
    $check(in_array('name/de-DE', $paths($e), true), '422: Prozessname doppelt (ohne Groß/klein)', $e);

    $mk = fn (string $name, string $short, int $pos, string $process, array $extra = []) => $stations->create(['name' => $name, 'shortName' => $short, 'position' => $pos, 'processId' => $process] + $extra, $admin);
    $st['ma'] = $mk('ZE Mimaki A', 'ZEMA', 21, $pr['druck'], ['capabilities' => ['ze_print_mode' => ['values' => ['4c']], 'ze_width' => ['max' => 1600]], 'defaults' => ['ze_print_mode' => '4c']])['id'];
    $md = $mk('ZE Mimaki D', 'ZEMD', 24, $pr['druck'], ['capabilities' => ['ze_print_mode' => ['values' => ['4c', 'ws_4c', 'varnish']]], 'defaults' => ['ze_rip_profile' => 'Standard 4C'],
        'presets' => [['name' => 'ZE D – WS+4C', 'settings' => ['ze_print_mode' => 'ws_4c', 'ze_rip_profile' => 'Folie transparent']]]]);
    $st['md'] = $md['id'];
    $check($md['processId'] === $pr['druck'] && $md['capabilities']->ze_print_mode['values'] === ['4c', 'ws_4c', 'varnish'] && count($md['presets']) === 1 && is_string($md['presets'][0]['id']) && $md['inDefaultRoute'] === false, 'Mimaki D mit Fähigkeiten, Vorgaben, Vorlage', $md);
    $save('station', $md);
    $st['mx'] = $mk('ZE Mimaki X', 'ZEMX', 25, $pr['druck'], ['active' => false])['id'];
    $st['la'] = $mk('ZE Laminator', 'ZELA', 31, $pr['lam'], ['capabilities' => ['ze_lamination' => ['values' => ['matt']]]])['id'];
    $st['la2'] = $mk('ZE Laminator alt', 'ZELA2', 32, $pr['lam'], ['active' => false])['id']; // zweite Station: Laminieren folgt LA nicht (nicht 1:1)
    $st['ps'] = $mk('ZE Plot', 'ZEPS', 41, $pr['cut'], ['capabilities' => ['ze_cut_type' => ['values' => ['straight', 'contour']]], 'defaults' => ['ze_rip_profile' => 'Plot Kontur']])['id'];
    $st['sh'] = $mk('ZE Hand', 'ZESH', 42, $pr['cut'], ['capabilities' => ['ze_cut_type' => ['values' => ['straight']]]])['id'];
    $e = $fails(fn () => $mk('ZE Falsch', 'ZEF', 99, $pr['druck'], ['capabilities' => ['ze_rip_profile' => ['values' => ['a']], 'ze_print_mode' => ['values' => ['gibtsnicht']]], 'defaults' => ['ze_width' => 'breit']]));
    $check(!array_diff(['capabilities/ze_rip_profile', 'capabilities/ze_print_mode', 'defaults/ze_width'], $paths($e)), '422: Text als Fähigkeit, unbekannter Auswahlwert, falscher Vorgabewert', $e);
    $e = $fails(fn () => $processes->update($pr['druck'], ['defaultStationId' => $st['la']], $admin));
    $check(in_array('defaultStationId', $paths($e), true), '422: Standardstation aus anderem Prozess', $e);
    $druck = $processes->update($pr['druck'], ['defaultStationId' => $st['ma']], $admin);
    $check($druck['defaultStationId'] === $st['ma'] && $druck['stationIds'] === [$st['ma'], $st['md'], $st['mx']] && $druck['inUse'] === true, 'Standardstation Mimaki A, Stationen nach Reihenfolge', $druck);
    $e = $fails(fn () => $processes->delete($pr['druck'], $admin));
    $check(($e['code'] ?? null) === 'OPUS__PROCESS_IN_USE' && $e['status'] === 409 && ($e['meta']['stationCount'] ?? null) === 3, '409: Prozess mit Stationen löschen', $e);
    $e = $fails(fn () => $types->update($ty['pm'], ['options' => [['key' => '4c', 'name' => ['de-DE' => '4C']]]], $admin));
    $check(in_array('options', $paths($e), true), '422: benutzten Auswahlwert entfernen', $e);
    $e = $fails(fn () => $types->delete($ty['pm'], $admin));
    $check(($e['code'] ?? null) === 'OPUS__SETTING_TYPE_IN_USE' && ($e['meta']['stationCount'] ?? 0) >= 2, '409: benutzte Einstellungsart löschen', $e);
    $list = $processes->list($admin, true);
    $save('processes', $list);
    $check($byId($list['processes'], $pr['druck']) !== null && $byId($list['processes'], $pr['lam'])['mode'] === 'rule', 'Prozessliste', array_column($list['processes'], 'label'));
    $log = $conn->fetchAllAssociative("SELECT action FROM ld_opus_change_log WHERE subject_type = 'process' AND subject_id = UNHEX(?) ORDER BY created_at", [$pr['druck']]);
    $check(array_column($log, 'action') === ['created', 'updated'], 'Protokoll des Prozesses', $log);

    // --- Regeln: neue Aktionen
    $opt = fn (string $group, string $value) => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => $group, 'operator' => 'in', 'values' => [$value]]]];
    $e = $fails(fn () => $rules->create(['name' => 'ZE falsch', 'actions' => [['type' => 'setSetting', 'processId' => $pr['druck'], 'settingKey' => 'ze_print_mode', 'value' => 'blau'], ['type' => 'addProcess', 'processId' => str_repeat('a', 32)], ['type' => 'preferStation', 'stationId' => $st['md'], 'processId' => $pr['druck']]]], $admin));
    $check(!array_diff(['actions/0/value', 'actions/1/processId', 'actions/2/processId'], $paths($e)), '422: falscher Wert, unbekannter Prozess, Zusatzfeld', $e);
    $r1 = $rules->create(['name' => 'ZE Weiß → WS+4C', 'priority' => 20, 'conditions' => $opt('zz_weiss', 'unterlegt'), 'actions' => [['type' => 'setSetting', 'processId' => $pr['druck'], 'settingKey' => 'ze_print_mode', 'value' => 'ws_4c']]], $admin);
    $ru[] = $r1['id'];
    $check(str_contains($r1['summary']['actions'], 'ZE Druck: ZE Druckmodus = WS+4C'), 'Kurzform setSetting', $r1['summary']);
    $ru[] = $rules->create(['name' => 'ZE Standard 4C', 'priority' => 0, 'conditions' => $opt('zz_weiss', 'unterlegt'), 'actions' => [['type' => 'setSetting', 'processId' => $pr['druck'], 'settingKey' => 'ze_print_mode', 'value' => '4c']]], $admin)['id'];
    $ru[] = $rules->create(['name' => 'ZE Laminat → Laminieren', 'priority' => 10, 'conditions' => $opt('zz_lam', 'struktur'), 'actions' => [['type' => 'addProcess', 'processId' => $pr['lam']], ['type' => 'setSetting', 'processId' => $pr['lam'], 'settingKey' => 'ze_lamination', 'value' => 'structure']]], $admin)['id'];
    $ru[] = $rules->create(['name' => 'ZE Freiform → Schneiden', 'priority' => 10, 'conditions' => $opt('zz_form', 'frei'), 'actions' => [['type' => 'addProcess', 'processId' => $pr['cut'], 'note' => 'Kontur'], ['type' => 'setSetting', 'processId' => $pr['cut'], 'settingKey' => 'ze_cut_type', 'value' => 'contour'], ['type' => 'preferStation', 'stationId' => $st['sh']]]], $admin)['id'];
    $ru[] = $rules->create(['name' => 'ZE Groß → ohne Mimaki A', 'priority' => 5, 'conditions' => $opt('zz_gross', 'ja'), 'actions' => [['type' => 'excludeStation', 'stationId' => $st['ma']], ['type' => 'setSetting', 'processId' => $pr['lam'], 'settingKey' => 'ze_lamination', 'value' => 'matt']]], $admin)['id'];
    $ru[] = $rules->create(['name' => 'ZE Alt dazu', 'priority' => 1, 'conditions' => $opt('zz_alt', 'ja'), 'actions' => [['type' => 'addStation', 'stationId' => $legacyId, 'note' => 'alt'], ['type' => 'replaceStation', 'stationId' => $st['ma'], 'withStationId' => $st['md']]]], $admin)['id'];

    $sim = function (array $options) use ($simulator, $admin) {
        return $simulator->simulate(['configuration' => ['options' => array_map(fn ($g, $v) => ['group' => $g, 'value' => $v], array_keys($options), $options)]], $admin);
    };
    $route = fn (array $r) => array_map(fn ($s) => ($s['process']['label'] ?? '?') . ':' . ($s['station']['shortName'] ?? '-'), $r['steps']);

    // Grundroute: Pflichtprozesse, Druck → Standardstation
    $r = $sim([]);
    $check($route($r) === ['ZE Vorstufe 2:ZEV', 'ZE Druck:ZEMA'] && $r['steps'][1]['machine']['reason'] === 'default', 'Grundroute: Vorstufe, Druck an Standardstation Mimaki A', [$route($r), $r['steps'][1]['machine']]);
    $check($r['steps'][1]['settings'] === [['key' => 'ze_print_mode', 'label' => 'ZE Druckmodus', 'value' => '4c', 'valueLabel' => '4C', 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]]], 'Vorgabe der Station als Einstellung (Herkunft default)', $r['steps'][1]['settings']);
    $cand = array_column(array_map(fn ($c) => [$c['station']['shortName'], $c['result']], $r['steps'][1]['machine']['candidates']), 1, 0);
    $check($cand === ['ZEMA' => 'chosen', 'ZEMD' => 'candidate', 'ZEMX' => 'inactive'], 'Kandidaten: gewählt, möglich, inaktiv', $cand);

    // Weiß unterlegt + Struktur + Freiform
    $r = $sim(['zz_weiss' => 'unterlegt', 'zz_lam' => 'struktur', 'zz_form' => 'frei']);
    $save('simulate', $r);
    $check($route($r) === ['ZE Vorstufe 2:ZEV', 'ZE Druck:ZEMD', 'ZE Laminieren:-', 'ZE Schneiden:ZEPS'], 'Route: Druck → Mimaki D, Laminieren ohne Maschine, Schneiden → Plot', $route($r));
    $d = $r['steps'][1];
    $check($d['machine']['reason'] === 'only' && $d['machine']['info'] === 'ZE Druckmodus WS+4C kann nur ZE Mimaki D' && $d['machine']['candidates'][0]['result'] === 'capability' && $d['machine']['candidates'][0]['settingKey'] === 'ze_print_mode', 'Maschinenwahl nach Fähigkeit mit Begründung', $d['machine']);
    $set = array_column($d['settings'], null, 'key');
    $check($set['ze_print_mode']['value'] === 'ws_4c' && $set['ze_print_mode']['origin']['type'] === 'rule' && $set['ze_print_mode']['origin']['ruleName'] === 'ZE Weiß → WS+4C' && $set['ze_rip_profile']['origin']['type'] === 'default', 'Einstellungen: Regel und Vorgabe der gewählten Station', $d['settings']);
    $l = $r['steps'][2];
    $check($l['station'] === null && $l['machine']['reason'] === 'none' && str_contains((string) $l['machine']['info'], 'bitte in RIP wählen') && $l['origin']['type'] === 'rule', 'Laminieren ohne Maschine mit Hinweis', $l);
    $s = $r['steps'][3];
    $check($s['machine']['reason'] === 'only' && $s['note'] === 'Kontur' && array_column($s['machine']['candidates'], 'result') === ['chosen', 'capability'], 'Schneiden: Bevorzugen gilt nicht, wenn die Station nicht kann', $s['machine']);
    $flat = array_merge(...array_map(fn ($t) => array_map(fn ($a) => [$t['name'], $a['type'], $a['applied'], $a['reason']], $t['actions']), $r['trace']));
    $check(in_array(['ZE Standard 4C', 'setSetting', false, 'setting_already_set'], $flat, true) && in_array(['ZE Freiform → Schneiden', 'preferStation', true, null], $flat, true), 'Ablauf: setting_already_set, preferStation angewendet', $flat);

    // Ausschließen, Einstellung für Prozess außerhalb der Route, Standardstation fällt weg
    $r = $sim(['zz_gross' => 'ja']);
    $check($route($r) === ['ZE Vorstufe 2:ZEV', 'ZE Druck:ZEMD'] && $r['steps'][1]['machine']['candidates'][0]['result'] === 'excluded', 'excludeStation: Mimaki A ausgeschlossen → Mimaki D', $r['steps'][1]['machine']);
    $flat = array_merge(...array_map(fn ($t) => array_map(fn ($a) => [$a['type'], $a['reason']], $t['actions']), $r['trace']));
    $check(in_array(['setSetting', 'process_not_in_route'], $flat, true), 'setSetting für Laminieren ohne Laminieren: process_not_in_route', $flat);

    // Alte Aktionen: addStation (Prozess der Station, festgelegt) und replaceStation im selben Prozess
    $r = $sim(['zz_alt' => 'ja']);
    $check($route($r) === ['ZE Vorstufe 2:ZEV', 'ZE Druck:ZEMD', 'ZE Alt:ZEALT'] && $r['steps'][1]['machine']['reason'] === 'pinned' && $r['steps'][2]['machine']['reason'] === 'pinned' && $r['steps'][2]['note'] === 'alt', 'addStation/replaceStation wie vor 0.7 (festgelegt)', [$route($r), $r['steps'][1]['machine']['reason'] ?? null]);

    // --- Job über JobService: Prozess, Maschine, Einstellungen gespeichert
    $item = $conn->fetchAssociative("SELECT LOWER(HEX(oli.id)) AS id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if ($item === false) {
        throw new RuntimeException('keine Bestellposition ohne Job im Shop');
    }
    // Laminieren für diesen Job Pflicht machen, damit ein Schritt ohne Maschine entsteht (Laminator kann ohne Regelwert alles)
    $processes->update($pr['lam'], ['mode' => 'required'], $admin);
    $stations->update($st['la'], ['active' => false], $admin);
    $jobId = $jobService->createForLineItem($item['id'], $admin, 'Ordo', 'Test 0.7');
    $jobs[] = $jobId;
    $ev = $take();
    $job = $jobReader->job($jobId, $admin);
    $save('job', $job);
    $js = array_map(fn ($s) => ($s['process']['label'] ?? '?') . ':' . ($s['station']['shortName'] ?? '-'), $job['steps']);
    $check($js === ['ZE Vorstufe 2:ZEV', 'ZE Druck:ZEMA', 'ZE Laminieren:-'], 'Job: Schritte mit Prozess und Maschine, Laminieren ohne', $js);
    $check($job['steps'][1]['machine']['reason'] === 'default' && $job['steps'][1]['settings'][0]['key'] === 'ze_print_mode' && $job['steps'][2]['station'] === null && $job['steps'][2]['machine']['reason'] === 'none', 'Maschinenwahl und Einstellungen als Schnappschuss am Job', $job['steps'][2]);
    $check($ev[1]['name'] === 'opus.step.ready' && $ev[1]['processId'] === $pr['v'] && $ev[1]['processName'] === 'ZE Vorstufe 2' && $ev[1]['stationId'] === $st['v'], 'step.ready mit Prozess', $ev[1] ?? null);
    $lamStep = $job['steps'][2];
    // 0.7.1: Hinweistext der Maschinenwahl in beiden Sprachen am Schritt, Ausgabe in der Sprache des Benutzers
    $raw = json_decode((string) $conn->fetchOne('SELECT machine FROM ld_opus_job_step WHERE id = UNHEX(?)', [$lamStep['id']]), true);
    $de = $raw['infoText']['de-DE'] ?? null;
    $en = $raw['infoText']['en-GB'] ?? null;
    $check(is_string($de) && str_contains($de, 'bitte in RIP wählen') && is_string($en) && str_contains($en, 'RIP') && $de !== $en && $lamStep['machine']['info'] === $de, 'Maschinenhinweis: beide Sprachen gespeichert, Deutsch ausgegeben', [$raw['infoText'] ?? null, $lamStep['machine']['info']]);
    $check($jobReader->machine($raw, false)['info'] === $en && !array_key_exists('infoText', $jobReader->machine($raw, true)), 'Maschinenhinweis: Englisch für englische Benutzer, infoText nicht in der Ausgabe', $jobReader->machine($raw, false));
    $old = ['reason' => 'none', 'candidates' => [], 'info' => 'Alter Hinweis'];
    $check($jobReader->machine($old, false)['info'] === 'Alter Hinweis', 'Maschinenhinweis: Schnappschuss von vor 0.7.1 behält den deutschen Text', $jobReader->machine($old, false));
    $check(in_array('assignStation', $lamStep['allowedActions'], true) && !in_array('start', $lamStep['allowedActions'], true), 'ohne Maschine: assignStation, kein start', $lamStep['allowedActions']);
    $counts = $processes->process($pr['lam'], $admin)['counts'];
    $check($counts['withoutStation'] === 1, 'Prozess zählt Schritte ohne Maschine', $counts);

    // Schritte abarbeiten bis Laminieren
    $steps->finish($job['steps'][0]['id'], 'waiting', null, $admin);
    $steps->finish($job['steps'][1]['id'], 'waiting', null, $admin);
    $take();
    $e = $fails(fn () => $steps->start($lamStep['id'], 'waiting', $admin));
    $check(($e['code'] ?? null) === 'OPUS__STEP_STATION_MISSING' && $e['status'] === 409 && isset($e['meta']['job']), '409: Start ohne Maschine', $e['code'] ?? $e);
    $status = $provider->forLineItem($item['id'], $admin);
    $save('status', $status);
    $check($status['currentStation'] === null && $status['currentProcess'] === ['id' => $pr['lam'], 'label' => 'ZE Laminieren'], 'Provider: currentProcess ohne Station', $status);

    // Maschine wählen (Planer): Station muss zum Prozess gehören und aktiv sein
    $stations->update($st['la'], ['active' => true], $admin);
    $rev = $jobReader->job($jobId, $admin)['revision'];
    $e = $fails(fn () => $steps->assignStation($lamStep['id'], $st['md'], $rev, null, $admin));
    $check(in_array('stationId', $paths($e), true), '422: Station aus anderem Prozess', $e);
    $after = $steps->assignStation($lamStep['id'], $st['la'], $rev, 'Struktur von Hand', $admin);
    $ev = $take();
    $la = $after['steps'][2];
    $check($la['station']['id'] === $st['la'] && in_array('start', $la['allowedActions'], true) && $after['revision'] === $rev + 1, 'Maschine gewählt, Schritt startbar', $la);
    $check(($ev[0]['name'] ?? null) === 'opus.step.ready' && $ev[0]['stationId'] === $st['la'] && $ev[0]['processId'] === $pr['lam'], 'step.ready an der gewählten Station', $ev);
    $check(($after['log'][0]['action'] ?? null) === 'step.station_assigned' && $after['log'][0]['reason'] === 'Struktur von Hand', 'Protokoll step.station_assigned', $after['log'][0] ?? null);
    $e = $fails(fn () => $steps->assignStation($lamStep['id'], $st['la'], $rev, null, $admin));
    $check(($e['code'] ?? null) === 'OPUS__JOB_CHANGED', '409: veraltete revision', $e['code'] ?? $e);
    $steps->start($lamStep['id'], 'waiting', $admin);
    $ev = $take();
    $check(($ev[0]['name'] ?? null) === 'opus.step.started' && $ev[0]['processName'] === 'ZE Laminieren', 'step.started mit Prozess', $ev[0] ?? null);
    $out['events'] = $ev;

    // Simulator mit jobId: actualSteps
    $r = $simulator->simulate(['jobId' => $jobId], $admin);
    $check(count($r['actualSteps']) === 3 && $r['actualSteps'][2]['station']['id'] === $st['la'] && $r['actualSteps'][1]['process']['id'] === $pr['druck'], 'Simulator: actualSteps des Jobs', $r['actualSteps']);

    // Station verlässt einen Prozess: Standardstation wird leer
    $stations->update($st['ma'], ['processId' => $pr['cut']], $admin);
    $check($processes->process($pr['druck'], $admin)['defaultStationId'] === null, 'Station verschoben → Standardstation im alten Prozess leer');
} catch (Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    @mkdir('/tmp/opus-out', 0777, true);
    foreach ($out as $name => $data) {
        file_put_contents('/tmp/opus-out/v07-' . $name . '.json', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    foreach ($ru as $id) { $conn->executeStatement('DELETE FROM ld_opus_routing_rule WHERE id = UNHEX(?)', [$id]); }
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZE %'");
    $conn->executeStatement("DELETE FROM ld_opus_setting_type WHERE `key` LIKE 'ze\\_%'");
    foreach ([...$st, ...$pr, ...$ty, ...$ru] as $id) {
        if (is_string($id)) { $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]); }
    }
    foreach ($otherProcesses as $id) { $conn->executeStatement('UPDATE ld_opus_process SET active = 1 WHERE id = UNHEX(?)', [$id]); }
    foreach ($otherRules as $id) { $conn->executeStatement('UPDATE ld_opus_routing_rule SET active = 1 WHERE id = UNHEX(?)', [$id]); }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZE%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZE %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_setting_type WHERE `key` LIKE 'ze\\_%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZE %'");
    $left += $cleanGroups();
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
