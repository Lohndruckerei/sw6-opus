<?php
// Shop-Test „Abholung, Versandart oder Lieferadresse ändern sich“ (Vertrag 0.13.1, R21-2): offene Sendungen bleiben und
// werden angepasst (pickup, Lieferadresse, Versandart, revision + 1, neu bewertet), Protokoll shipment.regrouped je Job
// (Automatik, alt/neu {pickup, shippingMethod, groupKey}, Grund), kein Eintrag ohne Änderung, keine Opus-Ereignisse,
// fertige Sendungen unberührt. Die Ereignisse werden gestellt: ld_vectura.pickup.changed als Objekt mit getPayload(),
// order_delivery.written als EntityWrittenEvent – direkt an ShipmentChangeSubscriber, keine echte Vectura-Umstellung,
// keine Shopware-Bestellbearbeitung. Bestellfeld und Lieferung werden per SQL geändert und am Ende zurückgesetzt.
// Ohne echte Vectura-Meldung (Testschalter). Eigene Prozesse, Stationen, Regel und Jobs (Präfix ZW); räumt alles ab.
//
// Aufruf auf LD-DEV nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB), nach database:migrate:
//   docker cp tests/Backend/Produktion/ShipmentRegroupShopTest.php shopware:/tmp/opus-regroup.php && docker exec shopware php /tmp/opus-regroup.php
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\ShipmentChangeSubscriber;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\Uuid\Uuid;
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
// Logger, der mitschreibt: ein Fehler darf nur hier landen, nie als Ausnahme beim Aufrufer
$logged = [];
$logger = new class($logged) extends Psr\Log\AbstractLogger {
    public function __construct(private array &$sink) {}
    public function log($level, string|\Stringable $message, array $context = []): void { $this->sink[] = $level . ': ' . $message; }
};
$subscriber = new ShipmentChangeSubscriber($keeper, $conn, $logger);

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position, checklist FROM ld_opus_process WHERE name NOT LIKE 'ZW %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZW%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZW %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision, pickup, address_key FROM ld_opus_shipment_group ORDER BY id'),
];
$before = $foreign();

