<?php
// Shop-Test „Folgeauftrag“ (Vertrag 0.9): Mensura payload.ldMensura.repeatOf → Vorauftrag suchen, Einstellungen mit repeat
// übernehmen (vor setSetting aus Regeln, wenn die Station sie kann), Station des Vorauftrags vor preferStation; Gegner:
// Stationsaktion (pinned), inaktiv/gelöscht/anderer Prozess, Fähigkeit, excludeStation. job.repeatOf, queueItem.repeatOf,
// Herkunft repeat am Schritt, Protokoll job.repeat_of, Einstellungsart repeat (Anlegen, Ändern, Änderungsprotokoll).
// Legt eigene Einstellungsarten, Prozesse, Stationen und Jobs an (Präfix ZR), setzt repeatOf nur vorübergehend in den
// Payload von zwei Bestellpositionen (danach wie vorher), löst keine opus.*-Ereignisse aus (eigener Dispatcher) und räumt ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/RepeatShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=RepeatShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Migration\Migration1796001400OpusRepeat;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\SettingTypeService;
use Lohndruckerei\Opus\Service\StationService;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\EventDispatcher\EventDispatcher;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create('prod', false, $classLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);
(new Migration1796001400OpusRepeat())->update($conn); // idempotent; ldtest führt keine Migrationen aus

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);
$fails = function (callable $fn): ?array {
    try { $fn(); } catch (\Shopware\Core\Framework\HttpException $e) { return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'params' => $e->getParameters()]; }
    return null;
};

$types = $c->get(SettingTypeService::class);
$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$engine = $c->get(RoutingEngine::class);
// JobService mit eigenem Dispatcher: keine opus.*-Ereignisse an Ordo/Proba (fremde Daten bleiben unberührt)
$original = $c->get(JobService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($original, 'actorResolver'), $conn, new EventDispatcher(), $engine, $prop($original, 'shipmentGroupKeeper'));

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZR %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZR%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT `key`, `repeat`, active FROM ld_opus_setting_type WHERE `key` NOT LIKE 'zr\\_%' ORDER BY `key`"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
];
$before = $foreign();

