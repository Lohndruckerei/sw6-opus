<?php
// Shop-Test „Verpackung und Versand an einer Station, Teilmengen“ (Vertrag 0.13, N6c): Sammelstation mit Pflicht-
// Prüfliste, „Verpacken beginnen“ je Gruppe (start, 409 bei veraltet bzw. schon begonnen), groupBrief started/
// allowedActions, groupJob groupQuantity/shippedQuantity/started/checklist/allowedActions, „Versand fertig“ mit
// Prüfliste je Position (422 CHECKLIST_INCOMPLETE mit missingSteps, ohne meta.shipping), Mengen prüfen (422
// VALIDATION_FAILED), Teilmenge → Restgruppe (origin partial, fromGroupId), Schritt bleibt offen, Prüfliste je
// Teilsendung (Sollwert = Menge), letzte Teilsendung erledigt den Schritt (step.checklist), Ereignisse mit
// shipmentGroup.lineItems (Menge dieser Gruppe), „Abholbereit“ mit Teilmenge (opus.shipment.pickup_ready).
// Ohne echte Vectura-Meldung (Testschalter). Eigene Prozesse, Stationen, Regel und Jobs (Präfix ZT); räumt alles ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/ShipmentPartialShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=ShipmentPartialShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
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
$resolver = $prop($a, 'checklistResolver');

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position, checklist FROM ld_opus_process WHERE name NOT LIKE 'ZT %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZT%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZT %' ORDER BY id"),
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
$view = fn (string $orderId) => $actions->view($orderId, $admin);
$setVectura = fn (bool $on) => (function () use ($on) { $this->reportToVectura = $on; })->call($actions);
$setVectura(false); // keine echte Sendung bei Vectura aus diesem Test
$groupOf = fn (array $v, string $jobId, ?string $status = null) => array_values(array_filter($v['groups'], fn ($g) => in_array($jobId, array_column($g['jobs'], 'jobId'), true) && ($status === null || $g['status'] === $status)))[0] ?? null;
$member = fn (?array $g, string $jobId) => array_values(array_filter($g['jobs'] ?? [], fn ($j) => $j['jobId'] === $jobId))[0] ?? null;
$logs = fn (string $jobId, string $action) => $conn->fetchAllAssociative('SELECT action, old_value, new_value, reason FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at', [$jobId, $action]);
$paths = fn (?array $err) => array_column($err['meta']['errors'] ?? [], 'path');
$keys = fn (?array $list) => array_column($list['items'] ?? [], 'key');
$qtyItem = fn (?array $list) => array_values(array_filter($list['items'] ?? [], fn ($i) => $i['key'] === 'quantity'))[0] ?? null;
$ticks = fn (array $g) => array_values(array_map(fn ($j) => ['stepId' => $j['stepId'], 'checklist' => array_column($j['checklist']['items'] ?? [], 'key')], array_filter($g['jobs'], fn ($j) => $j['checklist'] !== null)));

$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');