$st = []; $pr = []; $jobs = []; $payloads = []; $orderFields = []; $deliveryRows = []; $addressCopy = null; $parkedShipping = null; $orders = [];
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$view = fn (string $orderId) => $actions->view($orderId, $admin);
$setVectura = fn (bool $on) => (function () use ($on) { $this->reportToVectura = $on; })->call($actions);
$setVectura(false); // keine echte Sendung bei Vectura aus diesem Test
$groupOf = fn (array $v, string $jobId, ?string $status = null) => array_values(array_filter($v['groups'], fn ($g) => in_array($jobId, array_column($g['jobs'], 'jobId'), true) && ($status === null || $g['status'] === $status)))[0] ?? null;
$logs = fn (string $jobId) => $conn->fetchAllAssociative("SELECT old_value, new_value, reason, actor_type, actor_name, station_name FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'shipment.regrouped' ORDER BY created_at", [$jobId]);
$row = fn (string $gid) => $conn->fetchAssociative('SELECT status, revision, pickup, address_key, LOWER(HEX(shipping_method_id)) method FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$gid]);
$setPickup = function (string $orderId, bool $on) use ($conn): void {
    $fields = json_decode((string) $conn->fetchOne('SELECT custom_fields FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orderId, Defaults::LIVE_VERSION]) ?: '{}', true) ?: [];
    if ($on) {
        $fields['ld_vectura_pickup'] = ['schema' => 1, 'address' => 'ZW Abholadresse', 'hint' => 'ZW Hinweis', 'hintKey' => null, 'date' => '2026-12-22'];
    } else {
        unset($fields['ld_vectura_pickup']);
    }
    $conn->executeStatement('UPDATE `order` SET custom_fields = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($fields ?: new stdClass()), $orderId, Defaults::LIVE_VERSION]);
};
// gestelltes Vectura-Ereignis (PHP-Ereignis nach Vertrag: getPayload(), getContext())
$pickupEvent = fn (string $orderId, bool $pickup) => new class($orderId, $pickup) {
    public function __construct(private string $orderId, private bool $pickup) {}
    public function getPayload(): array { return ['schema' => 1, 'eventId' => Uuid::randomHex(), 'orderId' => $this->orderId, 'pickup' => $this->pickup, 'previous' => !$this->pickup, 'pickupData' => null, 'occurredAt' => date(DATE_ATOM)]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};
$deliveryEvent = fn (string $deliveryId, array $payload, ?Context $ctx = null) => new EntityWrittenEvent('order_delivery',
    [new EntityWriteResult($deliveryId, ['id' => $deliveryId] + $payload, 'order_delivery', EntityWriteResult::OPERATION_UPDATE)], $ctx ?? Context::createDefaultContext());

$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');

try {
    // Anmeldung im Container: der echte Subscriber hört auf beide Wege
    $real = $c->get('event_dispatcher');
    $hears = fn (string $name) => count(array_filter($real->getListeners($name), fn ($l) => is_array($l) && $l[0] instanceof ShipmentChangeSubscriber)) === 1;
    $check($hears('ld_vectura.pickup.changed') && $hears('Lohndruckerei\\Vectura\\Event\\PickupChangedEvent') && $hears('order_delivery.written'),
        'ShipmentChangeSubscriber angemeldet (Ereignisname, Klassenname, order_delivery.written)');
    $check(in_array('shipping_method_id', array_column($conn->fetchAllAssociative('SHOW COLUMNS FROM ld_opus_shipment_group'), 'Field'), true), 'Migration: Spalte shipping_method_id vorhanden');

    // --- Aufbau: ZW Druck → ZW Versand (Sammelstation, ohne Pflicht-Prüfliste)
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zw_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['druck' => 'ZW Druck', 'pack' => 'ZW Versand'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9700 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZW Druck', 'shortName' => 'ZWDR', 'position' => 9710, 'processId' => $pr['druck']], $admin)['id'];
    $st['pack'] = $stations->create(['name' => 'ZW Versand', 'shortName' => 'ZWVS', 'position' => 9720, 'processId' => $pr['pack'], 'shipping' => true], $admin)['id'];
    $ruleService->create(['name' => 'ZW Versandwechsel', 'description' => 'Test R21-2', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zw_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['pack']]]], $admin);

    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND (SELECT COUNT(*) FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id) = 1
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if ($orders === []) {
        throw new RuntimeException('keine Bestellung mit einer Lieferung und zwei Positionen ohne Job im Shop');
    }
    $orderId = $orders[0];
    $orderFields[$orderId] = $conn->fetchOne('SELECT custom_fields FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orderId, Defaults::LIVE_VERSION]);
    $delivery = $conn->fetchAssociative('SELECT LOWER(HEX(id)) id, LOWER(HEX(shipping_method_id)) method, LOWER(HEX(shipping_order_address_id)) address FROM order_delivery WHERE order_id = UNHEX(?) AND version_id = UNHEX(?)', [$orderId, Defaults::LIVE_VERSION]);
    $deliveryRows[$delivery['id']] = $delivery;
    $methodName = fn (string $id) => (string) $conn->fetchOne('SELECT name FROM shipping_method_translation WHERE shipping_method_id = UNHEX(?) ORDER BY language_id = UNHEX(?) DESC LIMIT 1', [$id, Defaults::LANGUAGE_SYSTEM]);
    $otherMethod = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM shipping_method WHERE id <> UNHEX(?) AND EXISTS (SELECT 1 FROM shipping_method_translation t WHERE t.shipping_method_id = shipping_method.id) ORDER BY active DESC, id LIMIT 1', [$delivery['method']]);
    if ($otherMethod === false) {
        throw new RuntimeException('keine zweite Versandart im Shop');
    }
    $setPickup($orderId, false); // Ausgang: Versand
    $vecturaBefore = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment WHERE order_id = UNHEX(?)', [$orderId]);

    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2",
        [$orderId, Defaults::LIVE_VERSION]);
    foreach ($items as $item) {
        $payloads[$item['id']] = $item['payload'];
        $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zw-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zw-folie', 'name' => 'ZW Folie'],
            'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
            'options' => [['group' => 'zw_test', 'groupName' => 'ZW Test', 'value' => 'ja', 'valueName' => 'ja']]];
        $payload['ldDeliveryDate'] = '2026-12-22';
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $item['id'], Defaults::LIVE_VERSION]);
        $jobs[] = $id = $jobService->createForLineItem($item['id'], Context::createDefaultContext(), 'ZW Test', 'Test Versandwechsel');
        $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
            WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZW%'", [$id]);
        $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [$id]);
    }
    [$j1, $j2] = $jobs;
    foreach ($jobs as $id) {
        $steps->finish($stepAt($reader->job($id, $admin), 'ZWDR')['id'], 'waiting', null, $admin);
    }
    $g = $groupOf($view($orderId), $j1);
    $gid = $g['id'];
    $r0 = $row($gid);
    $check($g['status'] === 'ready' && in_array('finish', $g['allowedActions'], true) && $g['pickup'] === false && count($g['jobs']) === 2, 'Gruppe ready mit beiden Jobs, Versand (finish)', $g['allowedActions']);
    $check($r0['method'] === $delivery['method'] && $r0['address_key'] === $delivery['address'], 'Gruppe merkt sich Versandart und Lieferadresse beim Anlegen', $r0);

    // 1. Ereignis ohne Änderung → nichts
    $events = [];
    $subscriber->onPickupChanged($pickupEvent($orderId, false));
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['shippingMethodId' => $delivery['method']]));
    $check($row($gid)['revision'] === $r0['revision'] && $logs($j1) === [] && $events === [], 'ohne Änderung: revision gleich, kein Protokoll, keine Ereignisse', $row($gid));
    // Lieferstatus-Wechsel (Vectura) und Shopwares eigenes Speichern: nur stateId bzw. alle Felder unverändert
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['stateId' => Uuid::randomHex()]));
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['stateId' => Uuid::randomHex(), 'shippingMethodId' => $delivery['method'], 'shippingOrderAddressId' => $delivery['address'], 'trackingCodes' => []]));
    $check($row($gid)['revision'] === $r0['revision'] && $logs($j1) === [] && $logs($j2) === [], 'nur Lieferstatus bzw. Speichern ohne Änderung: kein Protokoll, revision gleich', $row($gid));
    // Bestellung ohne Opus-Job: steigt sofort aus, ohne Logeintrag
    $plain = $conn->fetchAssociative('SELECT LOWER(HEX(d.id)) id, LOWER(HEX(d.order_id)) oid, LOWER(HEX(d.shipping_method_id)) method FROM order_delivery d
        WHERE d.version_id = UNHEX(?) AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = d.order_id)
          AND NOT EXISTS (SELECT 1 FROM ld_opus_shipment_group g WHERE g.order_id = d.order_id) AND d.order_id <> UNHEX(?) LIMIT 1', [Defaults::LIVE_VERSION, $orderId]);
    $groupCount = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_shipment_group');
    $subscriber->onDeliveryWritten($deliveryEvent($plain['id'], ['shippingMethodId' => $plain['method']]));
    $subscriber->onPickupChanged($pickupEvent($plain['oid'], true));
    $check($keeper->refreshOrder($plain['oid'], \Lohndruckerei\Opus\Service\Actor::system(), Context::createDefaultContext()) === 0
        && (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_shipment_group') === $groupCount && $logged === [], 'Bestellung ohne Opus-Job: nichts angelegt, nichts geloggt', $logged);
    // Fehler in Opus: wird geloggt, nicht geworfen
    $broken = new ShipmentChangeSubscriber(new class($conn, $groupReader, $reader, $builder) extends ShipmentGroupKeeper {
        public function refreshOrder(string $orderId, \Lohndruckerei\Opus\Service\Actor $actor, Context $context): int { throw new RuntimeException('ZW gestellter Fehler'); }
    }, $conn, $logger);
    $thrown = null;
    try {
        $broken->onDeliveryWritten($deliveryEvent($delivery['id'], ['shippingMethodId' => $delivery['method']]));
        $broken->onPickupChanged($pickupEvent($orderId, false));
        $broken->onPickupChanged(new stdClass());
    } catch (\Throwable $t) {
        $thrown = $t->getMessage();
    }
    $check($thrown === null && count($logged) === 2 && str_contains($logged[0], 'error: LdOpus') && str_contains($logged[0], 'ZW gestellter Fehler'), 'Fehler im Subscriber: nur geloggt (2×), nichts geworfen', [$thrown, $logged]);
    $logged = [];

    // 2. Versand → Abholung (Vectura-Ereignis, Versandart unverändert)
    $setPickup($orderId, true);
    $subscriber->onPickupChanged($pickupEvent($orderId, true));
    $g = $groupOf($view($orderId), $j1);
    $r1 = $row($gid);
    $check($g['id'] === $gid && $r1['status'] === 'ready' && (int) $r1['revision'] === (int) $r0['revision'] + 1 && (int) $r1['pickup'] === 1, 'Abholung: dieselbe Gruppe, revision + 1, pickup gespeichert', $r1);
    $check($g['pickup'] === true && in_array('pickupReady', $g['allowedActions'], true) && !in_array('finish', $g['allowedActions'], true), 'Abholung: pickupReady statt finish', $g['allowedActions']);
    $l1 = $logs($j1); $l2 = $logs($j2);
    $old = json_decode($l1[0]['old_value'] ?? 'null', true); $new = json_decode($l1[0]['new_value'] ?? 'null', true);
    $check(count($l1) === 1 && count($l2) === 1 && $l1[0]['reason'] === 'Abholung statt Versand' && $l1[0]['actor_type'] === 'system' && $l1[0]['actor_name'] === 'Automatik'
        && $l1[0]['station_name'] === 'ZW Versand', 'shipment.regrouped je Job: Automatik, „Abholung statt Versand“, an der Versand-Station', $l1);
    $check($old == ['pickup' => false, 'shippingMethod' => $methodName($delivery['method']), 'groupKey' => $g['groupKey']]
        && $new == ['pickup' => true, 'shippingMethod' => $methodName($delivery['method']), 'groupKey' => $g['groupKey']], 'alt/neu {pickup, shippingMethod, groupKey} (Reihenfolge egal, MySQL-JSON)', [$old, $new]);
    $check($events === [], 'keine Opus-Ereignisse beim Anpassen', count($events));
    $subscriber->onPickupChanged($pickupEvent($orderId, true));
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['shippingMethodId' => $delivery['method']]));
    $check(count($logs($j1)) === 1 && $row($gid)['revision'] === $r1['revision'], 'zweites Ereignis zum selben Wechsel: kein weiterer Eintrag', count($logs($j1)));

    // 3. Versandart geändert und Abholung weg (order_delivery.written); in einer Entwurfsversion zuerst nichts
    $conn->executeStatement('UPDATE order_delivery SET shipping_method_id = UNHEX(?) WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$otherMethod, $delivery['id'], Defaults::LIVE_VERSION]);
    $setPickup($orderId, false);
    $draft = Context::createDefaultContext()->createWithVersionId(Uuid::randomHex());
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['shippingMethodId' => $otherMethod], $draft));
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['trackingCodes' => ['ZW1']]));
    $check($row($gid)['revision'] === $r1['revision'] && count($logs($j1)) === 1, 'Entwurfsversion oder ohne Versandart/Adresse im Payload: nichts', $row($gid));
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['shippingMethodId' => $otherMethod]));
    $g = $groupOf($view($orderId), $j1);
    $r2 = $row($gid);
    $l1 = $logs($j1);
    $reason = sprintf('Versandart geändert: %s → %s', $methodName($delivery['method']), $methodName($otherMethod));
    $check((int) $r2['revision'] === (int) $r1['revision'] + 1 && $r2['method'] === $otherMethod && (int) $r2['pickup'] === 0, 'Versandart: revision + 1, neue Versandart gespeichert', $r2);
    $check($g['pickup'] === false && in_array('finish', $g['allowedActions'], true), 'Versand: wieder finish', $g['allowedActions']);
    $new = json_decode($l1[1]['new_value'] ?? 'null', true);
    $check(count($l1) === 2 && $l1[1]['reason'] === $reason && ($new['shippingMethod'] ?? null) === $methodName($otherMethod) && ($new['pickup'] ?? null) === false,
        'Protokoll: „' . $reason . '“', $l1[1] ?? null);

    // 4. Lieferadresse geändert (Kopie der Adresse als neue order_address)
    $cols = array_column($conn->fetchAllAssociative('SHOW COLUMNS FROM order_address'), 'Field');
    $addressCopy = Uuid::randomHex();
    $select = implode(', ', array_map(fn ($col) => $col === 'id' ? 'UNHEX(:new)' : ($col === 'created_at' ? 'NOW(3)' : "`$col`"), $cols));
    $conn->executeStatement('INSERT INTO order_address (`' . implode('`, `', $cols) . "`) SELECT $select FROM order_address WHERE id = UNHEX(:old) AND version_id = UNHEX(:live)",
        ['new' => $addressCopy, 'old' => $delivery['address'], 'live' => Defaults::LIVE_VERSION]);
    $conn->executeStatement('UPDATE order_delivery SET shipping_order_address_id = UNHEX(?) WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$addressCopy, $delivery['id'], Defaults::LIVE_VERSION]);
    $subscriber->onDeliveryWritten($deliveryEvent($delivery['id'], ['shippingOrderAddressId' => $addressCopy]));
    $r3 = $row($gid);
    $l1 = $logs($j1);
    $check((int) $r3['revision'] === (int) $r2['revision'] + 1 && $r3['address_key'] === $addressCopy && count($l1) === 3 && $l1[2]['reason'] === 'Lieferadresse geändert',
        'Lieferadresse: address_key neu, „Lieferadresse geändert“', [$r3, $l1[2] ?? null]);
    $g = $groupOf($view($orderId), $j1);
    $check(count(array_filter($view($orderId)['groups'], fn ($x) => $x['status'] !== 'done')) === 1 && count($g['jobs']) === 2, 'nichts zusammengelegt oder geteilt: eine offene Gruppe mit beiden Jobs');

    // 5. Fertige Sendung bleibt unberührt
    $actions->finish($gid, ['expectedRevision' => $g['revision']], $admin);
    $rd = $row($gid);
    $setPickup($orderId, true);
    $subscriber->onPickupChanged($pickupEvent($orderId, true));
    $check($rd['status'] === 'done' && $row($gid) === $rd && count($logs($j1)) === 3, 'fertige Sendung: unverändert, kein Protokoll', [$rd, $row($gid)]);
    $check($logged === [], 'kein Logeintrag im regulären Ablauf', $logged);
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment WHERE order_id = UNHEX(?)', [$orderId]) === $vecturaBefore, 'Testschalter: keine Sendung bei Vectura', $vecturaBefore);
} catch (\Throwable $e) {
    $check(false, 'Ausnahme: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $setVectura(true);
    foreach ($deliveryRows as $id => $d) {
        $conn->executeStatement('UPDATE order_delivery SET shipping_method_id = UNHEX(?), shipping_order_address_id = UNHEX(?) WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$d['method'], $d['address'], $id, Defaults::LIVE_VERSION]);
    }
    if ($addressCopy !== null) {
        $conn->executeStatement('DELETE FROM order_address WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$addressCopy, Defaults::LIVE_VERSION]);
    }
    foreach ($orderFields as $id => $fields) {
        $conn->executeStatement('UPDATE `order` SET custom_fields = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$fields === false ? null : $fields, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = 0;
    foreach ($orders as $oid) {
        foreach (array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$oid]), $groupsBefore) as $x) {
            $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$x]);
        }
        $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$oid]), $groupsBefore));
    }
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZW %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZW %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZW %'");
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZW%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZW %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left += (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZW%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZW %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZW %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Regeln unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $check($after[4] === $before[4], 'fremde Sendungsgruppen unverändert');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    foreach ($orderFields as $id => $fields) {
        $restored = $restored && $conn->fetchOne('SELECT custom_fields FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $fields;
    }
    foreach ($deliveryRows as $id => $d) {
        $restored = $restored && $conn->fetchOne('SELECT CONCAT(LOWER(HEX(shipping_method_id)), LOWER(HEX(shipping_order_address_id))) FROM order_delivery WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $d['method'] . $d['address'];
    }
    $check($restored, 'Payloads, Bestellfelder und Lieferung wie vorher');
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
