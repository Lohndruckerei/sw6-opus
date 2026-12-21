<?php
// Shop-Test „Prüfliste“ (Vertrag 0.11, N9): Prüfpunkte am Prozess (Prüfung beim Speichern, Vorgaben), Auflösung am
// Schritt (Stückzahl je Motiv, Teilmenge, Material, Option, Einstellung mit Herkunft und Umleit-Vorschlag mit Station,
// emptyLabel, hideIfEmpty, Prüfsatz), Kennzeichen in der Arbeitsliste, „Fertig“ mit Pflicht (422 OPUS__CHECKLIST_INCOMPLETE
// mit meta.job, unbekannte Punkte, ok false), Abweichung check_failed (Grundtext, ok false, Protokoll, Ereignis ohne
// Kundenaktion), Freigabe, eingefrorenes Ergebnis, Prüfliste nur als Hinweis, Laufzettel.
// Legt eigene Einstellungsarten, Prozesse, Stationen, eine Regel und einen Job an (Präfix ZP), setzt die Mensura-Konfiguration
// nur vorübergehend in den Payload einer Bestellposition (danach wie vorher), löst keine opus.*-Ereignisse im Shop aus
// (eigener Dispatcher) und räumt alles wieder ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/ChecklistShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=ChecklistShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Document\JobTicketData;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\ChecklistResolver;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\SettingTypeService;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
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

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$fails = function (callable $fn): ?array {
    try { $fn(); } catch (\Lohndruckerei\Opus\Service\OpusException $e) { return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'params' => $e->getMeta()]; }
    return null;
};

$types = $c->get(SettingTypeService::class);
$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$resolver = $c->get(ChecklistResolver::class);
$ruleService = $c->get(RoutingRuleService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$events = [];
$dispatcher = new EventDispatcher();
$dispatcher->addListener(OpusStepEvent::STEP_PROBLEM_REPORTED, function ($e) use (&$events) { $events[] = $e; });
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, new EventDispatcher(), $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class), $prop($originalJobs, 'shipmentGroupKeeper'));
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $resolver,
    $prop($o, 'shipments'), $prop($o, 'shipmentReader'), $prop($o, 'eventBuilder'));

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position, checklist, checklist_required FROM ld_opus_process WHERE name NOT LIKE 'ZP %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZP%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT `key`, active FROM ld_opus_setting_type WHERE `key` NOT LIKE 'zp\\_%' ORDER BY `key`"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZP %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
];
$before = $foreign();