$ty = []; $st = []; $pr = []; $jobs = []; $payloads = [];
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
    // --- Einstellungsart repeat (Anlegen, Ändern, Prüfung, Änderungsprotokoll)
    $t = $types->create(['key' => 'zr_mode', 'name' => ['de-DE' => 'ZR Modus', 'en-GB' => 'ZR mode'], 'kind' => 'select', 'repeat' => true,
        'options' => [['key' => 'a', 'name' => ['de-DE' => 'A']], ['key' => 'b', 'name' => ['de-DE' => 'B']], ['key' => 'c', 'name' => ['de-DE' => 'C']], ['key' => 'd', 'name' => ['de-DE' => 'D']]]], $admin);
    $ty['mode'] = $t['id'];
    $check($t['repeat'] === true, 'Einstellungsart mit repeat true angelegt', $t);
    $t = $types->create(['key' => 'zr_preset', 'name' => ['de-DE' => 'ZR Vorlage'], 'kind' => 'text'], $admin);
    $ty['preset'] = $t['id'];
    $check($t['repeat'] === false, 'Einstellungsart ohne repeat: Vorgabe false', $t['repeat']);
    $t = $types->update($ty['preset'], ['repeat' => true], $admin);
    $log = $conn->fetchAssociative("SELECT old_value, new_value FROM ld_opus_change_log WHERE subject_id = UNHEX(?) AND action = 'updated' ORDER BY created_at DESC LIMIT 1", [$ty['preset']]);
    $check($t['repeat'] === true && is_array($log) && json_decode((string) $log['new_value'], true) === ['repeat' => true] && json_decode((string) $log['old_value'], true) === ['repeat' => false], 'repeat ändern: gespeichert, Änderungsprotokoll alt/neu', [$t['repeat'], $log]);
    $ty['speed'] = $types->create(['key' => 'zr_speed', 'name' => ['de-DE' => 'ZR Tempo'], 'kind' => 'number'], $admin)['id'];
    $e = $fails(fn () => $types->update($ty['speed'], ['repeat' => 'ja'], $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED', '422: repeat kein bool', $e);
    $listed = array_column($types->list($admin)['settingTypes'], null, 'key');
    $check(($listed['zr_mode']['repeat'] ?? null) === true && ($listed['zr_speed']['repeat'] ?? null) === false, 'Liste der Einstellungsarten mit repeat', [$listed['zr_mode']['repeat'] ?? null, $listed['zr_speed']['repeat'] ?? null]);

    // --- Prozesse und Stationen (Druck und Schnitt Pflicht, Lack nur per Regel → im neuen Job nicht in der Route)
    $pr['druck'] = $processes->create(['name' => ['de-DE' => 'ZR Druck'], 'position' => 1], $admin)['id'];
    $pr['schnitt'] = $processes->create(['name' => ['de-DE' => 'ZR Schnitt'], 'position' => 2], $admin)['id'];
    $pr['lack'] = $processes->create(['name' => ['de-DE' => 'ZR Lack'], 'position' => 3, 'mode' => 'rule'], $admin)['id'];
    $mk = fn (string $name, string $short, int $pos, string $process, array $extra = []) => $stations->create(['name' => $name, 'shortName' => $short, 'position' => $pos, 'processId' => $process] + $extra, $admin)['id'];
    $st['A'] = $mk('ZR A', 'ZRA', 9301, $pr['druck'], ['capabilities' => ['zr_mode' => ['values' => ['a']]], 'defaults' => ['zr_speed' => 7]]);
    $st['B'] = $mk('ZR B', 'ZRB', 9302, $pr['druck'], ['capabilities' => ['zr_mode' => ['values' => ['a', 'b']]], 'defaults' => ['zr_speed' => 7]]);
    $st['C'] = $mk('ZR C', 'ZRC', 9303, $pr['druck'], ['capabilities' => ['zr_mode' => ['values' => ['a', 'b', 'c']]]]);
    $st['D'] = $mk('ZR D', 'ZRD', 9304, $pr['druck'], ['capabilities' => ['zr_mode' => ['values' => ['a', 'b', 'c', 'd']]], 'active' => false]);
    $st['S1'] = $mk('ZR S1', 'ZRS1', 9311, $pr['schnitt']);
    $st['S2'] = $mk('ZR S2', 'ZRS2', 9312, $pr['schnitt']);
    $st['L'] = $mk('ZR L', 'ZRL', 9321, $pr['lack']);
    $processes->update($pr['druck'], ['defaultStationId' => $st['A']], $admin);
    $processes->update($pr['schnitt'], ['defaultStationId' => $st['S1']], $admin);

    // --- Routing mit Vorauftrag (eigene Regeln: setSetting zr_mode a und preferStation ZR A für Druck)
    $rule = fn (array $actions) => ['id' => null, 'name' => 'ZR Regel', 'priority' => 0, 'conditions' => null, 'actions' => $actions, 'draft' => false];
    $base = [['type' => 'setSetting', 'processId' => $pr['druck'], 'settingKey' => 'zr_mode', 'value' => 'a'], ['type' => 'preferStation', 'stationId' => $st['A']]];
    $prev = fn (array $druck, array $more = []) => ['jobNumber' => 'ZR-1', 'processes' => [$pr['druck'] => $druck + ['stationName' => null]] + $more];
    $run = fn (?array $repeat, array $actions = []) => $engine->run(RoutingInput::fromConfiguration(null, 1, false)->withRepeat($repeat), [$rule([...$base, ...$actions])]);
    $stepOf = function (array $result, string $pid): ?array { foreach ($result['steps'] as $s) { if ($s['processId'] === $pid) { return $s; } } return null; };
    $setting = function (array $step, string $key): ?array { foreach ($step['settings'] as $s) { if ($s['key'] === $key) { return $s; } } return null; };
    $cand = fn (array $step, string $sid) => array_values(array_filter($step['machine']['candidates'], fn ($x) => $x['stationId'] === $sid))[0]['result'] ?? null;
    $results = fn (?array $repeat, string $part) => array_map(fn ($x) => [$x['key'] ?? $x['stationId'], $x['result']], $repeat[$part] ?? []);

    // 1. Vorauftrag schlägt Regel (setSetting und preferStation)
    $r = $run($prev(['stationId' => $st['B'], 'settings' => ['zr_mode' => 'b', 'zr_preset' => 'P1', 'zr_speed' => 5]],
        [$pr['schnitt'] => ['stationId' => $st['S2'], 'stationName' => null, 'settings' => []], $pr['lack'] => ['stationId' => $st['L'], 'stationName' => null, 'settings' => ['zr_preset' => 'L1']]]));
    $d = $stepOf($r, $pr['druck']);
    $check($d['stationId'] === $st['B'] && $d['machine']['reason'] === 'repeat' && $cand($d, $st['A']) === 'capability' && $cand($d, $st['C']) === 'not_preferred', 'Station des Vorauftrags vor preferStation: ZR B, reason repeat; ZR A kann b nicht, ZR C not_preferred', $d['machine']);
    $check(array_values(array_filter($d['machine']['candidates'], fn ($x) => $x['result'] === 'not_preferred' && $x['ruleId'] !== null)) === [], 'not_preferred ohne Regel');
    $check($d['machine']['info'] === 'Wie Vorauftrag ZR-1: ZR B (gleiche Farbe)', 'Satz zur Maschinenwahl', $d['machine']['info']);
    $m = $setting($d, 'zr_mode');
    $check($m['value'] === 'b' && $m['origin']['type'] === 'repeat' && ($m['origin']['repeatJobNumber'] ?? null) === 'ZR-1', 'zr_mode b vom Vorauftrag schlägt setSetting a (Herkunft repeat)', $m);
    $check(($setting($d, 'zr_preset')['origin']['type'] ?? null) === 'repeat' && $setting($d, 'zr_speed') === ['key' => 'zr_speed', 'value' => 7, 'origin' => ['type' => 'default', 'ruleId' => null, 'ruleName' => null]], 'zr_preset übernommen; zr_speed (ohne repeat) nicht, Vorgabe der Station', [$setting($d, 'zr_preset'), $setting($d, 'zr_speed')]);
    $s = $stepOf($r, $pr['schnitt']);
    $check($s['stationId'] === $st['S2'] && $s['machine']['reason'] === 'repeat', 'Schnitt: ZR S2 wie Vorauftrag statt Standardstation', $s['machine']['reason']);
    $check($stepOf($r, $pr['lack']) === null, 'Lack nicht in der Route (Route nur aus neuer Konfiguration)');
    $check($results($r['repeat'], 'settings') === [['zr_mode', 'applied'], ['zr_preset', 'applied'], ['zr_preset', 'not_in_route']], 'Ergebnis Einstellungen applied, applied, not_in_route', $r['repeat']['settings'] ?? null);
    $check($results($r['repeat'], 'machines') === [[$st['B'], 'chosen'], [$st['S2'], 'chosen']], 'Ergebnis Maschinen chosen (Druck, Schnitt)', $r['repeat']['machines'] ?? null);

    // 2. Maschine inaktiv, Wert c kann nur ZR C → Einstellung übernommen, andere Maschine
    $r = $run($prev(['stationId' => $st['D'], 'settings' => ['zr_mode' => 'c']]));
    $d = $stepOf($r, $pr['druck']);
    $check($d['stationId'] === $st['C'] && $d['machine']['reason'] === 'only' && $cand($d, $st['A']) === 'capability' && $setting($d, 'zr_mode')['origin']['type'] === 'repeat', 'inaktiv: ZR C (nur sie kann c), zr_mode c übernommen', [$d['machine']['reason'], $setting($d, 'zr_mode')]);
    $check($results($r['repeat'], 'machines') === [[$st['D'], 'inactive']], 'Ergebnis Maschine inactive', $r['repeat']['machines']);

    // 3. Wert d kann keine aktive Station → Wahl nach Regeln, Regelwert bleibt (capability)
    $r = $run($prev(['stationId' => $st['D'], 'settings' => ['zr_mode' => 'd']]));
    $d = $stepOf($r, $pr['druck']);
    $check($d['stationId'] === $st['A'] && $d['machine']['reason'] === 'preferred' && $setting($d, 'zr_mode')['value'] === 'a' && $setting($d, 'zr_mode')['origin']['type'] === 'rule', 'Fähigkeit: keine Maschine für d → Regel (ZR A, zr_mode a)', [$d['stationId'], $d['machine']['reason'], $setting($d, 'zr_mode')]);
    $check($results($r['repeat'], 'settings') === [['zr_mode', 'capability']], 'Ergebnis Einstellung capability', $r['repeat']['settings']);

    // 4. excludeStation schlägt den Vorauftrag
    $r = $run($prev(['stationId' => $st['B'], 'settings' => ['zr_mode' => 'b']]), [['type' => 'excludeStation', 'stationId' => $st['B']]]);
    $d = $stepOf($r, $pr['druck']);
    $check($d['stationId'] === $st['C'] && $cand($d, $st['B']) === 'excluded' && $setting($d, 'zr_mode')['value'] === 'b', 'excludeStation: ZR B ausgeschlossen, ZR C mit zr_mode b', [$d['stationId'], $d['machine']['candidates']]);
    $check($results($r['repeat'], 'machines') === [[$st['B'], 'excluded']], 'Ergebnis Maschine excluded', $r['repeat']['machines']);

    // 5. Station inzwischen in einem anderen Prozess, 6. gelöscht
    $r = $run($prev(['stationId' => $st['S1'], 'settings' => []]));
    $check($stepOf($r, $pr['druck'])['stationId'] === $st['A'] && $results($r['repeat'], 'machines') === [[$st['S1'], 'other_process']], 'anderer Prozess: other_process, Regel wählt ZR A', $r['repeat']['machines']);
    $gone = $hex('00ffee');
    $r = $run($prev(['stationId' => $gone, 'settings' => ['zr_mode' => 'b']]));
    $check($stepOf($r, $pr['druck'])['stationId'] === $st['B'] && $results($r['repeat'], 'machines') === [[$gone, 'deleted']], 'gelöscht: deleted; zr_mode b → nur ZR B/C können b, preferStation ZR A fällt (Fähigkeit) → ZR B', [$stepOf($r, $pr['druck'])['stationId'], $r['repeat']['machines']]);

    // 7. Stationsaktion schlägt den Vorauftrag (pinned); zr_mode b gilt, weil ZR C es kann
    $r = $run($prev(['stationId' => $st['B'], 'settings' => ['zr_mode' => 'b']]), [['type' => 'replaceStation', 'stationId' => $st['B'], 'withStationId' => $st['C']]]);
    $d = $stepOf($r, $pr['druck']);
    $check($d['stationId'] === $st['C'] && $d['machine']['reason'] === 'pinned' && $results($r['repeat'], 'machines') === [[$st['B'], 'pinned']] && $setting($d, 'zr_mode')['origin']['type'] === 'repeat', 'Stationsaktion: pinned, ZR C, zr_mode b übernommen', [$d['machine']['reason'], $r['repeat']['machines'] ?? null]);

    // 8. ohne Vorauftrag wie bisher
    $r = $run(null);
    $d = $stepOf($r, $pr['druck']);
    $check($r['repeat'] === null && $d['stationId'] === $st['A'] && $d['machine']['reason'] === 'preferred' && $setting($d, 'zr_mode')['origin']['type'] === 'rule', 'ohne Vorauftrag: unverändert (Regel)', [$r['repeat'], $d['machine']['reason']]);

    // --- Job-Anlage mit Vorauftrag (gespeicherte Regeln; die ZR-Prozesse berührt keine)
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.version_id, oli.order_id, oli.order_version_id, oli.position, oli.label, oli.payload, o.order_number
        FROM order_line_item oli JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 4", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if (count($items) < 4) {
        throw new RuntimeException('keine vier Bestellpositionen ohne Job im Shop');
    }
    $old = '2026-11-01 08:00:00.000';
    $jobPrev = $hex('00c901'); $jobCancelled = $hex('00c902');
    $insertJob = function (string $id, string $number, array $item, string $status, string $created, array $rows) use ($conn, $bin) {
        $conn->insert('ld_opus_job', ['id' => $bin($id), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => hex2bin($item['id']), 'order_line_item_version_id' => $item['version_id'], 'job_number' => $number, 'status' => $status, 'priority' => 0, 'express' => 0, 'revision' => 0, 'label' => 'ZR Vorauftrag', 'created_at' => $created]);
        foreach ($rows as $i => [$sid, $pid, $stepStatus, $settings]) {
            $conn->insert('ld_opus_job_step', ['id' => random_bytes(16), 'job_id' => $bin($id), 'station_id' => $bin($sid), 'process_id' => $bin($pid), 'position' => $i + 1, 'status' => $stepStatus, 'origin_type' => 'route',
                'settings' => json_encode(array_map(fn ($k, $v) => ['key' => $k, 'value' => $v, 'origin' => ['type' => 'rule', 'ruleId' => null, 'ruleName' => null]], array_keys($settings), $settings)), 'created_at' => $created]);
        }
    };
    // Vorauftrag: Druck A übersprungen, B erledigt (zählt), C offen danach (zählt nicht); Schnitt S2 offen (letzter nicht übersprungener); Lack erledigt
    $insertJob($jobPrev, 'ZR-1', $items[0], 'in_progress', $old, [
        [$st['A'], $pr['druck'], 'skipped', ['zr_mode' => 'a']],
        [$st['B'], $pr['druck'], 'done', ['zr_mode' => 'b', 'zr_preset' => 'P1', 'zr_speed' => 5]],
        [$st['C'], $pr['druck'], 'waiting', ['zr_mode' => 'c']],
        [$st['S2'], $pr['schnitt'], 'waiting', []],
        [$st['L'], $pr['lack'], 'done', ['zr_preset' => 'L1']],
    ]);
    // neuerer, abgebrochener Job derselben Position: zählt nicht, solange es einen anderen gibt
    $insertJob($jobCancelled, 'ZR-1-2', $items[0], 'cancelled', '2026-11-20 08:00:00.000', [[$st['C'], $pr['druck'], 'done', ['zr_mode' => 'c']]]);
    foreach ([['zr_motiv_alt.pdf', 1, '2026-11-02 08:00:00.000'], ['zr_motiv.pdf', 2, null]] as [$name, $version, $superseded]) {
        $conn->insert('ld_opus_job_file', ['id' => random_bytes(16), 'job_id' => $bin($jobPrev), 'kind' => 'artwork', 'name' => $name, 'version_number' => $version, 'page_count' => 1, 'superseded_at' => $superseded, 'created_at' => $old]);
    }

    $setRepeat = function (array $item, array $repeatOf) use ($conn, &$payloads) {
        $payloads[$item['id']] = $item['payload'];
        $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        $payload['ldMensura'] = (is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : []) + ['repeatOf' => $repeatOf];
        $payload['ldMensura']['repeatOf'] = $repeatOf;
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = ?', [json_encode($payload), $item['id'], $item['version_id']]);
    };

    // 9. gefunden
    $setRepeat($items[1], ['lineItemId' => $items[0]['id'], 'orderNumber' => $items[0]['order_number'], 'source' => 'reorder', 'filesReused' => true]);
    $jobs[] = $newId = $jobService->createForLineItem($items[1]['id'], Context::createDefaultContext(), 'ZR Test', 'Test Folgeauftrag');
    $job = $reader->job($newId, $admin);
    $ro = $job['repeatOf'];
    $ref = $items[0]['order_number'] . ' - ' . $items[0]['position']; // 0.15: „Best.-Nr. - Pos.“
    $check($ro !== null && $ro['found'] === true && $ro['jobId'] === $jobPrev && $ro['jobNumber'] === 'ZR-1' && $ro['jobStatus'] === 'in_progress', 'Akte: Vorauftrag ZR-1 gefunden (nicht der neuere abgebrochene)', $ro);
    $check($ro['lineItemId'] === $items[0]['id'] && $ro['orderNumber'] === $items[0]['order_number'] && $ro['position'] === (int) $items[0]['position'] && $ro['source'] === 'reorder' && $ro['filesReused'] === true && $ro['lineItemLabel'] === $items[0]['label'], 'Akte: Bezug aus Mensura und Position', $ro);
    $check(array_map(fn ($x) => [$x['processLabel'], $x['key'], $x['label'], $x['valueLabel'], $x['result']], $ro['settings']) === [['ZR Druck', 'zr_mode', 'ZR Modus', 'B', 'applied'], ['ZR Druck', 'zr_preset', 'ZR Vorlage', 'P1', 'applied'], ['ZR Lack', 'zr_preset', 'ZR Vorlage', 'L1', 'not_in_route']], 'Akte: settings (letzter erledigter Schritt je Prozess)', $ro['settings']);
    $check(array_map(fn ($x) => [$x['processLabel'], $x['station']['shortName'], $x['result']], $ro['machines']) === [['ZR Druck', 'ZRB', 'chosen'], ['ZR Schnitt', 'ZRS2', 'chosen']], 'Akte: machines', $ro['machines']);
    $check($ro['files'] === [['name' => 'zr_motiv.pdf', 'versionNumber' => 2, 'pageCount' => 1]], 'Akte: files (aktuelle Version)', $ro['files']);
    $check($ro['info'] === 'Wie ' . $ref . ' (Arbeitsauftrag ZR-1): ZR Modus und ZR Vorlage übernommen, ZR B wieder gewählt, ZR S2 wieder gewählt.', 'Akte: info', $ro['info']);
    $d = array_values(array_filter($job['steps'], fn ($x) => ($x['process']['id'] ?? null) === $pr['druck']))[0];
    $m = array_values(array_filter($d['settings'], fn ($x) => $x['key'] === 'zr_mode'))[0] ?? null;
    $check($d['station']['id'] === $st['B'] && $d['machine']['reason'] === 'repeat' && $m['origin'] === ['type' => 'repeat', 'ruleId' => null, 'ruleName' => null, 'repeatJobNumber' => 'ZR-1'], 'Schritt Druck: ZR B, reason repeat, Herkunft repeat mit repeatJobNumber', [$d['station']['id'], $d['machine']['reason'], $m]);
    $logs = array_values(array_filter($job['log'], fn ($l) => in_array($l['action'], ['job.created', 'job.repeat_of'], true)));
    $check(array_column($logs, 'action') === ['job.repeat_of', 'job.created'], 'Protokoll: job.repeat_of direkt nach job.created', array_column($logs, 'action'));
    $rl = $logs[0] ?? [];
    $check(($rl['reason'] ?? null) === 'Einstellungen wie ' . $ref . ' (Arbeitsauftrag ZR-1)' && ($rl['actor']['name'] ?? null) === 'ZR Test', 'Protokoll: Grund und Akteur', $rl);
    $sorted = function (?array $a) { if ($a !== null) { ksort($a); } return $a; };
    $check($sorted($rl['newValue'] ?? null) === $sorted(['found' => true, 'jobNumber' => 'ZR-1', 'orderNumber' => $items[0]['order_number'], 'position' => (int) $items[0]['position'], 'applied' => ['zr_mode', 'zr_preset'], 'preferredStation' => 'ZR B']), 'Protokoll: newValue', $rl['newValue'] ?? null);
    $q = $reader->queue($st['B'], [], $admin);
    $item = array_values(array_filter($q['waiting'] ?? [], fn ($x) => $x['job']['id'] === $newId))[0] ?? null;
    $check(($item['repeatOf'] ?? null) === ['orderNumber' => $items[0]['order_number'], 'position' => (int) $items[0]['position'], 'reference' => $ref, 'jobNumber' => 'ZR-1', 'found' => true], 'Liste ZR B: Kennzeichen repeatOf mit reference (0.15)', $item['repeatOf'] ?? $q);
    $check($jobService->createForLineItem($items[1]['id'], Context::createDefaultContext(), 'ZR Test') === $newId, 'zweiter Aufruf: derselbe Job (idempotent)');

    // 10. nicht gefunden (Position ohne Opus-Job)
    $setRepeat($items[2], ['lineItemId' => $items[3]['id'], 'orderNumber' => 'ZR-TEST', 'source' => 'unbekannt']);
    $jobs[] = $newId = $jobService->createForLineItem($items[2]['id'], Context::createDefaultContext(), 'ZR Test');
    $job = $reader->job($newId, $admin);
    $ro = $job['repeatOf'];
    $ref = 'ZR-TEST - ' . $items[3]['position'];
    $check($ro['found'] === false && $ro['jobId'] === null && $ro['jobNumber'] === null && $ro['jobStatus'] === null && $ro['settings'] === [] && $ro['machines'] === [] && $ro['files'] === [] && $ro['source'] === 'configurator' && $ro['filesReused'] === false, 'nicht gefunden: found false, leer, source unbekannt → configurator', $ro);
    $check($ro['info'] === 'Vorauftrag ' . $ref . ' nicht intern gefertigt – normales Routing.', 'nicht gefunden: info', $ro['info']);
    $d = array_values(array_filter($job['steps'], fn ($x) => ($x['process']['id'] ?? null) === $pr['druck']))[0];
    $check($d['station']['id'] === $st['A'] && $d['machine']['reason'] === 'default', 'nicht gefunden: normales Routing (Standardstation)', [$d['station']['id'], $d['machine']['reason']]);
    $rl = array_values(array_filter($job['log'], fn ($l) => $l['action'] === 'job.repeat_of'))[0] ?? [];
    $check(($rl['reason'] ?? null) === 'Vorauftrag ' . $ref . ' nicht intern gefertigt – normales Routing' && ($rl['newValue']['found'] ?? null) === false && array_key_exists('preferredStation', $rl['newValue'] ?? []) && $rl['newValue']['preferredStation'] === null, 'nicht gefunden: Protokoll', $rl);
    $q = $reader->queue($st['A'], [], $admin);
    $item = array_values(array_filter($q['waiting'] ?? [], fn ($x) => $x['job']['id'] === $newId))[0] ?? null;
    $check(($item['repeatOf']['found'] ?? null) === false && array_key_exists('jobNumber', $item['repeatOf'] ?? []) && $item['repeatOf']['jobNumber'] === null, 'Liste ZR A: Kennzeichen found false', $item['repeatOf'] ?? null);

    // 11. Nachbestellung (Partnerportal, source reorder): Bestellnummer fehlt im Payload, filesReused nicht als bool
    $setRepeat($items[3], ['lineItemId' => $items[0]['id'], 'source' => 'reorder', 'filesReused' => 'true']);
    $jobs[] = $newId = $jobService->createForLineItem($items[3]['id'], Context::createDefaultContext(), 'ZR Test');
    $job = $reader->job($newId, $admin);
    $ro = $job['repeatOf'];
    $check($ro['found'] === true && $ro['jobNumber'] === 'ZR-1' && $ro['lineItemId'] === $items[0]['id'], 'reorder: Vorauftrag gefunden', $ro);
    $check($ro['source'] === 'reorder' && $ro['filesReused'] === false, 'reorder: filesReused nur bei echtem true', [$ro['source'], $ro['filesReused']]);
    $check($ro['orderNumber'] === $items[0]['order_number'] && $ro['position'] === (int) $items[0]['position'], 'reorder: Bestellnummer und Position aus der Bestellung', [$ro['orderNumber'], $ro['position']]);
    $ticket = fn (string $locale) => array_values(array_filter(
        \Lohndruckerei\Opus\Document\JobTicketData::build($job, null, null, $locale, new \DateTimeImmutable())['configuration'] ?? [],
        fn ($row) => in_array($row['label'] ?? null, ['Vorauftrag', 'Previous order'], true),
    ))[0]['value'] ?? null;
    $check($ticket('de-DE') === 'Wie ' . $items[0]['order_number'] . ' - ' . $items[0]['position'] . ' (Arbeitsauftrag ZR-1)', 'Laufzettel: Zeile Vorauftrag (de, 0.15)', $ticket('de-DE'));
    $check($ticket('en-GB') === 'As ' . $items[0]['order_number'] . ' - ' . $items[0]['position'] . ' (work order ZR-1)', 'Laufzettel: Zeile Vorauftrag (en, 0.15)', $ticket('en-GB'));
    $check(($job['repeatOf']['reference'] ?? null) === $items[0]['order_number'] . ' - ' . $items[0]['position'], 'Akte: repeatOf.reference (0.15)', $job['repeatOf']['reference'] ?? null);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, \Shopware\Core\Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_job WHERE job_number LIKE 'ZR-%'");
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZR %'");
    $conn->executeStatement("DELETE FROM ld_opus_setting_type WHERE `key` LIKE 'zr\\_%'");
    foreach ([...array_values($st), ...array_values($pr), ...array_values($ty)] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job WHERE job_number LIKE 'ZR-%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZR%'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZR %'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_setting_type WHERE `key` LIKE 'zr\\_%'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Einstellungsarten unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, \Shopware\Core\Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payload der Bestellpositionen wie vorher', array_keys($payloads));
    $left += $cleanGroups();
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
