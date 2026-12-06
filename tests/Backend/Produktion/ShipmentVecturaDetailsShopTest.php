<?php
// Shop-Test „Klartext zu Vecturas Warnungen und Ablehnungen“ (R21-1, Vertrag unverändert): detail aus den Zusatzfeldern
// (quantity_exceeded, tracking_code_invalid, carrier_unknown, duplicate_tracking; Ablehnung line_item_not_found,
// order_not_found, delivery_not_found), Position als Jobnummer und Name, Deutsch/Englisch, Rückfall auf Vecturas Text.
// Vectura ist gestellt: eigener Container mit einem Ersatz für ShipmentService::registerExternal – keine echte Sendung.
// Eigene Prozesse, Stationen, Regel und Jobs (Präfix ZV); räumt alles ab.
//
// Aufruf auf LD-DEV nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   docker cp tests/Backend/Produktion/ShipmentVecturaDetailsShopTest.php shopware:/tmp/opus-details.php && docker exec shopware php /tmp/opus-details.php
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Service\VecturaDetails;
use Psr\Container\ContainerInterface;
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
if (!defined(ShipmentActionService::VECTURA_SERVICE . '::SOURCE_INTERNAL')) {
    echo 'hinweis Vectura ohne SOURCE_INTERNAL – Ende-zu-Ende-Teil wird nicht erreicht' . PHP_EOL;
}

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$ruleService = $c->get(RoutingRuleService::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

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

// gestelltes Vectura: Ersatz für registerExternal, Ergebnis bzw. Ausnahme je Fall
$fake = new class {
    public mixed $next = null;
    public array $calls = [];
    public function registerExternal(array $input, Context $context): array
    {
        $this->calls[] = $input;
        if ($this->next instanceof \Throwable) { throw $this->next; }
        return $this->next;
    }
};
$container = new class($fake) implements ContainerInterface {
    public function __construct(private object $service) {}
    public function get(string $id): mixed { return $this->service; }
    public function has(string $id): bool { return $id === ShipmentActionService::VECTURA_SERVICE; }
};
$vecturaError = fn (string $code, string $message) => new class($code, $message) extends \RuntimeException {
    public function __construct(private string $errorCode, string $message) { parent::__construct($message); }
    public function getErrorCode(): string { return $this->errorCode; }
};
$a = $c->get(ShipmentActionService::class);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $container, $prop($a, 'checklistResolver'));

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position, checklist FROM ld_opus_process WHERE name NOT LIKE 'ZV %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZV%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZV %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id'),
];
$before = $foreign();
$vecturaShipments = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment');

$st = []; $pr = []; $jobs = []; $payloads = []; $parkedShipping = null; $orders = [];
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');

