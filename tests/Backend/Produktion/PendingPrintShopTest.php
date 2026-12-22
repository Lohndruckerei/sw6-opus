<?php
// Shop-Test Vertrag 0.17 (R-OD-1 a, Benutzer 10.12.): Eine Sendung wartet auch auf interne Druckpositionen derselben
// Bestellung ohne Job. Zubehör ohne Druck (wie SW10501) bekommt bei der Freigabe in Ordo einen Job; seine Gruppe bleibt
// collecting (pendingPositions, total mit, groupBrief.pending, 409 bei „Versand fertig“), bis die Druckposition einen Job
// hat und ankommt, storniert bzw. versendet gemeldet oder nach extern umgeleitet wird. Protokoll shipment.pending_changed,
// idempotent; „Trotzdem freigeben“ als Ausweg, danach kommt der Druckjob nicht in die freigegebene Gruppe.
//
// Nimmt die echten Stationen und Prozesse (ändert sie nicht), setzt die Payloads zweier Positionen einer Bestellung ohne
// Job nur vorübergehend, Ordos Ziel als Attrappe, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher, keine
// Vectura-Sendung) und räumt ab (Jobs, Gruppen, ld_opus_line_item_closed der beiden Positionen).
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/PendingPrintShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=PendingPrintShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\PendingPositions;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\OrdoPositionSubscriber;
use Psr\Log\AbstractLogger;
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
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

$reader = $c->get(JobReader::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$engine = $c->get(RoutingEngine::class);

// Ordos Ziel je Position als Attrappe (lose wie der echte PositionTargetProvider: forLineItem, forOrder)
$provider = new class() {
    public array $targets = [];
    public int $calls = 0;
    public function forLineItem(string $lineItemId, Context $context): ?array { return $this->targets[$lineItemId] ?? null; }
    public function forOrder(string $orderId, Context $context): array { ++$this->calls; return $this->targets; }
};

$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader);
$pending = new PendingPositions($conn, $provider);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder, $pending);
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, $dispatcher, $engine, $keeper);
$a = $c->get(ShipmentActionService::class);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $prop($a, 'container'), $prop($a, 'checklistResolver'));
(function () { $this->reportToVectura = false; })->call($actions); // keine echte Sendung bei Vectura

