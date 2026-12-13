<?php
// Shop-Test „Sammelversand“ (Vertrag 0.12, N6a): Station „Versand“ (shipping, nur eine), Gruppen je Bestellung, Termin und
// Adresse, Warten an „Versand“ (collect, ready false, kein Start/Fertig einzeln, collect_waiting), angehaltene Jobs,
// Trotzdem freigeben (Pflichtgrund), Verschieben (neue/andere Gruppe, revision), Halt hält die Gruppe an, Versand fertig
// (Nummern, Häkchen, Schritte erledigt, Ereignisse mit shipmentGroup, Protokoll), Abbruch macht die Gruppe vollständig,
// Überspringen nimmt den Job heraus, Abholbereit (pickup_ready, Stand am Schritt), Versand-Ansicht (Adresse, Versandart).
// Legt eigene Prozesse, Stationen, eine Regel und vier Jobs auf zwei Bestellungen an (Präfix ZS), setzt die
// Mensura-Konfiguration nur vorübergehend in die Payloads, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher)
// und räumt alles wieder ab. Eine schon vorhandene Versand-Station wird für die Dauer des Tests zurückgestellt.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/ShipmentGroupShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=ShipmentGroupShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Shopware\Core\Defaults;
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
    try { $fn(); } catch (\Lohndruckerei\Opus\Service\OpusException $e) { return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'meta' => $e->getMeta()]; }
    return null;
};

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$ruleService = $c->get(RoutingRuleService::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

// eigener Dispatcher: alle opus.*-Ereignisse mitschreiben, nichts geht an Ordo oder Flows
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, $dispatcher, $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class), $keeper);
$a = $c->get(ShipmentActionService::class);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $prop($a, 'container'), $prop($a, 'checklistResolver'));

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZS %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZS%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZS %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id'),
];
$before = $foreign();

$st = []; $pr = []; $jobs = []; $payloads = []; $orderFields = []; $parkedShipping = null;
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$named = function (string $name, ?string $jobId = null) use (&$events): array {
    return array_values(array_filter($events, fn ($e) => $e->getName() === $name && ($jobId === null || $e->getJobId() === $jobId)));
};
$opus = fn (OpusStepEvent $e) => $e->getValues()['opus'];
// keine echte Sendung bei Vectura aus diesem Test (die Meldung prüft ShipmentVecturaShopTest mit Aufräumen)
$setVectura = fn (bool $on) => (function () use ($on) { $this->reportToVectura = $on; })->call($actions);
$setVectura(false);
$groupOf = fn (array $v, string $jobId) => array_values(array_filter($v['groups'], fn ($g) => in_array($jobId, array_column($g['jobs'], 'jobId'), true)))[0] ?? null;
$logs = fn (string $jobId, string $action) => $conn->fetchAllAssociative('SELECT action, old_value, new_value, reason FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at', [$jobId, $action]);
$paths = fn (?array $err) => array_column($err['meta']['errors'] ?? [], 'path');

// Sendungsgruppen, die dieser Test über den JobService erzeugt (Versand-Station vorhanden): vorher merken, danach nur
// neue, leere Gruppen löschen – bestehende Gruppen echter Bestellungen bleiben unberührt. Eine Gruppe einer echten
// Bestellung ist nie leer (der Keeper legt sie nur mit einem Job an und entfernt leere selbst).
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
// Versand-Ansicht nur mit den Gruppen dieses Tests: Gruppen, die es vorher schon gab (z. B. Altlasten früherer Tests an
// denselben Bestellungen), zählen nicht mit
$view = function (string $orderId) use ($actions, $admin, $groupsBefore): array {
    $v = $actions->view($orderId, $admin);
    $v['groups'] = array_values(array_filter($v['groups'], fn ($g) => !in_array($g['id'], $groupsBefore, true)));

    return $v;
};
$cleanGroups = function () use ($conn, $groupsBefore): int {
    $empty = static fn () => $conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)');
    foreach (array_diff($empty(), $groupsBefore) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
    }

    return count(array_diff($empty(), $groupsBefore));
};