try {
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zv_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['druck' => 'ZV Druck', 'pack' => 'ZV Versand'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9800 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZV Druck', 'shortName' => 'ZVDR', 'position' => 9810, 'processId' => $pr['druck']], $admin)['id'];
    $st['pack'] = $stations->create(['name' => 'ZV Versand', 'shortName' => 'ZVVS', 'position' => 9820, 'processId' => $pr['pack'], 'shipping' => true], $admin)['id'];
    $ruleService->create(['name' => 'ZV Vectura-Texte', 'description' => 'Test R21-1', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zv_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['pack']]]], $admin);

    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if ($orders === []) {
        throw new RuntimeException('keine Bestellung mit zwei Positionen ohne Job im Shop');
    }
    $orderId = $orders[0];
    $orderNumber = (string) $conn->fetchOne('SELECT order_number FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orderId, Defaults::LIVE_VERSION]);
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, label, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2",
        [$orderId, Defaults::LIVE_VERSION]);
    // Position ohne Job (Name aus der Bestellung), aus einer beliebigen Bestellung
    $third = $conn->fetchAssociative("SELECT LOWER(HEX(oli.id)) id, oli.label FROM order_line_item oli WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND oli.label <> ''
        AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) AND oli.order_id <> UNHEX(?) LIMIT 1", [Defaults::LIVE_VERSION, $orderId]);
    foreach ($items as $item) {
        $payloads[$item['id']] = $item['payload'];
        $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zv-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zv-folie', 'name' => 'ZV Folie'],
            'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
            'options' => [['group' => 'zv_test', 'groupName' => 'ZV Test', 'value' => 'ja', 'valueName' => 'ja']]];
        $payload['ldDeliveryDate'] = '2026-12-22';
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $item['id'], Defaults::LIVE_VERSION]);
        $jobs[] = $id = $jobService->createForLineItem($item['id'], Context::createDefaultContext(), 'ZV Test', 'Test Vectura-Texte');
        $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
            WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZV%'", [$id]);
        $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [$id]);
    }
    [$j1, $j2] = $jobs;
    foreach ($jobs as $id) {
        $steps->finish($stepAt($reader->job($id, $admin), 'ZVDR')['id'], 'waiting', null, $admin);
    }
    $job1 = $conn->fetchAssociative('SELECT job_number, label FROM ld_opus_job WHERE id = UNHEX(?)', [$j1]);
    $job2 = $conn->fetchAssociative('SELECT job_number, label FROM ld_opus_job WHERE id = UNHEX(?)', [$j2]);
    $gid = $conn->fetchOne('SELECT LOWER(HEX(shipment_group_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$j1]);
    $group = $groupReader->group($gid);
    $check($group !== null && $group['status'] === 'ready', 'Gruppe ready', $group['status'] ?? null);
    $pos1 = $job1['job_number'] . ' „' . $job1['label'] . '“';
    $pos2 = $job2['job_number'] . ' „' . $job2['label'] . '“';
    $li1 = $items[0]['id']; $li2 = $items[1]['id'];

    // 1. Warnungen, Deutsch
    $de = new VecturaDetails($conn, $group, true);
    $en = new VecturaDetails($conn, $group, false);
    $w = $de->warning(['code' => 'quantity_exceeded', 'orderLineItemId' => strtoupper($li1), 'ordered' => 500, 'reported' => 600]);
    $check($w === ['code' => 'quantity_exceeded', 'detail' => "Position $pos1: bestellt 500, gemeldet 600"], 'quantity_exceeded: Position mit Jobnummer und Name', $w);
    $w = $de->warning(['code' => 'tracking_code_invalid', 'trackingCode' => 'ZV??1']);
    $check($w['detail'] === 'Sendungsnummer „ZV??1“ ist ungültig und wurde übersprungen', 'tracking_code_invalid', $w);
    $w = $de->warning(['code' => 'carrier_unknown', 'trackingCode' => 'ZX123']);
    $check($w['detail'] === 'Zu Sendungsnummer „ZX123“ wurde kein Versanddienstleister erkannt; sie steht ohne Verfolgungslink an der Sendung', 'carrier_unknown', $w);
    $w = $de->warning(['code' => 'duplicate_tracking', 'shipmentId' => str_repeat('a', 32), 'externalId' => 'ordo:4711', 'trackingCodes' => ['ZX123'], 'addedLineItems' => []]);
    $check($w['detail'] === 'Nummer ZX123 ist schon an einer anderen Sendung, keine neue Sendung', 'duplicate_tracking fremd, eine Nummer', $w);
    $w = $de->warning(['code' => 'duplicate_tracking', 'shipmentId' => str_repeat('a', 32), 'externalId' => 'opus:' . $gid, 'trackingCodes' => ['ZX1', 'ZX2'],
        'addedLineItems' => [['orderLineItemId' => $li2, 'quantity' => 50], ['orderLineItemId' => $third['id'], 'quantity' => 5]]]);
    $check($w['detail'] === "Nummern ZX1, ZX2 sind schon an dieser Sendung gemeldet, keine neue Sendung; ergänzt: $pos2 +50, „{$third['label']}“ +5",
        'duplicate_tracking eigene Gruppe, mehrere Nummern, ergänzte Positionen (auch ohne Job)', $w);
    $w = $de->warning(['code' => 'quantity_exceeded', 'detail' => 'Vectura-Text']);
    $check($w['detail'] === 'Vectura-Text', 'fehlende Felder: Vecturas Text bleibt', $w);
    $w = $de->warning(['code' => 'zv_neu', 'message' => 'neuer Hinweis']);
    $check($w === ['code' => 'zv_neu', 'detail' => 'neuer Hinweis'], 'unbekannter Code: message', $w);
    $check($de->warning('nur Text') === ['code' => 'warning', 'detail' => 'nur Text'] && $de->warning(['code' => 'zv_leer'])['detail'] === 'zv_leer', 'Text-Warnung und leerer Text');

    // 2. Warnungen, Englisch
    $w = $en->warning(['code' => 'quantity_exceeded', 'orderLineItemId' => $li1, 'ordered' => 500, 'reported' => 600]);
    $check($w['detail'] === 'Item ' . $job1['job_number'] . ' “' . $job1['label'] . '”: ordered 500, reported 600', 'englisch: quantity_exceeded', $w);
    $w = $en->warning(['code' => 'duplicate_tracking', 'externalId' => null, 'trackingCodes' => ['ZX123'], 'addedLineItems' => []]);
    $check($w['detail'] === 'Number ZX123 already belongs to another shipment, no new shipment', 'englisch: duplicate_tracking', $w);

    // 3. Ablehnungen
    $e = $de->error('line_item_not_found', sprintf('Position %s gehört nicht zur Bestellung.', $li2));
    $check($e === ['code' => 'line_item_not_found', 'detail' => "Position $pos2 gehört nicht (mehr) zur Bestellung $orderNumber"], 'line_item_not_found: Position und Bestellnummer', $e);
    $check($de->error('order_not_found', 'Bestellung x nicht gefunden.')['detail'] === "Bestellung $orderNumber nicht gefunden"
        && $de->error('delivery_not_found', 'x')['detail'] === "Bestellung $orderNumber hat keine Lieferung"
        && $en->error('delivery_not_found', 'x')['detail'] === "Order $orderNumber has no delivery", 'order_not_found, delivery_not_found (de/en)');
    $check($de->error('invalid_input', 'externalId fehlt.') === ['code' => 'invalid_input', 'detail' => 'externalId fehlt.'] && $de->error('', '')['code'] === 'unknown',
        'invalid_input: Vecturas Text; ohne Code unknown');

    // 4. Ende zu Ende über „Versand fertig“ mit gestelltem Vectura
    if ($actions->vecturaAvailable()) {
        $fake->next = $vecturaError('line_item_not_found', sprintf('Position %s gehört nicht zur Bestellung.', $li1));
        $err = null;
        try { $actions->finish($gid, ['expectedRevision' => $group['revision'], 'trackingCodes' => ['ZX123']], $admin); } catch (OpusException $x) { $err = ['code' => $x->getErrorCode(), 'status' => $x->getStatusCode(), 'meta' => $x->getMeta(), 'detail' => $x->getMessage()]; }
        $check(($err['code'] ?? null) === 'OPUS__SHIPMENT_REPORT_FAILED' && $err['status'] === 422
            && ($err['meta']['vecturaErrors'] ?? null) === [['code' => 'line_item_not_found', 'detail' => "Position $pos1 gehört nicht (mehr) zur Bestellung $orderNumber"]],
            'Ablehnung: 422 mit vecturaErrors im Klartext', $err);
        $check(str_contains($err['detail'] ?? '', "Position $pos1 gehört nicht (mehr) zur Bestellung $orderNumber."), 'Meldung der Ablehnung enthält den Klartext', $err['detail'] ?? null);
        $check($groupReader->group($gid)['status'] === 'ready', 'nach Ablehnung: Gruppe unverändert ready');

        $fake->next = ['shipmentId' => null, 'created' => true, 'warnings' => [
            ['code' => 'quantity_exceeded', 'orderLineItemId' => $li1, 'ordered' => 500, 'reported' => 600],
            ['code' => 'carrier_unknown', 'trackingCode' => 'ZX123'],
        ]];
        $view = $actions->finish($gid, ['expectedRevision' => $group['revision'], 'trackingCodes' => ['ZX123']], $admin);
        $check(($view['warnings'] ?? null) === [
            ['code' => 'quantity_exceeded', 'detail' => "Position $pos1: bestellt 500, gemeldet 600"],
            ['code' => 'carrier_unknown', 'detail' => 'Zu Sendungsnummer „ZX123“ wurde kein Versanddienstleister erkannt; sie steht ohne Verfolgungslink an der Sendung'],
        ], 'Versand fertig: warnings im Klartext', $view['warnings'] ?? null);
        $check(count($fake->calls) === 2 && $groupReader->group($gid)['status'] === 'done', 'gestelltes Vectura zweimal gerufen, Gruppe fertig', count($fake->calls));
    }
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment') === $vecturaShipments, 'keine Sendung bei Vectura angelegt');
} catch (\Throwable $e) {
    $check(false, 'Ausnahme: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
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
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZV %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZV %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZV %'");
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZV%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZV %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left += (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZV%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZV %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZV %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Regeln unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $check($after[4] === $before[4], 'fremde Sendungsgruppen unverändert');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher');
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