$logger = new class() extends AbstractLogger {
    public array $errors = [];
    public function log($level, \Stringable|string $message, array $context = []): void { $this->errors[] = [$level, (string) $message, isset($context['exception']) ? $context['exception']->getMessage() . ' @' . $context['exception']->getFile() . ':' . $context['exception']->getLine() : null]; }
};
$sub = new OrdoPositionSubscriber($steps, $c->get(Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry::class), $logger, $jobService, $conn, $provider, $pending, $keeper, $dispatcher);
$state = fn (string $lineItemId, string $to, string $orderId) => new class($lineItemId, $to, $orderId) {
    public function __construct(private string $li, private string $to, private string $order) {}
    public function getValues(): array { return ['position' => ['positionId' => str_repeat('a', 32), 'lineItemId' => $this->li, 'orderId' => $this->order, 'from' => 'released', 'to' => $this->to, 'reason' => null, 'actor' => 'Lisa Test']]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};
$targetEvent = fn (string $lineItemId, bool $internal, string $previous) => new class($lineItemId, $internal, $previous) {
    public function __construct(private string $li, private bool $internal, private string $previous) {}
    public function getValues(): array { return ['target' => ['lineItemId' => $this->li, 'internal' => $this->internal, 'previousTarget' => $this->previous, 'supplierId' => null, 'reason' => 'manual', 'actor' => 'Lisa Test']]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$groupsBefore = $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id');
$payloads = []; $jobs = [];
$jobsOf = fn (string $li) => $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$li]);
$groupOf = fn (string $jobId) => (string) $conn->fetchOne('SELECT LOWER(HEX(shipment_group_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);
$logs = fn (string $jobId, string $action) => $conn->fetchAllAssociative('SELECT actor_name, reason, old_value, new_value FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at', [$jobId, $action]);
$names = function () use (&$events) { return array_map(fn ($e) => $e->getName(), $events); }; // Referenz: $events wird neu gesetzt
$arrive = function (string $jobId) use ($conn, $steps, $admin) {
    // alle Schritte vor der Versand-Station überspringen (Durchlauf)
    foreach ($conn->fetchAllAssociative("SELECT LOWER(HEX(s.id)) id FROM ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id
        WHERE s.job_id = UNHEX(?) AND s.status = 'waiting' AND (st.code IS NULL OR st.code <> 'shipping') ORDER BY s.position", [$jobId]) as $row) {
        $steps->skip($row['id'], 'waiting', 'Test 0.17: Durchlauf', $admin);
    }
};
$lineItems = [];

try {
    if ($groupReader->shippingStationId() === null) {
        throw new RuntimeException('keine Versand-Station (code shipping) im Shop');
    }
    $orderId = $conn->fetchOne("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) = 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if (!is_string($orderId)) {
        throw new RuntimeException('keine Bestellung mit genau zwei Positionen ohne Job im Shop');
    }
    $orderNumber = (string) $conn->fetchOne('SELECT order_number FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orderId, Defaults::LIVE_VERSION]);
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload, position FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position", [$orderId, Defaults::LIVE_VERSION]);
    foreach ($items as $row) {
        $payloads[$row['id']] = $row['payload'];
    }
    [$print, $plain] = [$items[0]['id'], $items[1]['id']];
    $lineItems = [$print, $plain];
    $printNumber = $orderNumber . ' - ' . max(1, (int) $items[0]['position']);
    $conn->executeStatement('DELETE FROM ld_opus_line_item_closed WHERE line_item_id IN (UNHEX(?), UNHEX(?))', [$print, $plain]);
    $base = fn (string $id) => array_diff_key(is_string($payloads[$id]) ? (json_decode($payloads[$id], true) ?: []) : [], ['ldMensura' => 1, 'ldProba' => 1, 'ldDeliveryDate' => 1]);
    $setPayload = fn (string $id, array $p) => $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($p), $id, Defaults::LIVE_VERSION]);
    $setPayload($print, $base($print) + ['ldDeliveryDate' => '2026-12-21', 'ldMensura' => ['schema' => 1, 'calculation' => 'zo-calc', 'configuration' => ['zo' => true],
        'material' => ['id' => str_repeat('0', 32), 'key' => 'zo-folie', 'name' => 'ZO Folie'], 'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1, 'options' => []]]);
    $setPayload($plain, $base($plain));
    $provider->targets = [$print => ['internal' => true], $plain => ['internal' => true]];

    // --- 1. Zubehör freigegeben (Zahlung): Job nur für die Verpackung, Gruppe wartet auf die Druckposition ohne Job
    $check(($pending->forOrder($orderId, Context::createDefaultContext())[0]['positionNumber'] ?? null) === $printNumber, 'PendingPositions: Druckposition ohne Job offen (' . $printNumber . ')');
    $sub->onStateChanged($state($plain, 'released', $orderId));
    $plainJob = $jobsOf($plain)[0] ?? '';
    $jobs[] = $plainJob;
    $check($plainJob !== '' && $logger->errors === [], 'released → Job für das Zubehör', $logger->errors);
    $gid = $groupOf($plainJob);
    $g = $groupReader->group($gid, true);
    $check(($g['status'] ?? null) === 'collecting' && $g['arrived'] === 1 && $g['total'] === 2 && array_column($g['pending'], 'positionNumber') === [$printNumber],
        'Gruppe collecting: 1 von 2, wartet auf ' . $printNumber, [$g['status'] ?? null, $g['arrived'] ?? null, $g['total'] ?? null, $g['pending'] ?? null]);
    $view = $actions->view($orderId, $admin);
    $vg = array_values(array_filter($view['groups'], fn ($x) => $x['id'] === $gid))[0] ?? [];
    $check(($vg['pendingPositions'][0]['lineItemId'] ?? null) === $print && ($vg['pendingPositions'][0]['quantity'] ?? 0) >= 1 && !in_array('finish', $vg['allowedActions'] ?? [], true)
        && in_array('release', $vg['allowedActions'] ?? [], true), 'Versand-Ansicht: pendingPositions, kein finish, release möglich', $vg['pendingPositions'] ?? null);
    $collect = $groupReader->forJobs([$plainJob])[$plainJob]['collect'] ?? [];
    $check(($collect['pending'] ?? null) === 1 && ($collect['total'] ?? null) === 2 && ($collect['waitingFor'] ?? null) === [], 'groupBrief: pending 1, total 2, waitingFor leer', $collect);
    $check(in_array(OpusStepEvent::STEP_COLLECT_WAITING, $names(), true) && !in_array(OpusStepEvent::STEP_READY, $names(), true), 'Ereignis collect_waiting, kein step.ready', $names());
    $pl = $logs($plainJob, 'shipment.pending_changed');
    $check(count($pl) === 1 && json_decode($pl[0]['new_value'], true)['pending'] === [$printNumber] && str_contains((string) $pl[0]['reason'], $printNumber),
        'Protokoll shipment.pending_changed: wartet auf ' . $printNumber, $pl);
    try {
        $actions->finish($gid, ['trackingCodes' => [], 'notifyCustomer' => false, 'expectedRevision' => $g['revision']], $admin);
        $check(false, '„Versand fertig“ müsste 409 geben');
    } catch (OpusException $e) {
        $check($e->getErrorCode() === 'OPUS__SHIPMENT_GROUP_INCOMPLETE' && str_contains($e->getMessage(), $printNumber . ' (noch kein Arbeitsauftrag)'), '„Versand fertig“ → 409 INCOMPLETE, nennt ' . $printNumber, $e->getMessage());
    }

    // --- 2. idempotent: erneut bewerten ändert nichts
    $events = [];
    $rev = (int) $conn->fetchOne('SELECT revision FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$gid]);
    $keeper->reviewOrder($orderId, new \Lohndruckerei\Opus\Service\Actor('integration', 'Ordo'), Context::createDefaultContext());
    $sub->onTargetChanged($targetEvent($print, true, 'internal'));
    $check($events === [] && count($logs($plainJob, 'shipment.pending_changed')) === 1 && (int) $conn->fetchOne('SELECT revision FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$gid]) === $rev,
        'erneut bewertet: keine Ereignisse, kein Eintrag, Revision gleich', [$names(), $rev]);

    // --- 3. Storno der Druckposition ohne Job → ready; zweimal gemeldet → ein Eintrag
    $events = [];
    $sub->onStateChanged($state($print, 'cancelled', $orderId));
    $sub->onStateChanged($state($print, 'cancelled', $orderId));
    $g = $groupReader->group($gid, true);
    $pl = $logs($plainJob, 'shipment.pending_changed');
    $check(($g['status'] ?? null) === 'ready' && $g['pending'] === [] && $g['total'] === 1, 'Storno ohne Job → Gruppe ready, 1 von 1', [$g['status'] ?? null, $g['pending'] ?? null]);
    $check(count($pl) === 2 && str_contains((string) $pl[1]['reason'], $printNumber . ' storniert') && $pl[1]['actor_name'] === 'Ordo' && json_decode($pl[1]['new_value'], true)['status'] === 'ready',
        'Protokoll: „' . $printNumber . ' storniert“, Akteur Ordo, einmal', $pl);
    $check((array_count_values($names())[OpusStepEvent::STEP_READY] ?? 0) === 1 && $logger->errors === [], 'opus.step.ready einmal für das Zubehör', [$names(), $logger->errors]);
    $check($conn->fetchOne('SELECT reason FROM ld_opus_line_item_closed WHERE line_item_id = UNHEX(?)', [$print]) === 'cancelled', 'Storno gemerkt (ld_opus_line_item_closed)');

    // --- 4. (nur Test) Storno zurücknehmen → wartet wieder, shipment.waiting
    $conn->executeStatement('DELETE FROM ld_opus_line_item_closed WHERE line_item_id = UNHEX(?)', [$print]);
    $events = [];
    $keeper->reviewOrder($orderId, new \Lohndruckerei\Opus\Service\Actor('integration', 'Ordo'), Context::createDefaultContext());
    $g = $groupReader->group($gid, true);
    $wl = $logs($plainJob, 'shipment.waiting');
    $check(($g['status'] ?? null) === 'collecting' && count($wl) === 1 && json_decode($wl[0]['new_value'], true)['pending'] === [$printNumber], 'wieder offen → collecting, shipment.waiting mit pending', $wl);

    // --- 5. Ziel nach extern → ready (Grund „nicht mehr intern“), zurück nach intern → collecting
    $events = [];
    $provider->targets[$print] = ['internal' => false];
    $sub->onTargetChanged($targetEvent($print, false, 'internal'));
    $g = $groupReader->group($gid, true);
    $pl = $logs($plainJob, 'shipment.pending_changed');
    $check(($g['status'] ?? null) === 'ready' && str_contains((string) end($pl)['reason'], 'nicht mehr intern') && $logger->errors === [], 'Ziel extern → ready, Grund „nicht mehr intern“', [end($pl), $logger->errors]);
    $provider->targets[$print] = ['internal' => true];
    $sub->onTargetChanged($targetEvent($print, true, 'zo-lieferant'));
    $g = $groupReader->group($gid, true);
    $check(($g['status'] ?? null) === 'collecting' && count($logs($plainJob, 'shipment.waiting')) === 2, 'Ziel wieder intern → collecting, shipment.waiting', $g['status'] ?? null);

    // --- 6. Druckjob angelegt (Proba-Freigabe) → kommt in die Gruppe, kein pending_changed; Durchlauf → ready
    $countBefore = count($logs($plainJob, 'shipment.pending_changed'));
    $events = [];
    $printJob = $jobService->createForLineItem($print, Context::createDefaultContext(), 'ZO Test', 'Test 0.17');
    $jobs[] = $printJob;
    $g = $groupReader->group($gid, true);
    $check($groupOf($printJob) === $gid && ($g['status'] ?? null) === 'collecting' && $g['pending'] === [] && $g['total'] === 2 && $g['arrived'] === 1,
        'Druckjob in derselben Gruppe, pending leer, 1 von 2 (Druck läuft)', [$g['status'] ?? null, $g['pending'] ?? null, $g['arrived'] ?? null]);
    $check(count($logs($plainJob, 'shipment.pending_changed')) === $countBefore, 'kein pending_changed, nur weil der Job angelegt wurde');
    $events = [];
    $arrive($printJob);
    $g = $groupReader->group($gid, true);
    $check(($g['status'] ?? null) === 'ready' && $g['arrived'] === 2 && (array_count_values($names())[OpusStepEvent::STEP_READY] ?? 0) >= 2, 'Durchlauf → ready, beide Versand-Schritte dran', [$g['status'] ?? null, $names()]);

    // --- 7. Druckjob abgebrochen (Ziel extern), dann wieder intern → offen; „Trotzdem freigeben“
    $provider->targets[$print] = ['internal' => false];
    $sub->onTargetChanged($targetEvent($print, false, 'internal'));
    $check($conn->fetchOne('SELECT status FROM ld_opus_job WHERE id = UNHEX(?)', [$printJob]) === 'cancelled' && ($groupReader->group($gid, true)['status'] ?? null) === 'ready', 'Ziel extern: Druckjob abgebrochen, Gruppe ready');
    $provider->targets[$print] = ['internal' => true];
    $sub->onTargetChanged($targetEvent($print, true, 'zo-lieferant'));
    $g = $groupReader->group($gid, true);
    $check(($g['status'] ?? null) === 'collecting' && array_column($g['pending'], 'lineItemId') === [$print], 'zurück intern (abgebrochener Job zählt nicht) → wartet wieder', [$g['status'] ?? null, $g['pending'] ?? null]);
    $events = [];
    $actions->release($gid, ['reasonCode' => 'partial_delivery', 'expectedRevision' => $g['revision']], $admin);
    $rid = $groupOf($plainJob);
    $rg = $groupReader->group($rid, true);
    $check($rid !== $gid && ($rg['origin'] ?? null) === 'release' && ($rg['status'] ?? null) === 'ready' && $rg['pending'] === [], 'Trotzdem freigeben → neue Gruppe release, ready, ohne pending', [$rg['origin'] ?? null, $rg['status'] ?? null]);
    $check($groupReader->group($gid, true) === null, 'alte Gruppe ohne aktive Jobs entfällt');
    $printJob2 = $jobService->createForLineItem($print, Context::createDefaultContext(), 'ZO Test', 'Test 0.17 zweiter Druckjob');
    $jobs[] = $printJob2;
    $ng = $groupReader->group($groupOf($printJob2), true);
    $check($groupOf($printJob2) !== $rid && ($ng['origin'] ?? null) === 'rule' && ($groupReader->group($rid, true)['status'] ?? null) === 'ready',
        'späterer Druckjob → eigene Gruppe, freigegebene bleibt ready', [$ng['origin'] ?? null, $ng['groupKey'] ?? null]);
    $check($logger->errors === [], 'keine Fehler im Logger', $logger->errors);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach (array_keys($payloads) as $id) {
        $jobs = [...$jobs, ...$jobsOf($id)];
        $conn->executeStatement('DELETE FROM ld_opus_line_item_closed WHERE line_item_id = UNHEX(?)', [$id]);
    }
    foreach (array_unique(array_filter($jobs)) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $before = array_column($groupsBefore, 'id');
    foreach ($conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)') as $id) {
        if (!in_array($id, $before, true)) {
            $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
        }
    }
    $check($conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id') === $groupsBefore, 'Sendungsgruppen wie vorher');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher');
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
