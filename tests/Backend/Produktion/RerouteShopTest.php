<?php
// Shop-Test Vertrag 0.8 „Umleiten und Verschieben (N5)“:
// - reroute-preview und reroute: Rücksprung mit Vorschlag (Maschine neu nach den Regeln), andere Maschine, nach vorn,
//   zurück zur Datenprüfung; Fehler 422/409 (gleiche Station, Sonstiges ohne Hinweis, Stand der Route, Datentausch,
//   nicht dran).
// - Ausgangsschritt skipped mit reroute, neue Schritte origin reroute, offRoute an Akte, Warteschlange und JobStatusProvider.
// - Ereignisse: opus.step.rerouted (reroute-Objekt, eventId), Reihenfolge rerouted → skipped → ready, eventId an allen,
//   occurredAt je Job streng steigend.
// - Proba-Freigabe nach „zurück zur Prüfung“ erledigt den offenen Schritt Datenprüfung, auch bei gleicher versionId.
// - 0.8.1: stationCounts.offRoute und StationReader::rerouteTargets (Ziele für das Umleiten).
// Legt eigene Prozesse, Stationen und Jobs an (Präfix ZR), fasst fremde Daten (Startdaten) nicht an, prüft das und
// räumt alles wieder ab, ld_opus_change_log eingeschlossen.
// Schreibt die Ereignisse nach /tmp/opus-out/events-v08.json (ldtest.sh gibt sie aus, Prüfung gegen events.schema.json).
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/RerouteShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=RerouteShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
// Die Migration 1796001300 ist idempotent; der Test führt sie selbst aus, falls database:migrate noch fehlt.
declare(strict_types=1);

use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Migration\Migration1796001300OpusReroute;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\ProcessService;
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
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);

(new Migration1796001300OpusReroute())->update($conn);

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$steps = $c->get(StepService::class);
$reader = $c->get(JobReader::class);
$stationReader = $c->get(StationReader::class);
$provider = $c->get(JobStatusProvider::class);
$handover = $c->get(ArtworkHandoverService::class);
$dispatcher = $c->get('event_dispatcher');
$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);
$proba = new Actor(LogActor::INTEGRATION, 'Proba');

// Ereignisse mitschneiden (nur die unserer Test-Jobs)
$events = [];
$all = [];
$ourJobs = [];
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function (OpusStepEvent $e) use (&$events, &$all, &$ourJobs) {
        if (in_array($e->getJobId(), $ourJobs, true)) {
            $events[] = $e->getValues()['opus'];
            $all[] = $e->getValues()['opus'];
        }
    });
}
$take = function () use (&$events): array { $out = $events; $events = []; return $out; };
$names = fn (array $list) => array_column($list, 'name');
$stepOf = fn (array $job, string $id) => array_values(array_filter($job['steps'], fn ($s) => $s['id'] === $id))[0] ?? null;
$at = fn (array $job, int $position) => $job['steps'][$position - 1];
$ts = fn (array $e) => (new DateTimeImmutable($e['occurredAt']))->getTimestamp();

// Stand der fremden Daten (Startdaten) vorher, zum Vergleich am Ende
$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZR %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, in_default_route, position, defaults, capabilities FROM ld_opus_station WHERE short_name NOT LIKE 'ZR%' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_routing_rule'),
];
$before = $foreign();