$ty = []; $st = []; $pr = []; $jobs = []; $payloads = [];
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$item = fn (?array $step, string $key) => array_values(array_filter($step['checklist']['items'] ?? [], fn ($i) => $i['key'] === $key))[0] ?? null;
$tick = fn (array $step, array $without = []) => array_values(array_map(fn ($i) => ['key' => $i['key'], 'ok' => true], array_filter($step['checklist']['items'], fn ($i) => !in_array($i['key'], $without, true))));
$paths = fn (?array $err) => array_column($err['params']['errors'] ?? [], 'path');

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
    // --- Aufbau: Einstellungsarten, Prozesse, Stationen
    $ty['lam'] = $types->create(['key' => 'zp_lam', 'name' => ['de-DE' => 'ZP Laminat', 'en-GB' => 'ZP laminate'], 'kind' => 'select',
        'options' => [['key' => 'a-matt', 'name' => ['de-DE' => 'A matt']], ['key' => 'b-glanz', 'name' => ['de-DE' => 'B glänzend']]]], $admin)['id'];
    $ty['cut'] = $types->create(['key' => 'zp_cut', 'name' => ['de-DE' => 'ZP Schnitt'], 'kind' => 'text'], $admin)['id'];
    foreach (['druck' => 'ZP Druck', 'lam' => 'ZP Laminieren', 'pack' => 'ZP Verpacken', 'aus' => 'ZP Ausgabe'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9400 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZP Druck', 'shortName' => 'ZPDR', 'position' => 9410, 'processId' => $pr['druck']], $admin)['id'];
    $st['druck2'] = $stations->create(['name' => 'ZP Druck 2', 'shortName' => 'ZPDR2', 'position' => 9411, 'processId' => $pr['druck']], $admin)['id'];
    $st['lam'] = $stations->create(['name' => 'ZP Laminieren', 'shortName' => 'ZPLAM', 'position' => 9420, 'processId' => $pr['lam']], $admin)['id'];
    $st['pack'] = $stations->create(['name' => 'ZP Verpacken', 'shortName' => 'ZPPACK', 'position' => 9430, 'processId' => $pr['pack']], $admin)['id'];
    $st['aus'] = $stations->create(['name' => 'ZP Ausgabe', 'shortName' => 'ZPAUS', 'position' => 9440, 'processId' => $pr['aus']], $admin)['id'];
    $processes->update($pr['druck'], ['defaultStationId' => $st['druck2']], $admin);

    // 1. Prüfung beim Speichern
    $err = $fails(fn () => $processes->update($pr['pack'], ['checklist' => [
        ['key' => 'Quantity', 'type' => 'quantity'],
        ['key' => 'a', 'type' => 'setting'],
        ['key' => 'a', 'type' => 'option', 'settingKey' => 'zp_lam'],
        ['key' => 'b', 'type' => 'text'],
        ['key' => 'c', 'type' => 'material', 'rerouteProcessId' => str_repeat('f', 32), 'extra' => 1],
        ['key' => 'd', 'type' => 'farbe', 'label' => ['de-DE' => '']],
    ]], $admin));
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED', 'ungültige Prüfliste → 422', $err);
    $want = ['checklist/0/key', 'checklist/1/settingKey', 'checklist/2/key', 'checklist/2/settingKey', 'checklist/2/group', 'checklist/3/label',
        'checklist/4/extra', 'checklist/4/rerouteProcessId', 'checklist/5/type', 'checklist/5/label'];
    $check(array_diff($want, $paths($err)) === [] && array_diff($paths($err), $want) === [], 'Fehlerpfade je Punkt und Feld', $paths($err));
    $err = $fails(fn () => $processes->update($pr['pack'], ['checklist' => array_fill(0, 21, ['key' => 'x', 'type' => 'text'])], $admin));
    $check($paths($err) === ['checklist'], 'mehr als 20 Punkte → checklist', $paths($err));
    $check($paths($fails(fn () => $processes->update($pr['pack'], ['checklistRequired' => 'ja'], $admin))) === ['checklistRequired'], 'checklistRequired kein bool → 422');
    $fresh = $processes->process($pr['aus'], $admin);
    $check($fresh['checklist'] === [] && $fresh['checklistRequired'] === true, 'neuer Prozess: leere Prüfliste, Pflicht (Vorgabe)', $fresh);

    $p = $processes->update($pr['pack'], ['checklist' => [
        ['key' => 'quantity', 'type' => 'quantity', 'rerouteProcessId' => strtoupper($pr['druck'])],
        ['key' => 'material', 'type' => 'material'],
        ['key' => 'laminat', 'type' => 'option', 'group' => 'laminat', 'hideIfEmpty' => true],
        ['key' => 'lam', 'type' => 'setting', 'settingKey' => 'zp_lam', 'emptyLabel' => ['de-DE' => 'kein Laminat', 'en-GB' => 'no laminate']],
        ['key' => 'cut', 'type' => 'setting', 'settingKey' => 'zp_cut', 'hideIfEmpty' => true],
        ['key' => 'cut2', 'type' => 'setting', 'settingKey' => 'zp_cut'],
        ['key' => 'faltung', 'type' => 'option', 'group' => 'faltung', 'emptyLabel' => ['de-DE' => 'keine Faltung']],
        ['key' => 'sauber', 'type' => 'text', 'label' => ['de-DE' => 'Ware sauber, ohne Kratzer', 'en-GB' => 'Clean, no scratches']],
    ]], $admin);
    $check(count($p['checklist']) === 8 && $p['checklist'][0] == ['key' => 'quantity', 'type' => 'quantity', 'settingKey' => null, 'group' => null, 'label' => null, 'emptyLabel' => null, 'hideIfEmpty' => false, 'rerouteProcessId' => $pr['druck']],
        'Prüfliste gespeichert, Vertragsform mit Vorgaben', $p['checklist'][0] ?? $p);
    $check($p['checklistRequired'] === true && $p['checklist'][3]['emptyLabel'] == ['de-DE' => 'kein Laminat', 'en-GB' => 'no laminate'], 'emptyLabel und Pflicht', $p['checklist'][3]);
    $log = $conn->fetchAssociative('SELECT action, new_value FROM ld_opus_change_log WHERE subject_id = UNHEX(?) ORDER BY created_at DESC LIMIT 1', [$pr['pack']]);
    $check(($log['action'] ?? null) === 'updated' && str_contains((string) $log['new_value'], '"checklist"'), 'Änderungsprotokoll des Prozesses mit checklist', $log);
    $processes->update($pr['aus'], ['checklistRequired' => false, 'checklist' => [['key' => 'blick', 'type' => 'text', 'label' => ['de-DE' => 'Sichtprüfung']]]], $admin);

    // --- Regel und Job: Druck, Laminieren (Laminat aus der Bestellung), Verpacken, Ausgabe
    $ruleService->create(['name' => 'ZP Prüfliste', 'description' => 'Test N9', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zp_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [
            ['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['lam']],
            ['type' => 'addProcess', 'processId' => $pr['pack']], ['type' => 'addProcess', 'processId' => $pr['aus']],
            ['type' => 'setSettingFromOrder', 'processId' => $pr['lam'], 'settingKey' => 'zp_lam', 'source' => ['type' => 'option', 'group' => 'laminat']],
        ]], $admin);
    $row = $conn->fetchAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.payload FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if ($row === false) {
        throw new RuntimeException('keine Bestellposition ohne Job im Shop');
    }
    $payloads[$row['id']] = $row['payload'];
    $payload = is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
    $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zp-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zp-folie', 'name' => 'ZP Folie 7J weiß'],
        'format' => ['width' => 500, 'height' => 300, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 3, 'perMotif' => 5,
        'options' => [['group' => 'zp_test', 'groupName' => 'ZP Test', 'value' => 'ja', 'valueName' => 'ja'], ['group' => 'laminat', 'groupName' => 'Laminat', 'value' => 'b-glanz', 'valueName' => 'B glänzend (Mensura)']]];
    $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $row['id'], \Shopware\Core\Defaults::LIVE_VERSION]);
    $jobs[] = $jobId = $jobService->createForLineItem($row['id'], Context::createDefaultContext(), 'ZP Test', 'Test Prüfliste');
    $conn->executeStatement('UPDATE ld_opus_job SET quantity = 15 WHERE id = UNHEX(?)', [$jobId]);
    $resolver->reset();

    // 2. Auflösung am Schritt
    $job = $reader->job($jobId, $admin);
    $pack = $stepAt($job, 'ZPPACK');
    $lamStep = $stepAt($job, 'ZPLAM');
    $keys = array_column($pack['checklist']['items'] ?? [], 'key');
    $check($keys === ['quantity.1', 'quantity.2', 'quantity.3', 'material', 'laminat', 'lam', 'cut2', 'faltung', 'sauber'], 'Punkte: je Motiv eine Zeile, cut entfällt (hideIfEmpty)', $keys);
    $q2 = $item($pack, 'quantity.2');
    $check($q2 !== null && $q2['itemKey'] === 'quantity' && $q2['label'] === 'Stückzahl Motiv 2 von 3 (500 × 300 mm)' && $q2['expected'] === 5 && $q2['expectedLabel'] === '5 Stk'
        && $q2['motif'] == ['number' => 2, 'of' => 3, 'name' => null] && $q2['source'] === null && $q2['ok'] === null, 'Stückzahl je Motiv (perMotif 5)', $q2);
    $check(($q2['rerouteHint']['processId'] ?? null) === $pr['druck'] && $q2['rerouteHint']['processLabel'] === 'ZP Druck' && ($q2['rerouteHint']['station']['shortName'] ?? null) === 'ZPDR2',
        'Umleit-Vorschlag Druck mit Standardstation ZPDR2', $q2['rerouteHint'] ?? null);
    $m = $item($pack, 'material');
    $check($m['expected'] === 'zp-folie' && $m['expectedLabel'] === 'ZP Folie 7J weiß' && $m['label'] === 'Material' && $m['rerouteHint'] === null, 'Material aus der Bestellung, kein Vorschlag', $m);
    $o = $item($pack, 'laminat');
    $check($o['expected'] === 'b-glanz' && $o['expectedLabel'] === 'B glänzend (Mensura)' && $o['label'] === 'Laminat', 'Option aus der Bestellung (Name der Gruppe)', $o);
    $l = $item($pack, 'lam');
    $check($l['expected'] === 'b-glanz' && $l['expectedLabel'] === 'B glänzend' && $l['label'] === 'ZP Laminat'
        && $l['source'] == ['stepId' => $lamStep['id'], 'processLabel' => 'ZP Laminieren', 'stationName' => 'ZP Laminieren'], 'Einstellung mit Herkunft (Schritt Laminieren)', $l);
    $check(($l['rerouteHint']['processId'] ?? null) === $pr['lam'] && ($l['rerouteHint']['station']['shortName'] ?? null) === 'ZPLAM', 'Vorschlag = Prozess der Herkunft, Station ZPLAM', $l['rerouteHint'] ?? null);
    $c2 = $item($pack, 'cut2');
    $check($c2['expected'] === null && $c2['expectedLabel'] === '–' && $c2['source'] === null && $c2['rerouteHint'] === null, 'Einstellung ohne Wert: „–“, kein Vorschlag', $c2);
    $f = $item($pack, 'faltung');
    $check($f['expected'] === null && $f['expectedLabel'] === 'keine Faltung' && $f['label'] === 'faltung', 'Option ohne Wert: emptyLabel', $f);
    $t = $item($pack, 'sauber');
    $check($t['type'] === 'text' && $t['expected'] === null && $t['expectedLabel'] === '' && $t['label'] === 'Ware sauber, ohne Kratzer', 'Prüfsatz ohne Sollwert', $t);
    $check($pack['checklist']['required'] === true && $pack['checklist']['checkedAt'] === null && $pack['checklist']['checkedBy'] === null, 'Pflicht, noch nicht geprüft');
    $check($lamStep['checklist'] === null && array_key_exists('checklist', $stepAt($job, 'ZPDR2') ?? []) && $stepAt($job, 'ZPDR2')['checklist'] === null, 'Schritte ohne Prüfliste: null', array_map(fn ($s) => [$s['station']['shortName'] ?? null, $s['checklist'] === null], $job['steps']));

    // Teilmenge (16 Stk bei 3 Motiven)
    $conn->executeStatement('UPDATE ld_opus_job SET quantity = 16 WHERE id = UNHEX(?)', [$jobId]);
    $q1 = $item($stepAt($reader->job($jobId, $admin), 'ZPPACK'), 'quantity.1');
    $check($q1['expected'] === null && $q1['expectedLabel'] === 'Teilmenge – gesamt 16 Stk, freie Aufteilung', 'freie Aufteilung: expected null, Teilmenge', $q1);
    $conn->executeStatement('UPDATE ld_opus_job SET quantity = 15 WHERE id = UNHEX(?)', [$jobId]);

    // 3. Arbeitsliste: alle Schritte vor Verpacken erledigt
    $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND position < ?", [$jobId, $pack['position']]);
    $queue = $reader->queue($st['pack'], [], $admin);
    $qi = array_values(array_filter($queue['waiting'], fn ($x) => $x['stepId'] === $pack['id']))[0] ?? null;
    $check(($qi['checklist'] ?? null) == ['required' => true, 'count' => 9], 'Listeneintrag: checklist {required, count 9}', $qi['checklist'] ?? $queue['waiting']);
    // 0.28 (T20-O1): Einstellungen des Schritts am Listeneintrag, gleiche Form wie in der Akte
    $packSettings = $conn->fetchOne('SELECT settings FROM ld_opus_job_step WHERE id = UNHEX(?)', [$pack['id']]);
    $conn->executeStatement('UPDATE ld_opus_job_step SET settings = ? WHERE id = UNHEX(?)', [json_encode([['key' => 'zp_schnitt', 'value' => 'kiss_cut', 'origin' => ['type' => 'manual']]]), $pack['id']]);
    $qi = array_values(array_filter($reader->queue($st['pack'], [], $admin)['waiting'], fn ($x) => $x['stepId'] === $pack['id']))[0] ?? [];
    $check(($qi['settings'][0]['key'] ?? null) === 'zp_schnitt' && ($qi['settings'][0]['value'] ?? null) === 'kiss_cut'
        && $qi['settings'] === $stepAt($reader->job($jobId, $admin), 'ZPPACK')['settings'], '0.28: Listeneintrag mit settings wie die Akte', $qi['settings'] ?? null);
    $conn->executeStatement('UPDATE ld_opus_job_step SET settings = ? WHERE id = UNHEX(?)', [$packSettings, $pack['id']]);

    // 4. „Fertig“ mit Pflicht
    $job = $reader->job($jobId, $admin);
    $pack = $stepAt($job, 'ZPPACK');
    $err = $fails(fn () => $steps->finish($pack['id'], 'waiting', null, $admin, $tick($pack, ['quantity.3', 'cut2'])));
    $check(($err['code'] ?? null) === 'OPUS__CHECKLIST_INCOMPLETE' && $err['status'] === 422, 'fehlende Haken → 422 OPUS__CHECKLIST_INCOMPLETE', $err);
    $check(($err['params']['missing'] ?? null) === ['quantity.3', 'cut2'] && ($err['params']['stepId'] ?? null) === $pack['id'] && ($err['params']['job']['id'] ?? null) === $jobId, 'meta.missing, stepId und job', array_diff_key($err['params'] ?? [], ['job' => 1]));
    $check($fails(fn () => $steps->finish($pack['id'], 'waiting', null, $admin, null))['code'] === 'OPUS__CHECKLIST_INCOMPLETE', 'ohne checklist → 422 (alle fehlen)');
    $err = $fails(fn () => $steps->finish($pack['id'], 'waiting', null, $admin, [['key' => 'gibt_es_nicht', 'ok' => true], ['key' => 'material', 'ok' => false]]));
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $paths($err) === ['checklist/0/key', 'checklist/1/ok'], 'unbekannter Punkt und ok false → 422 mit Pfaden', $err);
    $check($conn->fetchOne('SELECT status FROM ld_opus_job_step WHERE id = UNHEX(?)', [$pack['id']]) === 'waiting', 'nach 422 unverändert wartend');

    // 5. Abweichung check_failed
    $check($paths($fails(fn () => $steps->block($pack['id'], 'waiting', 'check_failed', null, $admin))) === ['checkKeys'], 'check_failed ohne checkKeys → 422');
    $check($paths($fails(fn () => $steps->block($pack['id'], 'waiting', 'misprint', null, $admin, ['lam']))) === ['checkKeys'], 'checkKeys bei anderem Grund → 422');
    $check($paths($fails(fn () => $steps->block($pack['id'], 'waiting', 'check_failed', null, $admin, ['lam', 'xx']))) === ['checkKeys/1'], 'unbekannter Punkt → checkKeys/1');
    $events = [];
    $job = $steps->block($pack['id'], 'waiting', 'check_failed', 'Glänzend statt matt', $admin, ['lam', 'quantity.2']);
    $pack = $stepAt($job, 'ZPPACK');
    $check($pack['status'] === 'blocked' && $pack['blockReasonCode'] === 'check_failed'
        && $pack['blockReason'] === 'Prüfung: ZP Laminat – erwartet B glänzend; Stückzahl Motiv 2 von 3 (500 × 300 mm) – erwartet 5 Stk – Glänzend statt matt', 'angehalten, Grundtext mit Sollwerten und Hinweis', $pack['blockReason']);
    $check($item($pack, 'lam')['ok'] === false && $item($pack, 'quantity.2')['ok'] === false && $item($pack, 'material')['ok'] === null, 'abweichende Punkte ok false, übrige null');
    $bl = array_values(array_filter($job['log'], fn ($x) => $x['action'] === 'step.blocked'))[0] ?? null;
    $check(($bl['newValue']['checkKeys'] ?? null) === ['lam', 'quantity.2'] && ($bl['newValue']['checklist'][0]['ok'] ?? null) === false && $bl['reason'] === 'Glänzend statt matt', 'Protokoll step.blocked mit checkKeys und Punkten', $bl);
    $ev = $events[0] ?? null;
    $vals = $ev?->getValues()['opus'] ?? [];
    $check(($vals['blockReasonCode'] ?? null) === 'check_failed' && ($vals['customerActionRequired'] ?? null) === false, 'Ereignis opus.step.problem_reported: check_failed, keine Kundenaktion', $vals);
    $check(\Lohndruckerei\Opus\Core\Content\JobStep\BlockReason::customerActionRequired('check_failed') === false, 'check_failed: keine Kundenaktion');

    // 6. Freigeben → Punkte wieder offen
    $job = $steps->unblock($pack['id'], 'blocked', 'neu laminiert', $admin);
    $pack = $stepAt($job, 'ZPPACK');
    $check($pack['status'] === 'waiting' && $item($pack, 'lam')['ok'] === null && $conn->fetchOne('SELECT checklist FROM ld_opus_job_step WHERE id = UNHEX(?)', [$pack['id']]) === null, 'nach Freigabe ok null, nichts gespeichert');

    // 7. „Fertig“ mit allen Haken → eingefroren
    $job = $steps->finish($pack['id'], 'waiting', null, $admin, $tick($pack));
    $pack = $stepAt($job, 'ZPPACK');
    $check($pack['status'] === 'done' && count(array_filter($pack['checklist']['items'], fn ($i) => $i['ok'] === true)) === 9, 'fertig, alle 9 Punkte ok true', $pack['checklist']);
    $check(($pack['checklist']['checkedBy']['type'] ?? null) === 'user' && $pack['checklist']['checkedAt'] !== null, 'checkedAt und checkedBy', $pack['checklist']['checkedBy'] ?? null);
    $fl = array_values(array_filter($job['log'], fn ($x) => $x['action'] === 'step.finished' && $x['stepId'] === $pack['id']))[0] ?? null;
    $check(count($fl['newValue']['checklist'] ?? []) === 9 && $fl['newValue']['checklist'][0] == ['key' => 'quantity.1', 'label' => 'Stückzahl Motiv 1 von 3 (500 × 300 mm)', 'expectedLabel' => '5 Stk', 'ok' => true], 'Protokoll step.finished mit checklist', $fl['newValue'] ?? null);
    $processes->update($pr['pack'], ['checklist' => [['key' => 'neu', 'type' => 'text', 'label' => ['de-DE' => 'Neu']]]], $admin);
    $resolver->reset();
    $after = $stepAt($reader->job($jobId, $admin), 'ZPPACK');
    $check(array_column($after['checklist']['items'], 'key') === array_column($pack['checklist']['items'], 'key'), 'fertiger Schritt behält sein Ergebnis nach Änderung am Prozess');

    // 8. Prüfliste nur als Hinweis (Ausgabe: required false) – ohne Haken fertig
    $aus = $stepAt($reader->job($jobId, $admin), 'ZPAUS');
    $check(($aus['checklist']['required'] ?? null) === false, 'Ausgabe: Prüfliste als Hinweis');
    $job = $steps->finish($aus['id'], 'waiting', null, $admin, []);
    $aus = $stepAt($job, 'ZPAUS');
    $check($aus['status'] === 'done' && $aus['checklist']['items'][0]['ok'] === null && $aus['checklist']['required'] === false, 'ohne Haken fertig, ok null gespeichert', $aus['checklist']);

    // 9. Laufzettel
    $ticket = JobTicketData::build($job, null, null, 'de-DE', new \DateTimeImmutable());
    $line = array_values(array_filter($ticket['route'], fn ($x) => $x['shortName'] === 'ZPPACK'))[0]['checks'] ?? [];
    $check(count($line) === 9 && $line[1] == ['label' => 'Stückzahl Motiv 2 von 3 (500 × 300 mm)', 'expected' => '5 Stk', 'ok' => true], 'Laufzettel: Kästchen je Punkt mit Sollwert', $line[1] ?? $line);
    $check((array_values(array_filter($ticket['route'], fn ($x) => $x['shortName'] === 'ZPLAM'))[0]['checks'] ?? null) === [], 'Laufzettel: Schritt ohne Prüfliste ohne Kästchen');
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, \Shopware\Core\Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZP %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZP %'");
    $conn->executeStatement('UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE \'ZP %\'');
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZP %'");
    $conn->executeStatement("DELETE FROM ld_opus_setting_type WHERE `key` LIKE 'zp\\_%'");
    foreach ([...array_values($st), ...array_values($pr), ...array_values($ty), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZP%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZP %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_setting_type WHERE `key` LIKE 'zp\\_%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZP %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2] && $after[3] === $before[3], 'fremde Prozesse, Stationen, Einstellungsarten und Regeln unverändert');
    $check($after[4] === $before[4], 'Änderungsprotokoll wie vorher', [$before[4], $after[4]]);
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, \Shopware\Core\Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payload der Bestellposition wie vorher', array_keys($payloads));
    $left += $cleanGroups();
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