try {
    // --- Aufbau: Prozesse Druck und Versand, Stationen, Versand-Station
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id, name FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        // fremde Versand-Station für die Dauer des Tests zurückstellen (finally stellt sie wieder her)
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zs_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['druck' => 'ZS Druck', 'vers' => 'ZS Versand'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9500 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZS Druck', 'shortName' => 'ZSDR', 'position' => 9510, 'processId' => $pr['druck']], $admin)['id'];
    $vs = $stations->create(['name' => 'ZS Versand', 'shortName' => 'ZSVS', 'position' => 9520, 'processId' => $pr['vers'], 'shipping' => true,
        'statusOnFinish' => ['key' => 'zs_shipped', 'label' => 'ZS versendet']], $admin);
    $st['vers'] = $vs['id'];
    $check($vs['shipping'] === true && $vs['dataCheck'] === false, 'Station mit shipping angelegt', $vs);
    $err = $fails(fn () => $stations->create(['name' => 'ZS Versand 2', 'shortName' => 'ZSVS2', 'position' => 9521, 'processId' => $pr['vers'], 'shipping' => true], $admin));
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $paths($err) === ['shipping'], 'zweite Versand-Station → 422 Pfad shipping', $err);
    $check($paths($fails(fn () => $stations->update($st['druck'], ['shipping' => 'ja'], $admin))) === ['shipping'], 'shipping kein bool → 422');

    $ruleService->create(['name' => 'ZS Sammelversand', 'description' => 'Test N6a', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zs_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['vers']]]], $admin);

    // zwei Bestellungen mit je zwei Positionen ohne Job
    $orderFields = [];
    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 2", [Defaults::LIVE_VERSION]);
    if (count($orders) < 2) {
        throw new RuntimeException('keine zwei Bestellungen mit je zwei Positionen ohne Job im Shop');
    }
    $make = function (string $orderId, array $dates) use ($conn, &$payloads, &$jobs, $jobService): array {
        $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2", [$orderId, Defaults::LIVE_VERSION]);
        $ids = [];
        foreach ($items as $i => $row) {
            $payloads[$row['id']] = $row['payload'];
            $payload = is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
            $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zs-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zs-folie', 'name' => 'ZS Folie'],
                'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
                'options' => [['group' => 'zs_test', 'groupName' => 'ZS Test', 'value' => 'ja', 'valueName' => 'ja']]];
            $payload['ldDeliveryDate'] = $dates[$i];
            $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $row['id'], Defaults::LIVE_VERSION]);
            $jobs[] = $ids[] = $jobService->createForLineItem($row['id'], Context::createDefaultContext(), 'ZS Test', 'Test Sammelversand');
            // Schritte der Standard-Route (RIP, Verpacken …) gelten als erledigt; getestet wird ZS Druck → ZS Versand
            $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
                WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZS%'", [end($ids)]);
            $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [end($ids)]);
        }

        return $ids;
    };

    // 1. Gruppenbildung: gleicher Termin → eine Gruppe, anderer Termin → zwei Gruppen
    [$j1, $j2] = $make($orders[0], ['2026-12-20', '2026-12-20']);
    [$k1, $k2] = $make($orders[1], ['2026-12-20', '2026-12-21']);
    $v = $view($orders[0]);
    $g = $v['groups'][0] ?? null;
    $check(count($v['groups']) === 1 && $g['groupKey'] === 'opus-1' && $g['label'] === 'Sendung 1' && $g['origin'] === 'rule' && $g['status'] === 'collecting'
        && $g['arrived'] === 0 && $g['total'] === 2 && $g['dueDate'] === '2026-12-20' && $g['revision'] >= 1, 'Bestellung A: eine Gruppe, 0 von 2 da', $g);
    $check($v['vectura'] === false, 'vectura false (im Test abgeschaltet)', $v['vectura']);
    $check($g['address'] !== null && $g['address']['countryIso'] !== '' && $g['shippingMethod'] !== null && $g['pickup'] === false, 'Lieferadresse und Versandart', [$g['address'], $g['shippingMethod']]);
    $check(array_column($g['jobs'], 'jobId') === [$j1, $j2] && $g['jobs'][0]['arrived'] === false && ($g['jobs'][0]['currentStation']['shortName'] ?? null) === 'ZSDR' && $g['jobs'][0]['blocked'] === null,
        'Jobs nach Position, fehlen noch (an ZSDR)', $g['jobs']);
    $check($g['allowedActions'] === ['move'], 'Aktionen collecting ohne Angekommene: nur move', $g['allowedActions']);
    $check(count($logs($j1, 'shipment.grouped')) === 1, 'Protokoll shipment.grouped');
    $vk = $view($orders[1]);
    $check(count($vk['groups']) === 2 && array_column($vk['groups'], 'dueDate') === ['2026-12-20', '2026-12-21'], 'Bestellung B: anderer Termin → zwei Gruppen', array_column($vk['groups'], 'dueDate'));

    // 2. Ankunft: J1 Druck fertig → wartet an „Versand“
    $events = [];
    $job = $reader->job($j1, $admin);
    $steps->finish($stepAt($job, 'ZSDR')['id'], 'waiting', null, $admin);
    $job = $reader->job($j1, $admin);
    $vsStep = $stepAt($job, 'ZSVS');
    $check($vsStep['status'] === 'waiting' && $vsStep['ready'] === false && $vsStep['waitingSince'] === null, 'Versand-Schritt wartet: ready false, ohne waitingSince', $vsStep);
    $check(($vsStep['collect']['status'] ?? null) === 'collecting' && $vsStep['collect']['arrived'] === 1 && $vsStep['collect']['total'] === 2
        && array_column($vsStep['collect']['waitingFor'], 'jobId') === [$j2] && $vsStep['collect']['waitingFor'][0]['blocked'] === false, 'collect: 1 von 2, wartet auf J2', $vsStep['collect']);
    $check(!in_array('start', $vsStep['allowedActions'], true) && !in_array('finish', $vsStep['allowedActions'], true) && in_array('block', $vsStep['allowedActions'], true)
        && in_array('reroute', $vsStep['allowedActions'], true) && in_array('skip', $vsStep['allowedActions'], true), 'Aktionen: ohne start/finish, mit block/reroute/skip', $vsStep['allowedActions']);
    $check($stepAt($job, 'ZSDR')['collect'] === null && array_keys($vsStep)[6] === 'collect' && array_keys($vsStep)[5] === 'checklist', 'collect nur am Versand-Schritt, nach checklist', array_keys($vsStep));
    $cw = $named(OpusStepEvent::STEP_COLLECT_WAITING, $j1);
    $check(count($cw) === 1 && $opus($cw[0])['statusKey'] === 'collect_waiting' && $opus($cw[0])['shipmentGroup']['status'] === 'collecting'
        && $opus($cw[0])['shipmentGroup']['arrived'] === 1 && count($opus($cw[0])['shipmentGroup']['lineItemIds']) === 2 && $cw[0]->getStepId() === $vsStep['id'], 'opus.step.collect_waiting mit shipmentGroup', $cw ? $opus($cw[0]) : array_map(fn ($e) => $e->getName(), $events));
    $check($named(OpusStepEvent::STEP_READY, $j1) === [], 'kein opus.step.ready für den wartenden Versand-Schritt');
    $status = $c->get(JobStatusProvider::class)->forOrder($orders[0], Context::createDefaultContext());
    $mine = array_values(array_filter($status, fn ($p) => ($p['jobId'] ?? null) === $j1))[0] ?? null;
    $check(($mine['statusKey'] ?? null) === 'collect_waiting', 'JobStatusProvider: statusKey collect_waiting', $mine);
    $queue = $reader->queue($st['vers'], [], $admin);
    $qi = array_values(array_filter($queue['waiting'], fn ($x) => $x['stepId'] === $vsStep['id']))[0] ?? null;
    $check($qi !== null && $qi['ready'] === false && ($qi['collect']['arrived'] ?? null) === 1 && !in_array('start', $qi['allowedActions'], true), 'Arbeitsliste: in „wartet“ mit ready false und collect', $qi);
    $err = $fails(fn () => $steps->start($vsStep['id'], 'waiting', $admin));
    $check(($err['code'] ?? null) === 'OPUS__STEP_NOT_READY', 'Start am wartenden Versand-Schritt → 409 STEP_NOT_READY', $err);
    $err = $fails(fn () => $steps->finish($vsStep['id'], 'waiting', null, $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPPING_VIA_GROUP' && $err['status'] === 409 && ($err['meta']['groupId'] ?? null) === $g['id'] && $err['meta']['stepId'] === $vsStep['id'], 'Fertig einzeln → 409 SHIPPING_VIA_GROUP', $err);

    // 3. fehlender Job angehalten
    $j2dr = $stepAt($reader->job($j2, $admin), 'ZSDR');
    $steps->block($j2dr['id'], 'waiting', 'material_missing', 'Folie kommt morgen', $admin);
    $g = $view($orders[0])['groups'][0];
    $m2 = $g['jobs'][1];
    $check($m2['blocked'] == ['reasonCode' => 'material_missing', 'reason' => 'Material fehlt: Folie kommt morgen'] && ($m2['currentStation']['shortName'] ?? null) === 'ZSDR', 'groupJob.blocked mit Grund', $m2);
    $check($stepAt($reader->job($j1, $admin), 'ZSVS')['collect']['waitingFor'][0]['blocked'] === true, 'waitingFor[].blocked true');
    $steps->unblock($j2dr['id'], 'blocked', null, $admin);

    // 4. Versand fertig bei unvollständiger Gruppe, Freigeben mit Grund
    $err = $fails(fn () => $actions->finish($g['id'], ['expectedRevision' => $g['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_INCOMPLETE' && $err['status'] === 409 && isset($err['meta']['shipping']['groups']), 'Versand fertig bei collecting → 409 INCOMPLETE mit meta.shipping', $err['code'] ?? $err);
    $err = $fails(fn () => $actions->release($g['id'], ['reasonCode' => 'other', 'expectedRevision' => $g['revision']], $admin));
    $check($paths($err) === ['note'], 'Freigeben „Sonstiges“ ohne Hinweis → 422 note', $err);
    $err = $fails(fn () => $actions->release($g['id'], ['reasonCode' => 'partial_delivery', 'expectedRevision' => $g['revision'] + 5], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_CHANGED' && $err['meta']['currentRevision'] === $g['revision'] && $err['meta']['expectedRevision'] === $g['revision'] + 5, 'veraltete Revision → 409 CHANGED', $err);
    $events = [];
    $v = $actions->release($g['id'], ['reasonCode' => 'partial_delivery', 'note' => 'Rest folgt', 'expectedRevision' => $g['revision']], $admin);
    $rel = $groupOf($v, $j1);
    $old = $groupOf($v, $j2);
    $check($rel !== null && $rel['origin'] === 'release' && $rel['status'] === 'ready' && $rel['groupKey'] === 'opus-2' && ($rel['release']['reasonCode'] ?? null) === 'partial_delivery'
        && $rel['release']['reason'] === 'Teillieferung: Rest folgt' && $rel['release']['fromGroupId'] === $g['id'] && $rel['release']['by']['type'] === 'user', 'Freigabe: neue Gruppe (release, ready) mit Grund', $rel);
    $check($old !== null && $old['id'] === $g['id'] && $old['status'] === 'collecting' && $old['total'] === 1 && $old['arrived'] === 0, 'alte Gruppe wartet auf J2', $old);
    $check($rel['allowedActions'] === ['move', 'start', 'finish'], 'Aktionen ready: move, start (0.13), finish', $rel['allowedActions']);
    $ready = $named(OpusStepEvent::STEP_READY, $j1);
    $check(count($ready) === 1 && $opus($ready[0])['shipmentGroup']['status'] === 'ready' && $opus($ready[0])['shipmentGroup']['groupId'] === $rel['id'], 'opus.step.ready mit shipmentGroup', $ready ? $opus($ready[0]) : null);
    $vsStep = $stepAt($reader->job($j1, $admin), 'ZSVS');
    $check($vsStep['ready'] === true && $vsStep['waitingSince'] !== null && in_array('start', $vsStep['allowedActions'], true) && !in_array('finish', $vsStep['allowedActions'], true), 'Versand-Schritt dran: start ja, finish nie', $vsStep['allowedActions']);
    $check(count($logs($j1, 'shipment.released')) === 1 && json_decode($logs($j1, 'shipment.released')[0]['new_value'], true)['reasonCode'] === 'partial_delivery', 'Protokoll shipment.released');

    // 5. Verschieben: J1 zurück in die alte Gruppe (Freigabe-Gruppe entfällt), dann in eine neue
    $err = $fails(fn () => $actions->move($rel['id'], ['jobIds' => [$j2], 'toGroupId' => null, 'expectedRevision' => $rel['revision']], $admin));
    $check($paths($err) === ['jobIds/0'], 'fremder Job → 422 jobIds/0', $err);
    $v = $actions->move($rel['id'], ['jobIds' => [$j1], 'toGroupId' => $old['id'], 'expectedRevision' => $rel['revision'], 'note' => 'doch zusammen'], $admin);
    $back = $groupOf($v, $j1);
    $check(count($v['groups']) === 1 && $back['id'] === $old['id'] && $back['status'] === 'collecting' && $back['arrived'] === 1 && $back['total'] === 2, 'zurück: Freigabe-Gruppe entfällt, wieder 1 von 2', $v['groups']);
    $check($stepAt($reader->job($j1, $admin), 'ZSVS')['ready'] === false, 'J1 wartet wieder');
    $moved = $logs($j1, 'shipment.moved');
    $check(count($moved) === 1 && $moved[0]['reason'] === 'doch zusammen', 'Protokoll shipment.moved mit Hinweis', $moved);
    $v = $actions->move($back['id'], ['jobIds' => [$j1], 'toGroupId' => null, 'expectedRevision' => $back['revision']], $admin);
    $man = $groupOf($v, $j1);
    $check($man['origin'] === 'manual' && $man['status'] === 'ready' && $man['groupKey'] === 'opus-2', 'neue Gruppe (manual, ready; frei gewordener Schlüssel)', $man);
    $err = $fails(fn () => $actions->move($man['id'], ['jobIds' => [$j1], 'toGroupId' => $rel['id'], 'expectedRevision' => $man['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_CHANGED', 'Ziel entfallen → 409 CHANGED', $err['code'] ?? $err);
    $err = $fails(fn () => $actions->move($man['id'], ['jobIds' => [$j1], 'toGroupId' => $groupOf($vk, $k1)['id'], 'expectedRevision' => $man['revision']], $admin));
    $check($paths($err) === ['toGroupId'], 'Ziel andere Bestellung → 422 toGroupId', $err);

    // 6. Halt am Versand-Schritt hält die Gruppe an
    $vsStep = $stepAt($reader->job($j1, $admin), 'ZSVS');
    $steps->block($vsStep['id'], 'waiting', 'other', 'Karton fehlt', $admin);
    $man = $groupOf($view($orders[0]), $j1);
    $check($man['allowedActions'] === ['move'] && ($man['jobs'][0]['blocked']['reasonCode'] ?? null) === 'other', 'angehalten: kein finish, Grund am Job', $man);
    $err = $fails(fn () => $actions->finish($man['id'], ['expectedRevision' => $man['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_INCOMPLETE', 'Versand fertig mit Halt → 409 INCOMPLETE', $err['code'] ?? $err);
    $steps->unblock($vsStep['id'], 'blocked', null, $admin);

    // 7. Versand fertig
    $man = $groupOf($view($orders[0]), $j1);
    $err = $fails(fn () => $actions->finish($man['id'], ['trackingCodes' => ['ZS 1', 'ZS1', 'ZS1'], 'expectedRevision' => $man['revision']], $admin));
    $check($paths($err) === ['trackingCodes/0', 'trackingCodes/2'], 'Nummern mit Leerzeichen bzw. doppelt → 422', $paths($err));
    $check($paths($fails(fn () => $actions->pickupReady($man['id'], ['expectedRevision' => $man['revision']], $admin))) === [''], 'Abholbereit ohne Abholung → 422');
    $events = [];
    $v = $actions->finish($man['id'], ['trackingCodes' => ['ZS00340434161234567890', 'ZS2'], 'notifyCustomer' => false, 'note' => 'zwei Pakete', 'expectedRevision' => $man['revision']], $admin);
    $done = array_values(array_filter($v['groups'], fn ($x) => $x['id'] === $man['id']))[0] ?? null;
    $check($done['status'] === 'done' && $done['trackingCodes'] === ['ZS00340434161234567890', 'ZS2'] && $done['notifyCustomer'] === false && $done['finishedBy']['type'] === 'user'
        && $done['finishedAt'] !== null && $done['allowedActions'] === [] && $v['groups'][count($v['groups']) - 1]['id'] === $man['id'], 'Gruppe done mit Nummern, Häkchen, wer/wann; fertige zuletzt', $done);
    $check($v['vectura'] === false ? $done['vecturaShipmentId'] === null : true, 'ohne Vectura-Erweiterung keine Vectura-Sendung', [$v['vectura'], $done['vecturaShipmentId']]);
    $job = $reader->job($j1, $admin);
    $check($stepAt($job, 'ZSVS')['status'] === 'done' && $job['status'] === 'done' && $stepAt($job, 'ZSVS')['collect']['status'] === 'done', 'Versand-Schritt erledigt, Job fertig', [$stepAt($job, 'ZSVS')['status'], $job['status']]);
    $fin = $named(OpusStepEvent::STEP_FINISHED, $j1);
    $check(count($fin) === 1 && $opus($fin[0])['statusKey'] === 'zs_shipped' && $opus($fin[0])['shipmentGroup']['status'] === 'done' && count($named(OpusStepEvent::STEP_STARTED, $j1)) === 1
        && count($named(OpusStepEvent::JOB_FINISHED, $j1)) === 1, 'step.started, step.finished (statusOnFinish, shipmentGroup done), job.finished', $fin ? $opus($fin[0]) : null);
    $sf = $logs($j1, 'shipment.finished');
    $check(count($sf) === 1 && json_decode($sf[0]['new_value'], true)['trackingCodes'] === ['ZS00340434161234567890', 'ZS2'] && json_decode($sf[0]['new_value'], true)['notifyCustomer'] === false && $sf[0]['reason'] === 'zwei Pakete',
        'Protokoll shipment.finished mit Nummern und Häkchen', $sf);
    $err = $fails(fn () => $actions->finish($man['id'], ['expectedRevision' => $done['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_CHANGED', 'Gruppe done → 409 CHANGED', $err['code'] ?? $err);
    $check(($fails(fn () => $actions->move(str_repeat('a', 32), ['jobIds' => [$j1], 'toGroupId' => null, 'expectedRevision' => 1], $admin))['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_NOT_FOUND', 'unbekannte Gruppe → 404');

    // 8. Abbruch: Bestellung B, K1 da, K2 → in K1s Gruppe verschieben (anderer Termin, Planer darf), dann K2 abbrechen
    $events = [];
    $steps->finish($stepAt($reader->job($k1, $admin), 'ZSDR')['id'], 'waiting', null, $admin);
    $vk = $view($orders[1]);
    $gk1 = $groupOf($vk, $k1);
    $gk2 = $groupOf($vk, $k2);
    $check($gk1['status'] === 'ready' && $gk2['status'] === 'collecting', 'K1 allein in seiner Gruppe → ready sofort', [$gk1['status'], $gk2['status']]);
    $check(count($named(OpusStepEvent::STEP_READY, $k1)) === 1 && $named(OpusStepEvent::STEP_COLLECT_WAITING, $k1) === [], 'K1: ready statt collect_waiting');
    $vk = $actions->move($gk2['id'], ['jobIds' => [$k2], 'toGroupId' => $gk1['id'], 'expectedRevision' => $gk2['revision']], $admin);
    $gk = $groupOf($vk, $k1);
    $check(count($vk['groups']) === 1 && $gk['status'] === 'collecting' && $gk['total'] === 2, 'K2 dazu → Gruppe wieder collecting', $gk);
    $check(count($logs($k1, 'shipment.waiting')) === 1, 'Protokoll shipment.waiting bei K1');
    $check($stepAt($reader->job($k1, $admin), 'ZSVS')['ready'] === false, 'K1 wartet wieder');
    $events = [];
    $lineK2 = $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$k2]);
    $steps->cancelForLineItem($lineK2, 'storno', 'Kunde storniert', \Lohndruckerei\Opus\Service\Actor::system(), null, Context::createDefaultContext());
    $gk = $groupOf($view($orders[1]), $k1);
    $mk2 = array_values(array_filter($gk['jobs'], fn ($j) => $j['jobId'] === $k2))[0] ?? null;
    $check($gk['status'] === 'ready' && $gk['total'] === 1 && $gk['arrived'] === 1 && ($mk2['jobStatus'] ?? null) === 'cancelled' && $mk2['currentStation'] === null, 'Abbruch: K2 storniert sichtbar, zählt nicht, Gruppe ready', $gk);
    $check(count($named(OpusStepEvent::STEP_READY, $k1)) === 1 && count($named(OpusStepEvent::JOB_CANCELLED, $k2)) === 1, 'K1 wieder dran (opus.step.ready), job.cancelled K2');

    // 9. Abholbereit – 0.12.1: Vectura-Form {schema: 1, …} an der Bestellung, Gruppe schon angelegt (Spalte pickup bleibt 0)
    $pick = [Lohndruckerei\Opus\Service\ShipmentGroupReader::class, 'pickup'];
    $check($pick(['ld_vectura_pickup' => ['schema' => 1, 'address' => "A\nB", 'hint' => null, 'hintKey' => null, 'date' => null]]) === true
        && $pick('{"ld_vectura_pickup": {"schema": 1}}') === true && $pick(['ld_vectura_pickup' => ['schema' => 0]]) === false && $pick(['ld_vectura_pickup' => []]) === false
        && $pick(['ld_vectura_pickup' => true]) === true && $pick(['ld_vectura_pickup' => '1']) === true && $pick(['ld_vectura_pickup' => null]) === false && $pick(null) === false && $pick(['x' => 1]) === false,
        'pickup(): Vectura-Objekt ab schema 1, alte Bool-Werte, sonst nein');
    $orderFields[$orders[1]] = $conn->fetchOne('SELECT custom_fields FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orders[1], Defaults::LIVE_VERSION]);
    $conn->executeStatement("UPDATE `order` SET custom_fields = JSON_SET(COALESCE(custom_fields, JSON_OBJECT()), '$.ld_vectura_pickup', CAST(? AS JSON)) WHERE id = UNHEX(?) AND version_id = UNHEX(?)",
        [json_encode(['schema' => 1, 'address' => "ZS Abholung\nTeststr. 1", 'hint' => 'ZS', 'hintKey' => null, 'date' => null]), $orders[1], Defaults::LIVE_VERSION]);
    $vw = $view($orders[1]);
    // Bestellung 10350 aus dem Vectura-Test (nur lesend): Abholung erkannt, Gruppen mit pickup
    $o10350 = $conn->fetchOne("SELECT LOWER(HEX(id)) FROM `order` WHERE order_number = '10350' AND version_id = UNHEX(?)", [Defaults::LIVE_VERSION]);
    if (is_string($o10350)) {
        $v10350 = $actions->view($o10350, $admin); // echte Bestellung: alle Gruppen
        $check($v10350['pickup'] === true && array_filter($v10350['groups'], fn ($g) => $g['pickup'] !== true) === [], 'Bestellung 10350: Abholung erkannt, alle Gruppen pickup (' . count($v10350['groups']) . ' Gruppen)', [$v10350['pickup'], array_column($v10350['groups'], 'pickup', 'groupKey')]);
    } else {
        echo 'hinweis Bestellung 10350 fehlt – Fall übersprungen' . PHP_EOL;
    }
    $gk = $groupOf($vw, $k1);
    $check($vw['pickup'] === true && $gk['pickup'] === true && (int) $conn->fetchOne('SELECT pickup FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$gk['id']]) === 0,
        'Abholung aus der Bestellung (Vectura-Form) auch für schon angelegte Gruppe', [$vw['pickup'], $gk['pickup']]);
    $check($gk['allowedActions'] === ['move', 'start', 'pickupReady'] && $gk['address'] === null, 'Abholung: pickupReady statt finish, keine Adresse', $gk);
    $check($paths($fails(fn () => $actions->finish($gk['id'], ['expectedRevision' => $gk['revision']], $admin))) === [''], 'Versand fertig bei Abholung → 422');
    $events = [];
    $vk = $actions->pickupReady($gk['id'], ['note' => 'Regal 3', 'expectedRevision' => $gk['revision']], $admin);
    $pr2 = $named(OpusStepEvent::SHIPMENT_PICKUP_READY);
    $check(count($pr2) === 1 && $pr2[0]->getJobId() === $k1 && $opus($pr2[0])['statusKey'] === 'pickup_ready' && $opus($pr2[0])['note'] === 'Regal 3'
        && $opus($pr2[0])['shipmentGroup']['status'] === 'done' && $opus($pr2[0])['shipmentGroup']['pickup'] === true && count($opus($pr2[0])['shipmentGroup']['lineItemIds']) === 1, 'opus.shipment.pickup_ready einmal, Positionen ohne Storno', $pr2 ? $opus($pr2[0]) : array_map(fn ($e) => $e->getName(), $events));
    $status = $c->get(JobStatusProvider::class)->forOrder($orders[1], Context::createDefaultContext());
    $mine = array_values(array_filter($status, fn ($p) => ($p['jobId'] ?? null) === $k1))[0] ?? null;
    $check(($mine['statusKey'] ?? null) === 'pickup_ready', 'JobStatusProvider: statusKey pickup_ready', $mine);
    $check(count($logs($k1, 'shipment.pickup_ready')) === 1 && $reader->job($k1, $admin)['status'] === 'done', 'Protokoll shipment.pickup_ready, Job fertig');

    // 10. Überspringen: J2 kommt an, Versand-Schritt übersprungen → raus aus der Gruppe (Gruppe entfällt)
    $steps->finish($stepAt($reader->job($j2, $admin), 'ZSDR')['id'], 'waiting', null, $admin);
    $g2 = $groupOf($view($orders[0]), $j2);
    $check($g2['status'] === 'ready' && $g2['arrived'] === 1, 'J2 allein da → ready', $g2);
    $err = $fails(fn () => $stations->update($st['vers'], ['shipping' => false], $admin));
    $check($paths($err) === ['shipping'], 'shipping abwählen mit offener Gruppe → 422', $err);
    $steps->skip($stepAt($reader->job($j2, $admin), 'ZSVS')['id'], 'waiting', 'Kunde holt selbst', $admin);
    $check(count($logs($j2, 'shipment.removed')) === 1 && $conn->fetchOne('SELECT shipment_group_id FROM ld_opus_job WHERE id = UNHEX(?)', [$j2]) === null
        && $conn->fetchOne('SELECT 1 FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$g2['id']]) === false, 'übersprungen: raus, leere Gruppe entfällt');
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $setVectura(true);
    foreach ($orderFields ?? [] as $id => $fields) {
        $conn->executeStatement('UPDATE `order` SET custom_fields = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$fields === false ? null : $fields, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = $cleanGroups(); // nur neue, leere Gruppen (alle Jobs sind gelöscht)
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZS %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZS %'");
    $conn->executeStatement('UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE \'ZS %\'');
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZS%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZS %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left += (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZS%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZS %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZS %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    foreach ($orders ?? [] as $orderId) { $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$orderId]), $groupsBefore)); } // nur neue Gruppen
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Regeln unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $check($after[4] === $before[4], 'fremde Sendungsgruppen unverändert');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher', array_keys($payloads));
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