$st = []; $pr = [];
$jobA = $hex('00a801'); $jobB = $hex('00a802');
$version = $hex('00aa81');
try {
    // --- Aufbau: eigene Prozesse (nur per Regel, kommen in keiner Route vor) und Stationen
    foreach (['DC' => 'ZR Prüfung', 'DR' => 'ZR Druck', 'LA' => 'ZR Laminieren', 'SC' => 'ZR Schneiden', 'VP' => 'ZR Verpacken', 'EX' => 'ZR Extra'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name], 'position' => 9100 + count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $mk = function (string $k, string $name, string $process, array $extra = []) use ($stations, $admin, $pr, &$st) {
        $st[$k] = $stations->create(['name' => $name, 'shortName' => 'ZR' . $k, 'position' => 9110 + count($st), 'processId' => $pr[$process]] + $extra, $admin)['id'];
    };
    $mk('DC', 'ZR Datenprüfung', 'DC', ['dataCheck' => true, 'statusOnStart' => ['key' => 'zr_check', 'label' => 'Prüfung ZR']]);
    $mk('DA', 'ZR Drucker A', 'DR', ['statusOnStart' => ['key' => 'zr_print_a', 'label' => 'Druck A']]);
    $mk('DB', 'ZR Drucker B', 'DR', ['statusOnStart' => ['key' => 'zr_print_b', 'label' => 'Druck B']]);
    $mk('LA', 'ZR Laminator', 'LA', ['statusOnStart' => ['key' => 'zr_lam', 'label' => 'Laminieren ZR']]);
    $mk('SC', 'ZR Plotter', 'SC');
    $mk('VP', 'ZR Packtisch', 'VP');
    $mk('EX', 'ZR Entgitterer', 'EX');
    $processes->update($pr['DR'], ['defaultStationId' => $st['DA']], $admin);

    // zwei Positionen ohne Job
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 2", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if (count($items) < 2) {
        throw new RuntimeException('keine zwei Bestellpositionen ohne Job im Shop');
    }
    $old = '2026-11-01 08:00:00.000';
    $insertJob = function (string $id, string $number, array $item, array $rows) use ($conn, $bin, $old, $st, $pr, $version, &$ourJobs) {
        $ourJobs[] = $id;
        $conn->insert('ld_opus_job', ['id' => $bin($id), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => hex2bin($item['id']), 'order_line_item_version_id' => $item['version_id'], 'job_number' => $number, 'status' => 'in_progress', 'priority' => 0, 'express' => 0, 'revision' => 0, 'created_at' => $old]);
        foreach ($rows as $i => [$sid, $k, $process, $status]) {
            $conn->insert('ld_opus_job_step', ['id' => $bin($sid), 'job_id' => $bin($id), 'station_id' => $bin($st[$k]), 'process_id' => $bin($pr[$process]), 'position' => $i + 1, 'status' => $status, 'origin_type' => 'route',
                'settings' => json_encode([['key' => 'zr_test', 'value' => 'aus Regel ' . $k, 'origin' => ['type' => 'rule', 'ruleId' => null, 'ruleName' => 'ZR Regel']]]),
                'ready_at' => $old, 'started_at' => $status === 'done' ? $old : null, 'finished_at' => $status === 'done' ? $old : null, 'created_at' => $old]);
        }
        $conn->insert('ld_opus_job_file', ['id' => $bin(bin2hex(random_bytes(16))), 'job_id' => $bin($id), 'artwork_version_id' => $bin($version), 'version_number' => 1, 'name' => 'zr.pdf', 'created_at' => $old]);
    };
    [$a1, $a2, $a3, $a4, $a5] = [$hex('00b801'), $hex('00b802'), $hex('00b803'), $hex('00b804'), $hex('00b805')];
    $insertJob($jobA, 'ZR-1', $items[0], [[$a1, 'DC', 'DC', 'done'], [$a2, 'DA', 'DR', 'done'], [$a3, 'LA', 'LA', 'waiting'], [$a4, 'SC', 'SC', 'waiting'], [$a5, 'VP', 'VP', 'waiting']]);
    $job = $reader->job($jobA, $admin);
    $check(in_array('reroute', $at($job, 3)['allowedActions'], true) && !in_array('reroute', $at($job, 4)['allowedActions'], true) && $job['offRoute'] === null && $at($job, 3)['reroute'] === null,
        'allowedActions: reroute nur am Schritt, der dran ist; offRoute/reroute null', [$at($job, 3)['allowedActions'], $at($job, 4)['allowedActions']]);

    // --- 1. Vorschau Rücksprung (neu drucken an Drucker B, Vorschlag neu Laminieren)
    $p = $steps->reroutePreview($a3, $st['DB'], 'recommended', $admin);
    $check($p['case'] === 'back' && $p['fromStepId'] === $a3 && $p['toStation']['id'] === $st['DB'] && count($p['steps']) === 2, 'Vorschau: Fall back, zwei neue Schritte', $p);
    $check($p['steps'][0]['kind'] === 'new_target' && $p['steps'][0]['position'] === 4 && $p['steps'][0]['stepId'] === null && $p['steps'][0]['station']['id'] === $st['DB'] && $p['steps'][0]['machine'] === null
        && $p['steps'][1]['kind'] === 'new_follow_up' && $p['steps'][1]['position'] === 5 && $p['steps'][1]['station']['id'] === $st['LA'] && ($p['steps'][1]['machine']['reason'] ?? null) === 'only'
        && $p['steps'][1]['process']['id'] === $pr['LA'], 'Vorschau: Ziel an Position 4, danach neu Laminieren (Maschinenwahl only)', $p['steps']);
    $check(str_contains($p['info'], 'ZR Drucker B neu, danach neu ZR Laminieren') && str_contains($p['info'], 'dann weiter wie geplant (ZR Plotter, ZR Packtisch)') && str_contains($p['info'], 'ZR Laminator wird übersprungen'), 'Vorschau: Satz', $p['info']);
    $pn = $steps->reroutePreview($a3, $st['DB'], 'none', $admin);
    $check(count($pn['steps']) === 1 && $pn['followUp'] === 'none', 'Vorschau followUp none: nur der Schritt am Ziel', $pn['steps']);
    $check($reader->job($jobA, $admin)['revision'] === 0 && $take() === [], 'Vorschau ändert nichts (revision, keine Ereignisse)');
    $pe = $steps->reroutePreview($a3, $st['EX'], 'recommended', $admin);
    $check($pe['case'] === 'outside' && count($pe['steps']) === 1, 'Vorschau: Station außerhalb der Route → outside, kein Vorschlag', [$pe['case'], count($pe['steps'])]);
    $pf = $steps->reroutePreview($a3, $st['VP'], 'recommended', $admin);
    $check($pf['case'] === 'forward' && array_column($pf['steps'], 'kind') === ['skipped', 'reused_target'] && $pf['steps'][1]['stepId'] === $a5, 'Vorschau: nach vorn → Plotter übersprungen, Packtisch wiederverwendet', $pf['steps']);

    // --- 2. Fehler
    $e = $fails(fn () => $steps->reroute($a3, 'waiting', 0, $st['LA'], 'other', null, 'recommended', $admin));
    $paths = array_column($e['meta']['errors'] ?? [], 'path');
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $paths === ['toStationId', 'note'] && str_contains($e['meta']['errors'][0]['message'] ?? '', 'schon an ZR Laminator'),
        '422 gleiche Station und Sonstiges ohne Hinweis: beide Feldfehler gesammelt (wie reroute-invalid.json)', $e);
    $e = $fails(fn () => $steps->reroute($a3, 'waiting', 0, $st['DB'], 'other', null, 'recommended', $admin));
    $check(array_column($e['meta']['errors'] ?? [], 'path') === ['note'], '422 Sonstiges ohne Hinweis bei gültigem Ziel: nur note', $e);
    $e = $fails(fn () => $steps->reroute($a3, 'waiting', 0, $hex('00ffff'), 'gibtsnicht', null, 'maybe', $admin));
    $check(array_column($e['meta']['errors'] ?? [], 'path') === ['toStationId', 'reasonCode', 'followUp'], '422 Ziel unbekannt, Grund und Vorschlag ungültig: alle drei gemeldet', $e);
    $e = $fails(fn () => $steps->reroute($a3, 'waiting', 0, $st['LA'], 'reprint', null, 'recommended', $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && ($e['meta']['errors'][0]['path'] ?? null) === 'toStationId' && str_contains($e['meta']['errors'][0]['message'] ?? '', 'schon an ZR Laminator'), '422 Ziel gleich Ausgangsstation', $e);
    $e = $fails(fn () => $steps->reroute($a3, 'waiting', 7, $st['DB'], 'reprint', null, 'recommended', $admin));
    $check(($e['code'] ?? null) === 'OPUS__JOB_CHANGED', '409 bei altem Stand der Route', $e['code'] ?? null);
    $e = $fails(fn () => $steps->reroute($a3, 'in_progress', 0, $st['DB'], 'reprint', null, 'recommended', $admin));
    $check(($e['code'] ?? null) === 'OPUS__STEP_STATUS_CHANGED', '409 bei falschem erwarteten Status', $e['code'] ?? null);
    $e = $fails(fn () => $steps->reroute($a4, 'waiting', 0, $st['DB'], 'reprint', null, 'recommended', $admin));
    $check(($e['code'] ?? null) === 'OPUS__STEP_NOT_READY', '409 vom Schritt, der nicht dran ist', $e['code'] ?? null);
    $e = $fails(fn () => $steps->reroutePreview($a3, $st['DB'], 'maybe', $admin));
    $check(($e['meta']['errors'][0]['path'] ?? null) === 'followUp', '422 followUp unbekannt', $e);
    $take();

    // --- 3. Rücksprung: neu drucken an Drucker B mit Vorschlag
    $job = $steps->reroute($a3, 'waiting', 0, $st['DB'], 'reprint', 'Laminat wellt', 'recommended', $admin);
    $from = $stepOf($job, $a3);
    $n1 = $at($job, 4); $n2 = $at($job, 5);
    $check($from['status'] === 'skipped' && $from['skipReason'] === 'Verschoben an ZR Drucker B: Neu drucken: Laminat wellt' && ($from['reroute']['toStepId'] ?? null) === $n1['id']
        && $from['reroute']['reasonCode'] === 'reprint' && $from['reroute']['reason'] === 'Neu drucken: Laminat wellt' && $from['reroute']['toStation']['id'] === $st['DB'] && ($from['reroute']['by']['type'] ?? null) === 'user',
        'Ausgangsschritt skipped mit reroute und Grund als Satz', $from);
    $check($n1['station']['id'] === $st['DB'] && $n1['origin'] === ['type' => 'reroute', 'ruleId' => null, 'ruleName' => null, 'fromStepId' => $a3, 'followUp' => false] && $n1['ready'] && $n1['status'] === 'waiting'
        && in_array('reroute', $n1['allowedActions'], true), 'neuer Schritt am Ziel: origin reroute, dran', [$n1['origin'], $n1['ready']]);
    $check(($n1['settings'][0]['value'] ?? null) === 'aus Regel DA', 'Einstellungen vom letzten Schritt desselben Prozesses (Drucker A)', $n1['settings']);
    $check($n2['station']['id'] === $st['LA'] && $n2['origin']['followUp'] === true && ($n2['machine']['reason'] ?? null) === 'only' && !$n2['ready'], 'Folgeschritt Laminieren: followUp, Maschinenwahl', [$n2['origin'], $n2['machine']]);
    $check(array_map(fn ($s) => [$s['position'], $s['status']], $job['steps']) === [[1, 'done'], [2, 'done'], [3, 'skipped'], [4, 'waiting'], [5, 'waiting'], [6, 'waiting'], [7, 'waiting']] && $at($job, 6)['id'] === $a4,
        'Reihenfolge: neue Schritte direkt hinter dem Ausgangsschritt, Rest unverändert', array_map(fn ($s) => [$s['position'], $s['status']], $job['steps']));
    $check(($job['offRoute']['count'] ?? null) === 1 && $job['offRoute']['lastReasonCode'] === 'reprint' && $job['offRoute']['lastFromStationName'] === 'ZR Laminator' && $job['offRoute']['lastToStationName'] === 'ZR Drucker B'
        && $job['offRoute']['lastReason'] === 'Neu drucken: Laminat wellt' && $job['revision'] === 1, 'offRoute an der Akte, revision +1', $job['offRoute']);
    $logActions = array_column($job['log'], 'action');
    $check(in_array('step.rerouted', $logActions, true) && count(array_keys($logActions, 'step.added', true)) === 2, 'Protokoll step.rerouted und 2× step.added', $logActions);
    $ev = $take();
    $check($names($ev) === ['opus.step.rerouted', 'opus.step.ready'], 'Ereignisse: rerouted, dann ready', $names($ev));
    $r = $ev[0]['reroute'] ?? [];
    $check($ev[0]['stepId'] === $a3 && $ev[0]['stationId'] === $st['LA'] && $r['fromStepId'] === $a3 && $r['toStepId'] === $n1['id'] && $r['toStationId'] === $st['DB'] && $r['toStationName'] === 'ZR Drucker B'
        && $r['toProcessId'] === $pr['DR'] && $r['toProcessName'] === 'ZR Druck' && $r['fromStatusKey'] === 'zr_lam' && $r['toStatusKey'] === 'zr_print_b' && $r['reasonCode'] === 'reprint'
        && $r['toDataCheck'] === false && $r['versionId'] === $version && $r['newStepIds'] === [$n1['id'], $n2['id']] && $r['skippedStepIds'] === [], 'opus.step.rerouted: reroute-Objekt', $ev[0]);
    $check(preg_match('/^[0-9a-f]{32}$/', (string) $ev[0]['eventId']) === 1 && $ev[0]['eventId'] !== $ev[1]['eventId'] && $ev[0]['occurredAt'] === $ev[1]['occurredAt'] && $ev[1]['stepId'] === $n1['id'],
        'eventId (32 hex, eindeutig), Ereignisse derselben Aktion mit gleichem occurredAt', [$ev[0]['eventId'], $ev[1]['eventId']]);
    $s = $provider->forLineItem($items[0]['id'], $admin);
    $check(($s['offRoute'] ?? null) === true, 'JobStatusProvider: offRoute true', $s['offRoute'] ?? null);
    $q = $reader->queue($st['DB'], [], $admin);
    $qi = array_values(array_filter($q['waiting'] ?? [], fn ($i) => ($i['stepId'] ?? null) === $n1['id']));
    $check(($qi[0]['offRoute'] ?? null) === true, 'Warteschlange: offRoute am Eintrag', array_keys($q));

    // 0.8.1: Zähler „umgeleitet“ an der Station und Ziele für das Umleiten
    $counts = array_column(array_map(fn ($x) => ['id' => $x['id'], 'c' => $x['counts']], $stationReader->withCounts($admin)['stations']), 'c', 'id');
    $check(($counts[$st['DB']]['offRoute'] ?? null) === 1 && ($counts[$st['DB']]['waiting'] ?? null) === 1 && ($counts[$st['LA']]['offRoute'] ?? null) === 0 && ($counts[$st['SC']]['offRoute'] ?? null) === 0,
        'stationCounts.offRoute: Drucker B 1 (dran, umgeleitet), Laminator/Plotter 0 (noch nicht dran)', [$counts[$st['DB']] ?? null, $counts[$st['LA']] ?? null]);
    $t = $stationReader->rerouteTargets($admin)['targets'];
    $own = array_values(array_filter($t, fn ($x) => str_starts_with($x['shortName'], 'ZR')));
    $dcT = array_values(array_filter($own, fn ($x) => $x['id'] === $st['DC']))[0] ?? null;
    $check(count($own) === 7 && $dcT !== null && $dcT['dataCheck'] === true && $dcT['processLabel'] === 'ZR Prüfung' && $dcT['active'] === true
        && array_keys($dcT) === ['id', 'name', 'shortName', 'color', 'icon', 'processId', 'processLabel', 'active', 'dataCheck']
        && count($t) === (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station WHERE active = 1'), 'rerouteTargets: alle aktiven Stationen mit Prozess und dataCheck', $dcT);
    $order = array_column($own, 'shortName');
    $check(array_search('ZRDA', $order, true) < array_search('ZRLA', $order, true) && array_search('ZRDC', $order, true) < array_search('ZRDA', $order, true), 'rerouteTargets: nach Prozess sortiert', $order);

    // --- 4. Zeitfolge streng: sofort starten → occurredAt später als rerouted
    $steps->start($n1['id'], 'waiting', $admin);
    $ev2 = $take();
    $check($names($ev2) === ['opus.step.started'] && $ts($ev2[0]) > $ts($ev[0]) && preg_match('/^[0-9a-f]{32}$/', (string) $ev2[0]['eventId']) === 1, 'opus.step.started direkt danach: occurredAt streng später, eventId', [$ev[0]['occurredAt'], $ev2[0]['occurredAt'] ?? null]);

    // --- 5. Andere Maschine: von Drucker B (in Arbeit) nach Drucker A, ohne Vorschlag
    $p = $steps->reroutePreview($n1['id'], $st['DA'], 'recommended', $admin);
    $check($p['case'] === 'other_machine' && count($p['steps']) === 1 && str_contains($p['info'], 'ZR Drucker A statt ZR Drucker B'), 'Vorschau andere Maschine', [$p['case'], $p['info']]);
    $job = $steps->reroute($n1['id'], 'in_progress', 2, $st['DA'], 'other_machine', null, 'recommended', $admin);
    $n3 = $at($job, 5);
    $check($stepOf($job, $n1['id'])['status'] === 'skipped' && $n3['station']['id'] === $st['DA'] && $n3['origin']['followUp'] === false && $n3['ready'] && $at($job, 6)['id'] === $n2['id']
        && ($n3['settings'][0]['value'] ?? null) === 'aus Regel DA' && $job['offRoute']['count'] === 2 && $job['offRoute']['lastReason'] === 'Maschine passt nicht oder fällt aus', 'andere Maschine: neuer Schritt an Drucker A, Einstellungen übernommen, offRoute count 2', [$n3, $job['offRoute']]);
    $ev3 = $take();
    $check($names($ev3) === ['opus.step.rerouted', 'opus.step.ready'] && $ts($ev3[0]) > $ts($ev2[0]), 'Ereignisse andere Maschine, Zeit streng später', [$names($ev3), $ev3[0]['occurredAt'] ?? null]);

    // --- 6. Nach vorn: von Drucker A direkt zum Packtisch (Laminieren und Plotter übersprungen)
    $job = $steps->reroute($n3['id'], 'waiting', 3, $st['VP'], 'other', 'Kunde will ohne Laminat', 'recommended', $admin);
    $check($stepOf($job, $n2['id'])['status'] === 'skipped' && $stepOf($job, $a4)['status'] === 'skipped' && str_starts_with((string) $stepOf($job, $a4)['skipReason'], 'Übersprungen beim Verschieben an ZR Packtisch')
        && $stepOf($job, $a5)['ready'] && count($job['steps']) === 8 && $stepOf($job, $n3['id'])['reroute']['toStepId'] === $a5, 'nach vorn: dazwischen übersprungen, Packtisch dran, kein neuer Schritt', array_map(fn ($s) => [$s['position'], $s['status'], $s['ready']], $job['steps']));
    $ev4 = $take();
    $check($names($ev4) === ['opus.step.rerouted', 'opus.step.skipped', 'opus.step.skipped', 'opus.step.ready'] && ($ev4[0]['reroute']['skippedStepIds'] ?? null) === [$n2['id'], $a4] && $ev4[0]['reroute']['newStepIds'] === []
        && $ev4[0]['reroute']['reason'] === 'Sonstiges: Kunde will ohne Laminat', 'Ereignisse nach vorn: rerouted, skipped ×2, ready', [$names($ev4), $ev4[0]['reroute'] ?? null]);
    $check(count(array_unique(array_column([...$ev, ...$ev2, ...$ev3, ...$ev4], 'eventId'))) === count([...$ev, ...$ev2, ...$ev3, ...$ev4]), 'alle eventId verschieden');

    // --- 7. Datentausch: kein Umleiten (409)
    $steps->blockByIntegration($a5, $proba, 'Datentausch ZR', $admin);
    $e = $fails(fn () => $steps->reroute($a5, 'blocked', $reader->job($jobA, $admin)['revision'], $st['EX'], 'other', 'x', 'none', $admin));
    $check(($e['code'] ?? null) === 'OPUS__STEP_BLOCKED_BY_EXCHANGE', '409 bei Datentausch', $e['code'] ?? null);
    $steps->unblockByIntegration($a5, 'waiting', $proba, null, $admin);
    $take();

    // --- 8. Zurück zur Prüfung (Job B): Daten fehlerhaft an Laminieren → neue Datenprüfung, danach neu Druck und Laminieren
    [$b1, $b2, $b3, $b4] = [$hex('00b811'), $hex('00b812'), $hex('00b813'), $hex('00b814')];
    $insertJob($jobB, 'ZR-2', $items[1], [[$b1, 'DC', 'DC', 'done'], [$b2, 'DB', 'DR', 'done'], [$b3, 'LA', 'LA', 'waiting'], [$b4, 'VP', 'VP', 'waiting']]);
    $steps->block($b3, 'waiting', 'misprint', 'Streifen', $admin);
    $take();
    $p = $steps->reroutePreview($b3, $st['DC'], 'recommended', $admin);
    $check($p['case'] === 'data_check' && array_column($p['steps'], 'kind') === ['new_target', 'new_follow_up', 'new_follow_up'] && $p['steps'][1]['station']['id'] === $st['DA']
        && ($p['steps'][1]['machine']['reason'] ?? null) === 'default' && $p['steps'][2]['station']['id'] === $st['LA'], 'Vorschau Datenprüfung: danach Druck (Standardstation nach den Regeln) und Laminieren', $p['steps']);
    $job = $steps->reroute($b3, 'blocked', 1, $st['DC'], 'data_error', null, 'recommended', $admin);
    $dc = $at($job, 4);
    $check($stepOf($job, $b3)['status'] === 'skipped' && $dc['station']['id'] === $st['DC'] && $dc['ready'] && $at($job, 5)['station']['id'] === $st['DA'] && $at($job, 6)['station']['id'] === $st['LA'] && $at($job, 7)['id'] === $b4,
        'aus blocked zurück zur Prüfung: Datenprüfung dran, danach Druck A, Laminieren, Packtisch', array_map(fn ($s) => [$s['position'], $s['status'], $s['station']['name'] ?? null], $job['steps']));
    $ev5 = $take();
    $check($names($ev5) === ['opus.step.rerouted', 'opus.step.ready'] && ($ev5[0]['reroute']['toDataCheck'] ?? null) === true && $ev5[0]['reroute']['versionId'] === $version && $ev5[0]['reroute']['toStatusKey'] === 'zr_check'
        && $ev5[0]['reroute']['reason'] === 'Daten fehlerhaft' && $ev5[0]['jobStatus'] === 'in_progress', 'opus.step.rerouted mit toDataCheck und versionId', $ev5[0]['reroute'] ?? null);

    // Proba gibt dieselbe Version wieder frei → offener Schritt Datenprüfung erledigt, alter bleibt
    $handover->released(['target' => 'opus', 'lineItemId' => $items[1]['id'], 'versionId' => $version, 'versionNumber' => 1, 'files' => []], Context::createDefaultContext());
    $job = $reader->job($jobB, $admin);
    $check($at($job, 4)['status'] === 'done' && ($at($job, 4)['finishedBy']['name'] ?? null) === 'Proba' && $at($job, 1)['status'] === 'done' && $at($job, 5)['ready'], 'Proba-Freigabe (gleiche versionId): neue Datenprüfung erledigt, Druck dran', array_map(fn ($s) => [$s['position'], $s['status'], $s['ready']], $job['steps']));
    $ev6 = $take();
    $check(in_array('opus.step.finished', $names($ev6), true) && $ts($ev6[0]) > $ts($ev5[0]), 'Ereignisse nach der Freigabe: streng später', [$names($ev6), $ev6[0]['occurredAt'] ?? null]);
    $check(($provider->forLineItem($items[1]['id'], $admin)['offRoute'] ?? null) === true, 'JobStatusProvider Job B: offRoute');
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    @mkdir('/tmp/opus-out', 0777, true);
    file_put_contents('/tmp/opus-out/events-v08.json', json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo 'Ereignisse mitgeschnitten: ' . count($all) . PHP_EOL;
    $conn->executeStatement("DELETE FROM ld_opus_job WHERE job_number LIKE 'ZR-%'");
    $ids = array_values(array_filter([...array_values($st), ...array_values($pr)]));
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZR%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZR %'");
    foreach ($ids as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job WHERE job_number LIKE 'ZR-%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZR%'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZR %'") + (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step WHERE job_id IN (UNHEX(?), UNHEX(?))', [$jobA, $jobB]);
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[3] === $before[3], 'fremde Prozesse, Stationen und Regeln (Startdaten) unverändert');
    $check($after[2] === $before[2], 'Änderungsprotokoll wie vorher (eigene Einträge entfernt)', [$before[2], $after[2]]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