try {
    // --- Aufbau: ZT Druck → ZT Verpacken (Sammelstation, Pflicht-Prüfliste)
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id, name FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zt_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['druck' => 'ZT Druck', 'pack' => 'ZT Verpacken'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9600 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $processes->update($pr['pack'], ['checklistRequired' => true, 'checklist' => [
        ['key' => 'quantity', 'type' => 'quantity'],
        ['key' => 'sauber', 'type' => 'text', 'label' => ['de-DE' => 'Kantenschutz und Folie', 'en-GB' => 'Edge protection and film']],
    ]], $admin);
    $resolver->reset();
    $st['druck'] = $stations->create(['name' => 'ZT Druck', 'shortName' => 'ZTDR', 'position' => 9610, 'processId' => $pr['druck']], $admin)['id'];
    $vp = $stations->create(['name' => 'ZT Verpackung', 'shortName' => 'ZTVP', 'position' => 9620, 'processId' => $pr['pack'], 'shipping' => true,
        'statusOnStart' => ['key' => 'packing_started', 'label' => 'Wird verpackt'], 'statusOnFinish' => ['key' => 'shipping_ready', 'label' => 'Versandbereit']], $admin);
    $st['pack'] = $vp['id'];
    $check($vp['shipping'] === true, 'Sammelstation ZT Verpackung (shipping, statusOnStart packing_started)', $vp);
    $ruleService->create(['name' => 'ZT Teilmengen', 'description' => 'Test N6c', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zt_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['pack']]]], $admin);

    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 2", [Defaults::LIVE_VERSION]);
    if (count($orders) < 2) {
        throw new RuntimeException('keine zwei Bestellungen mit je zwei Positionen ohne Job im Shop');
    }
    $make = function (string $orderId, array $quantities) use ($conn, &$payloads, &$jobs, $jobService): array {
        $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT ?",
            [$orderId, Defaults::LIVE_VERSION, count($quantities)], [2 => \Doctrine\DBAL\ParameterType::INTEGER]);
        $ids = [];
        foreach ($items as $i => $row) {
            $payloads[$row['id']] = $row['payload'];
            $payload = is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
            $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zt-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zt-folie', 'name' => 'ZT Folie'],
                'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
                'options' => [['group' => 'zt_test', 'groupName' => 'ZT Test', 'value' => 'ja', 'valueName' => 'ja']]];
            $payload['ldDeliveryDate'] = '2026-12-22';
            $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $row['id'], Defaults::LIVE_VERSION]);
            $jobs[] = $ids[] = $id = $jobService->createForLineItem($row['id'], Context::createDefaultContext(), 'ZT Test', 'Test Teilmengen');
            // Stückzahl des eigenen Jobs für Teilmengen (die Bestellposition bleibt unverändert)
            $conn->executeStatement('UPDATE ld_opus_job SET quantity = ? WHERE id = UNHEX(?)', [$quantities[$i], $id]);
            $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
                WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZT%'", [$id]);
            $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [$id]);
        }

        return $ids;
    };

    // 1. Zwei Positionen (500 und 20 Stück) kommen an → Gruppe ready
    [$a1, $a2] = $make($orders[0], [500, 20]);
    foreach ([$a1, $a2] as $id) {
        $steps->finish($stepAt($reader->job($id, $admin), 'ZTDR')['id'], 'waiting', null, $admin);
    }
    $v = $view($orders[0]);
    $g = $groupOf($v, $a1);
    $m1 = $member($g, $a1);
    $check($g['status'] === 'ready' && $g['allowedActions'] === ['move', 'start', 'finish'] && $g['fromGroupId'] === null, 'Gruppe ready: move, start, finish; fromGroupId null', $g['allowedActions']);
    $check($m1['quantity'] === 500 && $m1['groupQuantity'] === 500 && $m1['shippedQuantity'] === 0 && $m1['started'] === false && $m1['allowedActions'] === ['start', 'block'],
        'groupJob: groupQuantity 500, shippedQuantity 0, started false, Aktionen start/block', $m1);
    $check(($m1['checklist']['required'] ?? null) === true && $keys($m1['checklist']) === ['quantity', 'sauber'] && $qtyItem($m1['checklist'])['expected'] === 500
        && $m1['checklist']['checkedAt'] === null && $qtyItem($m1['checklist'])['ok'] === null, 'groupJob.checklist frisch, Sollwert 500', $m1['checklist']);
    $brief = $stepAt($reader->job($a1, $admin), 'ZTVP')['collect'];
    $check($brief['started'] === 0 && $brief['allowedActions'] === ['move', 'start', 'finish'], 'groupBrief: started 0, allowedActions der Gruppe', $brief);

    // 2. Verpacken beginnen
    $err = $fails(fn () => $actions->start($g['id'], ['expectedRevision' => $g['revision'] + 3], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_CHANGED' && $err['status'] === 409 && isset($err['meta']['shipping']), 'start veraltet → 409 CHANGED mit meta.shipping', $err['code'] ?? $err);
    $events = [];
    $v = $actions->start($g['id'], ['expectedRevision' => $g['revision'], 'note' => 'Packtisch 2'], $admin);
    $g = $groupOf($v, $a1);
    $check($g['status'] === 'ready' && $g['allowedActions'] === ['move', 'finish'] && $member($g, $a1)['started'] === true && $member($g, $a2)['started'] === true
        && $member($g, $a1)['allowedActions'] === ['block'], 'nach start: beide begonnen, Gruppe move/finish, Position block', $g);
    $vp1 = $stepAt($reader->job($a1, $admin), 'ZTVP');
    $check($vp1['status'] === 'in_progress' && $vp1['collect']['started'] === 2 && $vp1['collect']['allowedActions'] === ['move', 'finish'], 'Schritt in Arbeit, groupBrief started 2', $vp1['collect']);
    $started = $named(OpusStepEvent::STEP_STARTED);
    $check(count($started) === 2 && $opus($started[0])['statusKey'] === 'packing_started' && $opus($started[0])['shipmentGroup']['groupId'] === $g['id'], 'opus.step.started je Job mit packing_started und shipmentGroup', array_map($opus, $started));
    $sl = $logs($a1, 'step.started'); // erster Eintrag: „Fertig“ an ZT Druck ohne Start
    $check(count($sl) === 2 && end($sl)['reason'] === 'Packtisch 2', 'Protokoll step.started an der Sammelstation mit Hinweis', $sl);
    $err = $fails(fn () => $actions->start($g['id'], ['expectedRevision' => $g['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_GROUP_CHANGED', 'start, wenn schon alles begonnen → 409 CHANGED', $err['code'] ?? $err);

    // 3. Prüfliste und Mengen prüfen
    $err = $fails(fn () => $actions->finish($g['id'], ['expectedRevision' => $g['revision']], $admin));
    $ms = $err['meta']['missingSteps'] ?? [];
    $check(($err['code'] ?? null) === 'OPUS__CHECKLIST_INCOMPLETE' && $err['status'] === 422 && count($ms) === 2 && $ms[0]['jobId'] === $a1 && $ms[0]['missing'] === ['quantity', 'sauber']
        && !isset($err['meta']['shipping']) && $err['meta']['groupId'] === $g['id'], '422 CHECKLIST_INCOMPLETE mit missingSteps, ohne meta.shipping', $err);
    $partTicks = $ticks($g);
    $partTicks[1]['checklist'] = ['quantity'];
    $err = $fails(fn () => $actions->finish($g['id'], ['expectedRevision' => $g['revision'], 'checklists' => $partTicks], $admin));
    $check(($err['meta']['missingSteps'] ?? null) == [['stepId' => $member($g, $a2)['stepId'], 'jobId' => $a2, 'jobNumber' => $member($g, $a2)['jobNumber'], 'missing' => ['sauber']]], 'ein Punkt fehlt → missingSteps nur dieser', $err);
    $err = $fails(fn () => $actions->finish($g['id'], ['expectedRevision' => $g['revision'], 'checklists' => $ticks($g), 'quantities' => [['jobId' => $a1, 'quantity' => 501]]], $admin));
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $paths($err) === ['quantities/0/quantity'], 'Menge über groupQuantity → 422 quantities/0/quantity', $err);
    $err = $fails(fn () => $actions->finish($g['id'], ['expectedRevision' => $g['revision'], 'checklists' => [['stepId' => $member($g, $a1)['stepId'], 'checklist' => ['quantity', 'gibtsnicht']]], 'quantities' => [['jobId' => str_repeat('b', 32), 'quantity' => 1], ['jobId' => $a1, 'quantity' => 0]]], $admin));
    $check($paths($err) === ['quantities/1/quantity'], 'Menge 0 → 422 (Form vor Inhalt)', $paths($err));
    $err = $fails(fn () => $actions->finish($g['id'], ['expectedRevision' => $g['revision'], 'checklists' => [['stepId' => $member($g, $a1)['stepId'], 'checklist' => ['quantity', 'gibtsnicht']]], 'quantities' => [['jobId' => str_repeat('b', 32), 'quantity' => 1]]], $admin));
    $check($paths($err) === ['quantities/0/jobId', 'checklists/0/checklist/1'], 'fremder Job und unbekannter Punkt → 422', $paths($err));
    $check($groupOf($view($orders[0]), $a1)['revision'] === $g['revision'], 'nach Fehlern nichts geändert');

    // 4. Teilmenge: 300 von 500, Position 2 ganz
    $events = [];
    $v = $actions->finish($g['id'], ['expectedRevision' => $g['revision'], 'trackingCodes' => ['ZT1'], 'note' => 'Rest morgen',
        'checklists' => $ticks($g), 'quantities' => [['jobId' => $a1, 'quantity' => 300]]], $admin);
    $done = $groupOf($v, $a1, 'done');
    $rest = $groupOf($v, $a1, 'ready');
    $d1 = $member($done, $a1);
    $check($done !== null && $done['id'] === $g['id'] && $d1['groupQuantity'] === 300 && $d1['shippedQuantity'] === 0 && $member($done, $a2)['groupQuantity'] === 20
        && $done['allowedActions'] === [] && $d1['allowedActions'] === [], 'fertige Gruppe: 300 + 20', $done);
    $check(($d1['checklist']['checkedAt'] ?? null) !== null && $qtyItem($d1['checklist'])['expected'] === 300 && $qtyItem($d1['checklist'])['ok'] === true && $d1['checklist']['checkedBy']['type'] === 'user',
        'Prüfliste der Teilsendung eingefroren: Sollwert 300, abgehakt, wer/wann', $d1['checklist']);
    $r1 = $member($rest, $a1);
    $check($rest !== null && $rest['origin'] === 'partial' && $rest['fromGroupId'] === $g['id'] && $rest['total'] === 1 && $rest['allowedActions'] === ['move', 'finish']
        && $r1['groupQuantity'] === 200 && $r1['shippedQuantity'] === 300 && $r1['started'] === true && $r1['allowedActions'] === ['block'], 'Restgruppe partial: 200, schon 300 versendet, begonnen', $rest);
    $check($qtyItem($r1['checklist'])['expected'] === 200 && $qtyItem($r1['checklist'])['ok'] === null && $r1['checklist']['checkedAt'] === null, 'Restgruppe: Prüfliste frisch, Sollwert 200', $r1['checklist']);
    $job1 = $reader->job($a1, $admin);
    $check($stepAt($job1, 'ZTVP')['status'] === 'in_progress' && $job1['status'] !== 'done' && $stepAt($job1, 'ZTVP')['checklist']['checkedAt'] === null, 'Schritt Position 1 bleibt offen, step.checklist noch ohne Stand', $stepAt($job1, 'ZTVP'));
    $job2 = $reader->job($a2, $admin);
    $check($stepAt($job2, 'ZTVP')['status'] === 'done' && $job2['status'] === 'done' && ($stepAt($job2, 'ZTVP')['checklist']['checkedAt'] ?? null) !== null, 'Position 2 erledigt, step.checklist mit Stand', $stepAt($job2, 'ZTVP')['checklist']);
    $fin = $named(OpusStepEvent::STEP_FINISHED);
    $line1 = $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$a1]);
    $line2 = $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$a2]);
    $check(count($fin) === 1 && $fin[0]->getJobId() === $a2 && $opus($fin[0])['shipmentGroup']['lineItems'] == [['orderLineItemId' => $line1, 'quantity' => 300], ['orderLineItemId' => $line2, 'quantity' => 20]],
        'nur step.finished Position 2, shipmentGroup.lineItems mit Mengen dieser Gruppe', $fin ? $opus($fin[0])['shipmentGroup'] : array_map(fn ($e) => $e->getName(), $events));
    $sf = $logs($a1, 'shipment.finished');
    $nv = json_decode($sf[0]['new_value'] ?? 'null', true);
    $check(count($sf) === 1 && $nv['quantity'] === 300 && $nv['rest'] === 200 && $nv['restGroupKey'] === $rest['groupKey'] && count($nv['checklist']) === 2 && $sf[0]['reason'] === 'Rest morgen',
        'Protokoll shipment.finished: Menge 300, Rest 200, Prüfliste', $nv);

    // 5. letzte Teilsendung: 200
    $err = $fails(fn () => $actions->finish($rest['id'], ['expectedRevision' => $rest['revision'], 'quantities' => [['jobId' => $a1, 'quantity' => 201]], 'checklists' => $ticks($rest)], $admin));
    $check(($err['meta']['errors'][0]['message'] ?? '') === 'Höchstens 200 Stück – so viele sind in dieser Sendung.', 'Rest: höchstens 200', $err);
    $events = [];
    $v = $actions->finish($rest['id'], ['expectedRevision' => $rest['revision'], 'checklists' => $ticks($rest)], $admin);
    $dones = array_values(array_filter($v['groups'], fn ($x) => $x['status'] === 'done'));
    $second = array_values(array_filter($dones, fn ($x) => $x['id'] === $rest['id']))[0] ?? null;
    $check(count($dones) === 2 && $member($second, $a1)['groupQuantity'] === 200 && $member($second, $a1)['shippedQuantity'] === 300
        && $member($groupOf($v, $a2), $a1)['groupQuantity'] === 300 && $member($groupOf($v, $a2), $a1)['shippedQuantity'] === 0, 'zwei fertige Gruppen: 300 (vorher 0) und 200 (vorher 300)', array_map(fn ($x) => [$x['label'], $x['jobs']], $dones));
    $job1 = $reader->job($a1, $admin);
    $vs1 = $stepAt($job1, 'ZTVP');
    $check($vs1['status'] === 'done' && $job1['status'] === 'done' && $qtyItem($vs1['checklist'])['expected'] === 200 && $vs1['checklist']['checkedAt'] !== null, 'letzte Teilsendung: Schritt erledigt, step.checklist = Stand der letzten (200)', $vs1['checklist']);
    $fin = $named(OpusStepEvent::STEP_FINISHED, $a1);
    $check(count($fin) === 1 && $opus($fin[0])['shipmentGroup']['lineItems'] == [['orderLineItemId' => $line1, 'quantity' => 200]] && count($named(OpusStepEvent::JOB_FINISHED, $a1)) === 1,
        'step.finished und job.finished mit lineItems 200', $fin ? $opus($fin[0])['shipmentGroup'] : null);
    $check($conn->fetchOne('SELECT LOWER(HEX(shipment_group_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$a1]) === $rest['id'], 'Job zeigt auf die letzte Gruppe');

    // 6. Abholbereit mit Teilmenge (zweite Bestellung, eine Position, 10 Stück, ohne „Verpacken beginnen“)
    [$b1] = $make($orders[1], [10]);
    $orderFields[$orders[1]] = $conn->fetchOne('SELECT custom_fields FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orders[1], Defaults::LIVE_VERSION]);
    $conn->executeStatement("UPDATE `order` SET custom_fields = JSON_SET(COALESCE(custom_fields, JSON_OBJECT()), '$.ld_vectura_pickup', CAST(? AS JSON)) WHERE id = UNHEX(?) AND version_id = UNHEX(?)",
        [json_encode(['schema' => 1, 'address' => "ZT Abholung\nTeststr. 1", 'hint' => null, 'hintKey' => null, 'date' => null]), $orders[1], Defaults::LIVE_VERSION]);
    $steps->finish($stepAt($reader->job($b1, $admin), 'ZTDR')['id'], 'waiting', null, $admin);
    $gb = $groupOf($view($orders[1]), $b1);
    $check($gb['allowedActions'] === ['move', 'start', 'pickupReady'], 'Abholung: move, start, pickupReady', $gb['allowedActions']);
    $events = [];
    $v = $actions->pickupReady($gb['id'], ['expectedRevision' => $gb['revision'], 'quantities' => [['jobId' => $b1, 'quantity' => 4]], 'checklists' => $ticks($gb)], $admin);
    $pu = $named(OpusStepEvent::SHIPMENT_PICKUP_READY);
    $lineB = $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$b1]);
    $check(count($pu) === 1 && $opus($pu[0])['shipmentGroup']['lineItems'] == [['orderLineItemId' => $lineB, 'quantity' => 4]] && $opus($pu[0])['shipmentGroup']['status'] === 'done',
        'opus.shipment.pickup_ready mit lineItems 4', $pu ? $opus($pu[0])['shipmentGroup'] : array_map(fn ($e) => $e->getName(), $events));
    $check(count($named(OpusStepEvent::STEP_STARTED, $b1)) === 1 && $named(OpusStepEvent::STEP_FINISHED, $b1) === [], 'Teilmenge ohne Beginnen: Schritt gestartet, nicht erledigt');
    $rb = $groupOf($v, $b1, 'ready');
    $check($rb !== null && $rb['origin'] === 'partial' && $rb['pickup'] === true && $rb['allowedActions'] === ['move', 'pickupReady'] && $member($rb, $b1)['groupQuantity'] === 6
        && $member($rb, $b1)['shippedQuantity'] === 4, 'Rest abholbereit-Gruppe: 6, schon 4', $rb);
    $events = [];
    $actions->pickupReady($rb['id'], ['expectedRevision' => $rb['revision'], 'checklists' => $ticks($rb)], $admin);
    $check($reader->job($b1, $admin)['status'] === 'done' && count($named(OpusStepEvent::SHIPMENT_PICKUP_READY)) === 1
        && $opus($named(OpusStepEvent::SHIPMENT_PICKUP_READY)[0])['shipmentGroup']['lineItems'] == [['orderLineItemId' => $lineB, 'quantity' => 6]], 'zweite Abholung: 6, Job fertig');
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
    // nur neue Gruppen der beiden Testbestellungen (auch fertige Teilsendungen dieses Tests)
    $left = 0;
    foreach ($orders ?? [] as $orderId) {
        foreach (array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$orderId]), $groupsBefore) as $gid) {
            $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$gid]);
        }
        $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$orderId]), $groupsBefore));
    }
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZT %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZT %'");
    $conn->executeStatement('UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE \'ZT %\'');
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZT%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZT %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left += (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZT%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZT %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZT %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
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
