<?php
// Shop-Test „Nummernschema und Reklamation“ (Vertrag 0.14): Migration, Jobnummer „Best.-Nr. - Pos.“, normaler Job nach
// Abbruch mit derselben Nummer, „Ersatz produzieren“ (ND, ND2, eigene Art, 409/422), REKLA aus Ordo (reference, Zähler,
// idempotent, supplier, data_missing und Selbstfreigabe bei proba.artwork.released), Rücknahme (abbrechen bzw. Warnung),
// Suche nach Grundnummer, Stand je Position ohne Ersatz-Jobs, eigene Sendungsgruppe und complaintId/complaintNumber an
// Vectura, Felder in den Ereignissen, Einstellung „Job-Arten“.
// Ordo, Proba und Vectura sind gestellt (Ereignisse direkt an die Dienste, eigener Dispatcher, Ersatz für
// registerExternal) – keine echte Sendung, keine Ereignisse an andere Plugins.
// Eigene Prozesse, Stationen, Regel, Job-Art und Jobs (Präfix ZN); räumt alles ab.
//
// Aufruf auf LD-DEV nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   docker cp tests/Backend/Produktion/NumberSchemeShopTest.php shopware:/tmp/opus-numbers.php && docker exec shopware php /tmp/opus-numbers.php
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\ArtworkExchangeService;
use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Lohndruckerei\Opus\Service\JobKindService;
use Lohndruckerei\Opus\Service\JobNumber;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ReplacementService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\OrdoComplaintSubscriber;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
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
$error = function (callable $fn): ?array {
    try { $fn(); } catch (OpusException $x) { return ['code' => $x->getErrorCode(), 'status' => $x->getStatusCode(), 'meta' => $x->getMeta(), 'detail' => $x->getMessage()]; }
    return null;
};

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$ruleService = $c->get(RoutingRuleService::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$kinds = $c->get(JobKindService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$logger = new class extends AbstractLogger {
    public array $logs = [];
    public function log($level, \Stringable|string $message, array $context = []): void { $this->logs[] = [$level, (string) $message]; }
};
$builder = new StepEventBuilder($groupReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, $dispatcher, $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class), $keeper);
$replacements = new ReplacementService($jobService, $steps, $reader, $kinds, $prop($originalJobs, 'actorResolver'), $conn, $c->get(SystemConfigService::class), $logger);
$subscriber = new OrdoComplaintSubscriber($replacements, $logger);
$handover = new ArtworkHandoverService($jobService, $steps, $c->get('ld_opus_job_file.repository'), $c->get('ld_opus_log.repository'), $conn, $c->get(ArtworkExchangeService::class));
$status = $c->get(JobStatusProvider::class);

// gestelltes Vectura
$fake = new class {
    public array $calls = [];
    public function registerExternal(array $input, Context $context): array { $this->calls[] = $input; return ['shipmentId' => null, 'created' => true, 'warnings' => []]; }
};
$container = new class($fake) implements ContainerInterface {
    public function __construct(private object $service) {}
    public function get(string $id): mixed { return $this->service; }
    public function has(string $id): bool { return $id === ShipmentActionService::VECTURA_SERVICE; }
};
$a = $c->get(ShipmentActionService::class);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $container, $prop($a, 'checklistResolver'));
// gestellte Ordo-Ereignisse (nur getValues/getContext wie Ordos Klassen)
$ordoEvent = fn (array $values) => new class($values) {
    public function __construct(private array $values) {}
    public function getValues(): array { return ['replacement' => $this->values]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position, checklist FROM ld_opus_process WHERE name NOT LIKE 'ZN %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZN%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZN %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id'),
    $conn->fetchAllAssociative('SELECT code, name, color, active FROM ld_opus_job_kind ORDER BY code'),
];
$before = $foreign();
$vecturaShipments = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment');

$st = []; $pr = []; $payloads = []; $parkedShipping = null; $orders = []; $lineItems = [];
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
$jobRow = fn (string $id) => $conn->fetchAssociative('SELECT job_number, base_number, kind, counter, version, status, express, quantity, LOWER(HEX(complaint_id)) complaint_id, replacement, LOWER(HEX(shipment_group_id)) group_id FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
$logOf = fn (string $id, string $action) => $conn->fetchAssociative('SELECT new_value, reason, actor_type, actor_name FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at DESC LIMIT 1', [$id, $action]);
$eventsOf = function (string $jobId, ?string $name = null) use (&$events): array {
    return array_values(array_filter($events, fn (OpusStepEvent $e) => $e->getJobId() === $jobId && ($name === null || $e->getName() === $name)));
};
$doneOthers = function (string $id) use ($conn) {
    $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
        WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZN%' AND s.status IN ('waiting', 'blocked')", [$id]);
    $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [$id]);
};

try {
    // 0. Migration
    $cols = array_column($conn->fetchAllAssociative('SHOW COLUMNS FROM ld_opus_job'), 'Field');
    $check(array_diff(['base_number', 'kind', 'counter', 'version', 'complaint_id', 'replacement', 'active_job_number'], $cols) === [], 'Migration: neue Spalten an ld_opus_job');
    $idx = array_unique(array_column($conn->fetchAllAssociative('SHOW INDEX FROM ld_opus_job'), 'Key_name'));
    $check(in_array('uniq.ld_opus_job.active_job_number', $idx, true) && in_array('uniq.ld_opus_job.complaint_line_item', $idx, true)
        && in_array('idx.ld_opus_job.job_number', $idx, true) && !in_array('uniq.ld_opus_job.job_number', $idx, true), 'Migration: Indizes (aktive Nummer eindeutig, Reklamation je Position)', $idx);
    $check($conn->fetchFirstColumn("SELECT code FROM ld_opus_job_kind WHERE `system` = 1 ORDER BY code") === ['ND', 'REKLA'], 'Migration: ND und REKLA vorbelegt');
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE base_number IS NULL') === 0, 'Migration: alle Jobs mit Grundnummer');

    // 1. JobNumber
    $check(JobNumber::format('ND', 2, '270001 - 1') === 'ND2_270001 - 1' && JobNumber::format('ND', null, '270001 - 1') === 'ND_270001 - 1' && JobNumber::format(null, null, '270001 - 1') === '270001 - 1', 'JobNumber::format');
    $check(JobNumber::parse('REKLA2_270001 - 1') === ['kind' => 'REKLA', 'counter' => 2, 'base' => '270001 - 1'] && JobNumber::parse('270001 - 1') === ['kind' => null, 'counter' => null, 'base' => '270001 - 1']
        && JobNumber::parse('REKLA_270001-1') === null, 'JobNumber::parse');
    $sb = array_map([JobNumber::class, 'searchBase'], ['270001 - 1', '270001-1', 'REKLA2_270001 - 1-3_a', 'ND_270001 - 12', '10061-1-2', '270001']);
    $check($sb === [['orderNumber' => '270001', 'position' => 1], ['orderNumber' => '270001', 'position' => 1], ['orderNumber' => '270001', 'position' => 1],
        ['orderNumber' => '270001', 'position' => 12], ['orderNumber' => '10061', 'position' => 1], null], 'JobNumber::searchBase (Präfix, Leerzeichen, Version, Datei)', $sb);

    // Einrichtung
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zn_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    $hadDataCheck = $conn->fetchOne("SELECT 1 FROM ld_opus_station WHERE code = 'data_check'") !== false;
    foreach (['pruef' => 'ZN Prüfung', 'druck' => 'ZN Druck', 'pack' => 'ZN Versand'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9800 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    if (!$hadDataCheck) {
        $st['pruef'] = $stations->create(['name' => 'ZN Prüfung', 'shortName' => 'ZNDP', 'position' => 9805, 'processId' => $pr['pruef'], 'dataCheck' => true], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZN Druck', 'shortName' => 'ZNDR', 'position' => 9810, 'processId' => $pr['druck']], $admin)['id'];
    $st['pack'] = $stations->create(['name' => 'ZN Versand', 'shortName' => 'ZNVS', 'position' => 9820, 'processId' => $pr['pack'], 'shipping' => true], $admin)['id'];
    $ruleService->create(['name' => 'ZN Nummernschema', 'description' => 'Test 0.14', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zn_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['pruef']], ['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['pack']]]], $admin);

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
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, label, payload, position FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2",
        [$orderId, Defaults::LIVE_VERSION]);
    foreach ($items as $item) {
        $payloads[$item['id']] = $item['payload'];
        $lineItems[] = $item['id'];
        $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zn-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zn-folie', 'name' => 'ZN Folie'],
            'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
            'options' => [['group' => 'zn_test', 'groupName' => 'ZN Test', 'value' => 'ja', 'valueName' => 'ja']]];
        $payload['ldDeliveryDate'] = '2026-12-22';
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $item['id'], Defaults::LIVE_VERSION]);
    }
    [$li1, $li2] = $lineItems;
    $base1 = $orderNumber . ' - ' . max(1, (int) $items[0]['position']);
    $base2 = $orderNumber . ' - ' . max(1, (int) $items[1]['position']);

    // 2. normaler Job: neue Nummer, Felder, Ereignis
    $j1 = $jobService->createForLineItem($li1, Context::createDefaultContext(), 'Ordo', 'Test 0.14');
    $r = $jobRow($j1);
    $check($r['job_number'] === $base1 && $r['base_number'] === $base1 && $r['kind'] === null && $r['counter'] === null, 'normaler Job: „Best.-Nr. - Pos.“', $r);
    $ev = $eventsOf($j1, 'opus.job.created')[0]->getValues()['opus'] ?? [];
    $check(($ev['baseNumber'] ?? null) === $base1 && array_key_exists('kind', $ev) && $ev['kind'] === null && array_key_exists('complaintId', $ev) && array_key_exists('version', $ev),
        'opus.job.created trägt baseNumber, kind, counter, complaintId, version', $ev);
    $brief = $reader->brief($reader->load($j1, $admin), $admin);
    $check($brief['baseNumber'] === $base1 && $brief['kind'] === null && $brief['counter'] === null && $brief['complaintId'] === null, 'jobBrief mit den neuen Feldern');
    $job = $reader->job($j1, $admin);
    $check($job['replacement'] === null && $job['version'] === null && in_array('replacement', $job['allowedActions'], true), 'Akte: replacement null, version null, Aktion replacement');
    $check($jobService->createForLineItem($li1, Context::createDefaultContext(), 'Proba') === $j1, 'normaler Job idempotent');

    // 3. Proba gibt Daten frei → Dateien und Datenversion
    $artwork = fn (string $li, int $v, string $file) => ['target' => 'opus', 'lineItemId' => $li, 'artworkId' => Uuid::randomHex(), 'versionId' => Uuid::randomHex(),
        'versionNumber' => $v, 'version' => $v, 'files' => [['name' => $file, 'kind' => 'artwork', 'pageCount' => 1]]];
    $handover->released($artwork($li1, 2, 'zn-a-v2.pdf'), Context::createDefaultContext());
    $r = $jobRow($j1);
    $check((int) $r['version'] === 2 && (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_file WHERE job_id = UNHEX(?) AND superseded_at IS NULL', [$j1]) === 1, 'Freigabe: Datei und version 2 am Job', $r);
    $dp = $reader->job($j1, $admin)['steps'];
    $dpStep = array_values(array_filter($dp, fn ($s) => ($s['station']['id'] ?? null) !== null && $conn->fetchOne("SELECT code FROM ld_opus_station WHERE id = UNHEX(?)", [$s['station']['id']]) === 'data_check'))[0] ?? null;
    $check($dpStep !== null && $dpStep['status'] === 'done', 'normaler Job: Datenprüfung durch Proba erledigt');

    // 4. Ersatz produzieren (ND)
    $rev = $reader->job($j1, $admin)['revision'];
    $err = $error(fn () => $replacements->manual($j1, ['reason' => 'x', 'quantity' => 0, 'kind' => 'REKLA'], $admin));
    $paths = array_column($err['meta']['errors'] ?? [], 'path');
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $err['status'] === 422 && $paths === ['reason', 'quantity', 'kind'], '422: Grund, Menge, REKLA nicht wählbar', $err);
    $err = $error(fn () => $replacements->manual($j1, ['reason' => 'Fehldruck', 'quantity' => 5, 'expectedRevision' => $rev + 5], $admin));
    $check(($err['code'] ?? null) === 'OPUS__JOB_CHANGED' && $err['status'] === 409, '409 bei veralteter Revision', $err['code'] ?? null);
    $nd = $replacements->manual($j1, ['reason' => 'Fehldruck nach Abschluss bemerkt', 'quantity' => 10, 'kind' => null, 'dueDate' => '2026-12-28', 'express' => null, 'expectedRevision' => $rev], $admin);
    $nd1 = $nd['id'];
    $r = $jobRow($nd1);
    $check($nd['jobNumber'] === 'ND_' . $base1 && $nd['kind'] === 'ND' && $nd['counter'] === null && $nd['baseNumber'] === $base1 && $r['quantity'] == 10, 'ND_: Nummer, Art, Menge', $nd['jobNumber']);
    $check(($nd['replacement']['source'] ?? null) === 'manual' && $nd['replacement']['originalJob']['jobId'] === $j1 && $nd['replacement']['quantity'] === 10
        && $nd['replacement']['summary'] === 'Ersatz für ' . $base1 . ': Fehldruck nach Abschluss bemerkt, 10 Stück' && $nd['replacement']['complaint'] === null && $nd['replacement']['cancelRequested'] === null,
        'replacement: source, originalJob, summary', $nd['replacement'] ?? null);
    $check($nd['dueDate'] === '2026-12-28' && $nd['version'] === 2, 'ND: Termin aus der Anfrage, Datenversion übernommen', [$nd['dueDate'], $nd['version']]);
    $check($stepAt($nd, 'ZNDP') === null && $stepAt($nd, 'ZNDR') !== null && array_filter($nd['steps'], fn ($s) => $s['status'] === 'blocked') === [], 'ND: ohne Datenprüfung, nicht angehalten');
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_file WHERE job_id = UNHEX(?) AND superseded_at IS NULL', [$nd1]) === 1, 'ND: Druckdaten übernommen');
    $l = $logOf($j1, 'job.replacement_created');
    $check($l !== false && json_decode($l['new_value'], true)['jobNumber'] === 'ND_' . $base1 && $l['reason'] === 'Fehldruck nach Abschluss bemerkt', 'Protokoll job.replacement_created am ursprünglichen Job', $l);
    $l = $logOf($nd1, 'job.created');
    $check($l !== false && json_decode($l['new_value'], true)['kind'] === 'ND' && str_starts_with((string) $l['reason'], 'Fehldruck'), 'Protokoll job.created mit kind und Grund', $l);
    $ev = $eventsOf($nd1, 'opus.job.created')[0]->getValues()['opus'] ?? [];
    $check(($ev['kind'] ?? null) === 'ND' && $ev['jobNumber'] === 'ND_' . $base1 && $ev['version'] === 2, 'opus.job.created mit kind ND', $ev);
    $nd2 = $replacements->manual($j1, ['reason' => 'Nochmal Fehldruck', 'quantity' => 4], $admin)['id'];
    $check($jobRow($nd2)['job_number'] === 'ND2_' . $base1 && (int) $jobRow($nd2)['counter'] === 2, 'zweiter Ersatz: ND2_ mit counter 2');
    $steps->cancelJob($nd2, 'position_cancelled', 'Test', \Lohndruckerei\Opus\Service\Actor::system(), null, Context::createDefaultContext());
    $err = $error(fn () => $replacements->manual($nd2, ['reason' => 'Fehldruck', 'quantity' => 4], $admin));
    $check(($err['code'] ?? null) === 'OPUS__REPLACEMENT_NOT_ALLOWED' && $err['status'] === 409 && ($err['meta']['jobId'] ?? null) === $nd2, '409 REPLACEMENT_NOT_ALLOWED am abgebrochenen Job', $err);
    $check(!in_array('replacement', $reader->job($nd2, $admin)['allowedActions'], true), 'abgebrochener Job ohne Aktion replacement');
    $nd3 = $replacements->manual($nd1, ['reason' => 'Dritter Versuch', 'quantity' => 3], $admin)['id'];
    $check($jobRow($nd3)['job_number'] === 'ND3_' . $base1, 'abgebrochene zählen mit: ND3_', $jobRow($nd3)['job_number']);

    // 5. eigene Art
    $err = $error(fn () => $kinds->create(['code' => 'zn', 'name' => ['de-DE' => ''], 'color' => 'blau'], $admin));
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && array_column($err['meta']['errors'], 'path') === ['code', 'name.de-DE', 'color'], 'Job-Art: 422 Kürzel, Name, Farbe', $err);
    $kind = $kinds->create(['code' => 'ZNMUS', 'name' => ['de-DE' => 'ZN Muster', 'en-GB' => 'ZN Sample'], 'color' => '#2563EB'], $admin);
    $check($kind === ['code' => 'ZNMUS', 'name' => ['de-DE' => 'ZN Muster', 'en-GB' => 'ZN Sample'], 'label' => 'ZN Muster', 'color' => '#2563eb', 'system' => false, 'active' => true, 'jobCount' => 0], 'Job-Art angelegt', $kind);
    $check(($error(fn () => $kinds->create(['code' => 'ZNMUS', 'name' => ['de-DE' => 'x'], 'color' => '#000000'], $admin))['code'] ?? null) === 'OPUS__VALIDATION_FAILED', 'Kürzel doppelt → 422');
    $mus = $replacements->manual($j1, ['reason' => 'Muster für Kunden', 'quantity' => 2, 'kind' => 'ZNMUS', 'express' => true], $admin);
    $check($mus['jobNumber'] === 'ZNMUS_' . $base1 && $mus['express'] === true, 'eigene Art: ZNMUS_, Express aus der Anfrage', [$mus['jobNumber'], $mus['express']]);
    $err = $error(fn () => $kinds->delete('ZNMUS', $admin));
    $check(($err['code'] ?? null) === 'OPUS__JOB_KIND_IN_USE' && $err['meta'] === ['code' => 'ZNMUS', 'jobCount' => 1], 'Art mit Jobs löschen → 409', $err);
    $err = $error(fn () => $kinds->delete('ND', $admin));
    $check(($err['code'] ?? null) === 'OPUS__JOB_KIND_IN_USE' && $err['status'] === 409, 'ND löschen → 409');
    $check(($error(fn () => $kinds->update('REKLA', ['active' => false], $admin))['code'] ?? null) === 'OPUS__VALIDATION_FAILED', 'REKLA deaktivieren → 422');
    $check(($error(fn () => $kinds->update('ZNMUS', ['code' => 'ZNX'], $admin))['meta']['errors'][0]['path'] ?? null) === 'code', 'Kürzel nicht änderbar → 422');
    $upd = $kinds->update('ZNMUS', ['active' => false, 'color' => '#111111'], $admin);
    $check($upd['active'] === false && $upd['color'] === '#111111' && $upd['jobCount'] === 1, 'Art deaktiviert, Farbe geändert');
    $check(($error(fn () => $replacements->manual($j1, ['reason' => 'Muster', 'quantity' => 1, 'kind' => 'ZNMUS'], $admin))['meta']['errors'][0]['path'] ?? null) === 'kind', 'inaktive Art nicht wählbar');
    $check(($error(fn () => $kinds->update('ZNXX', ['active' => true], $admin))['code'] ?? null) === 'OPUS__JOB_KIND_NOT_FOUND', 'unbekannte Art → 404');
    $list = $kinds->list($admin);
    $codes = array_column($list['items'], 'code');
    $check(array_slice($codes, 0, 2) === ['ND', 'REKLA'] && in_array('ZNMUS', $codes, true) && $list['pattern'] === '^([A-Z]{2,6})([2-9]|[1-9][0-9]+)?_'
        && $list['items'][0]['jobCount'] >= 3, 'Liste: ND, REKLA zuerst, Muster, Zahl der Jobs', $list['items'][0]);
    $cl = $conn->fetchFirstColumn('SELECT action FROM ld_opus_change_log WHERE subject_type = ? AND subject_id = UNHEX(?) ORDER BY created_at', ['job_kind', JobKindService::subjectId('ZNMUS')]);
    $check($cl === ['created', 'updated'], 'Änderungsprotokoll der Art', $cl);

    // 6. normaler Job nach Abbruch: dieselbe Nummer; Ersatz-Jobs bleiben
    $steps->cancelForLineItem($li1, 'target_changed', 'Test Umleitung', \Lohndruckerei\Opus\Service\Actor::system(), null, Context::createDefaultContext());
    $check($jobRow($j1)['status'] === 'cancelled' && $jobRow($nd1)['status'] !== 'cancelled', 'Abbruch der Position trifft nur den normalen Job');
    $j1b = $jobService->createForLineItem($li1, Context::createDefaultContext(), 'Ordo', 'zurück nach intern');
    $check($j1b !== $j1 && $jobRow($j1b)['job_number'] === $base1 && $jobRow($j1b)['kind'] === null, 'zweiter normaler Job: wieder „' . $base1 . '“ (nicht ND)', $jobRow($j1b));

    // 7. Suche
    $ids = fn (string $term) => array_column($reader->search($term, $admin)['items'], 'id');
    $pos = $ids(str_replace(' - ', '-', $base1));
    $check(count(array_intersect([$j1, $j1b, $nd1, $nd2, $nd3, $mus['id']], $pos)) === 6, 'Suche „270001-1“ findet alle Jobs der Position', count($pos));
    $check(($ids('ND2_' . $base1)[0] ?? null) === $nd2 && count($ids('ND2_' . $base1)) >= 6, 'Suche nach Jobnummer: genau passende zuerst, dazu die Position');
    $check(in_array($nd3, $ids('REKLA2_' . $base1 . '-3_a'), true), 'Suche übergeht Präfix, Version und Datei');
    $check(in_array($nd1, $ids($orderNumber), true), 'Bestellnummer allein findet weiter alle Jobs');

    // 8. Stand je Position: Ersatz-Jobs zählen nicht
    $s = $status->forLineItems([$li1], Context::createDefaultContext())[$li1] ?? null;
    $check(($s['jobId'] ?? null) === $j1b && $s['kind'] === null && $s['baseNumber'] === $base1 && array_key_exists('version', $s), 'JobStatusProvider: normaler Job, ohne Ersatz-Jobs', $s['jobNumber'] ?? null);

    // 9. REKLA aus Ordo (Position 2: normaler Job ohne freigegebene Daten)
    $j2 = $jobService->createForLineItem($li2, Context::createDefaultContext(), 'Ordo', 'Test 0.14');
    $complaint = Uuid::randomHex();
    $values = ['complaintId' => $complaint, 'complaintNumber' => 'REKLA_' . $base1, 'orderId' => $orderId, 'orderLineItemId' => $li2, 'positionNumber' => (int) $items[1]['position'],
        'baseNumber' => $base2, 'reference' => 'REKLA_' . $base2, 'counter' => 1, 'quantity' => 20, 'reason' => 'Druckfehler: Farbe verschoben', 'problemType' => 'print_error',
        'target' => 'internal', 'dueDate' => '2026-12-27', 'requestedAt' => '2026-12-08T09:15:00+01:00', 'eventId' => Uuid::randomHex()];
    $subscriber->onRequested($ordoEvent(['target' => 'supplier'] + $values));
    $check($conn->fetchOne('SELECT 1 FROM ld_opus_job WHERE complaint_id = UNHEX(?)', [$complaint]) === false, 'target supplier: kein Job');
    $subscriber->onRequested($ordoEvent($values));
    $rk = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE complaint_id = UNHEX(?)', [$complaint]);
    $r = $rk ? $jobRow($rk) : [];
    $check($rk && $r['job_number'] === 'REKLA_' . $base2 && $r['kind'] === 'REKLA' && $r['counter'] === null && (int) $r['quantity'] === 20 && (bool) $r['express'], 'REKLA: Nummer = reference, Menge, Eilauftrag', $r);
    $rj = $rk ? $reader->job($rk, $admin) : [];
    $check(($rj['complaintId'] ?? null) === $complaint && $rj['dueDate'] === '2026-12-27' && $rj['replacement']['source'] === 'complaint'
        && $rj['replacement']['complaint'] === ['complaintId' => $complaint, 'complaintNumber' => 'REKLA_' . $base1, 'problemType' => 'print_error']
        && $rj['replacement']['requestedBy'] == ['type' => 'integration', 'name' => 'Ordo', 'userId' => null] && $rj['replacement']['originalJob']['jobId'] === $j2,
        'REKLA: Akte mit complaint (Ordos Nummer), Akteur Ordo, originalJob', $rj['replacement'] ?? null);
    $first = $rj['steps'][0] ?? [];
    $check($first['status'] === 'blocked' && ($first['blockReason'] ?? null) === 'Keine freigegebenen Druckdaten', 'ohne freigegebene Daten: erster Schritt angehalten', $first['blockReason'] ?? null);
    $bl = $eventsOf($rk, 'opus.step.blocked')[0]->getValues()['opus'] ?? [];
    $check(($bl['blockReasonCode'] ?? null) === 'data_missing' && $bl['customerActionRequired'] === false && $bl['kind'] === 'REKLA' && $bl['complaintId'] === $complaint,
        'opus.step.blocked data_missing, customerActionRequired false, kind und complaintId', $bl);
    $cr = $eventsOf($rk, 'opus.job.created')[0]->getValues()['opus'] ?? [];
    $check(($cr['kind'] ?? null) === 'REKLA' && $cr['complaintId'] === $complaint && $cr['baseNumber'] === $base2, 'opus.job.created REKLA mit complaintId');
    $count = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$li2]);
    $subscriber->onRequested($ordoEvent($values));
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$li2]) === $count, 'doppelte Zustellung legt nichts an');
    $s2 = $status->forLineItems([$li2], Context::createDefaultContext())[$li2] ?? null;
    $check(($s2['jobId'] ?? null) === $j2, 'Stand der Position bleibt der normale Job');

    // zweite Reklamation mit unpassender reference → eigene Nummer, Hinweis im Log
    $complaint2 = Uuid::randomHex();
    $logger->logs = [];
    $rk2 = $replacements->complaintRequested(['complaintId' => $complaint2, 'reference' => 'REKLA_999 - 9', 'baseNumber' => '999 - 9', 'eventId' => Uuid::randomHex()] + $values, Context::createDefaultContext());
    $check($jobRow($rk2)['job_number'] === 'REKLA2_' . $base2 && (int) $jobRow($rk2)['counter'] === 2, 'unpassende reference: Opus zählt selbst (REKLA2_)', $jobRow($rk2)['job_number']);
    $check(count(array_filter($logger->logs, fn ($l) => str_contains($l[1], 'REKLA_999 - 9'))) === 1 && count(array_filter($logger->logs, fn ($l) => str_contains($l[1], 'Grundnummer'))) === 1, 'Hinweise im Shopware-Log (Nummer, Grundnummer)', $logger->logs);

    // 10. Proba gibt Daten der Position frei → REKLA übernimmt und läuft weiter
    $handover->released($artwork($li2, 3, 'zn-b-v3.pdf'), Context::createDefaultContext());
    $rj = $reader->job($rk, $admin);
    $check($rj['steps'][0]['status'] === 'waiting' && $rj['version'] === 3 && (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_file WHERE job_id = UNHEX(?) AND superseded_at IS NULL', [$rk]) === 1,
        'Freigabe: REKLA übernimmt Datei und Version, Schritt frei', [$rj['steps'][0]['status'], $rj['version']]);
    $ub = $eventsOf($rk, 'opus.step.unblocked')[0] ?? null;
    $check($ub !== null && $ub->getActor()['name'] === 'Automatik' && $ub->getValues()['opus']['blockReasonCode'] === 'data_missing', 'opus.step.unblocked durch Automatik');
    $check((int) $jobRow($j2)['version'] === 3, 'normaler Job der Position bekommt die Version ebenfalls');

    // 11. Versand: eigene Gruppe, Vectura mit complaintId/complaintNumber
    $gr = $jobRow($rk)['group_id'];
    $g = $gr ? $groupReader->group($gr) : null;
    $check($g !== null && $g['origin'] === 'complaint' && $g['groupKey'] === 'opus-rekla-1' && $g['label'] === 'Ersatz REKLA_' . $base2 && count($g['members']) === 1
        && $g['complaintId'] === $complaint && $g['complaintNumber'] === 'REKLA_' . $base1, 'REKLA in eigener Gruppe (origin complaint)', $g ? [$g['origin'], $g['groupKey'], $g['label']] : null);
    $check($jobRow($j2)['group_id'] !== $gr && $jobRow($rk2)['group_id'] !== $gr, 'andere Jobs nicht in der Reklamationsgruppe');
    $doneOthers($rk);
    $steps->finish($stepAt($reader->job($rk, $admin), 'ZNDR')['id'], 'waiting', null, $admin);
    $g = $groupReader->group($gr);
    $check($g['status'] === 'ready', 'Reklamationsgruppe ready', $g['status']);
    $view = $actions->finish($gr, ['expectedRevision' => $g['revision'], 'trackingCodes' => ['ZN123']], $admin);
    $call = end($fake->calls) ?: [];
    $check(($call['complaintId'] ?? null) === $complaint && $call['complaintNumber'] === 'REKLA_' . $base1 && $call['lineItems'] === [['orderLineItemId' => $li2, 'quantity' => 20]],
        'registerExternal mit complaintId, complaintNumber (Ordos Nummer) und Menge des Ersatzes', $call);
    $fin = array_values(array_filter($eventsOf($rk, 'opus.step.finished'), fn ($e) => $e->getValues()['opus']['shipmentGroup'] !== null))[0] ?? null;
    $sg = $fin?->getValues()['opus']['shipmentGroup'];
    $check(($sg['origin'] ?? null) === 'complaint' && $sg['complaintId'] === $complaint && $sg['complaintNumber'] === 'REKLA_' . $base1, 'shipmentGroup im Ereignis: origin, complaintId, complaintNumber', $sg);
    $gv = $groupReader->view($orderId, $admin, true, false);
    $gj = [];
    foreach ($gv['groups'] ?? [] as $grp) { foreach ($grp['jobs'] as $jj) { $gj[$jj['jobId']] = array_key_exists('kind', $jj) ? $jj['kind'] : 'fehlt'; } }
    $check(($gj[$rk] ?? null) === 'REKLA' && array_key_exists($j2, $gj) && $gj[$j2] === null, 'Versand-Ansicht: groupJob.kind', $gj);
    $nd1Group = $jobRow($nd1)['group_id'];
    $check($nd1Group !== null && $groupReader->group($nd1Group)['origin'] === 'rule', 'ND gruppiert wie normale Jobs (origin rule)');

    // 12. Ersatz zurückgenommen
    $cancelValues = fn (string $cid) => ['complaintId' => $cid, 'orderLineItemId' => $li2, 'reference' => 'x', 'reason' => 'Kunde verzichtet', 'eventId' => Uuid::randomHex()];
    $group2 = $jobRow($rk2)['group_id'];
    $check($replacements->complaintCancelled($cancelValues($complaint2), Context::createDefaultContext()) === 'cancelled', 'nicht begonnen → abgebrochen');
    $r = $conn->fetchAssociative('SELECT status, cancel_reason_code, cancel_reason, replacement FROM ld_opus_job WHERE id = UNHEX(?)', [$rk2]);
    $check($r['status'] === 'cancelled' && $r['cancel_reason_code'] === 'complaint_cancelled' && $r['cancel_reason'] === 'Ersatz von Ordo zurückgenommen: Kunde verzichtet'
        && json_decode($r['replacement'], true)['cancelRequested']['result'] === 'cancelled', 'cancelReasonCode complaint_cancelled, cancelRequested cancelled', $r);
    $jc = $eventsOf($rk2, 'opus.job.cancelled')[0]->getValues()['opus'] ?? [];
    $check(($jc['cancelReasonCode'] ?? null) === 'complaint_cancelled' && $jc['complaintId'] === $complaint2, 'opus.job.cancelled mit complaint_cancelled und complaintId');
    $check($group2 === null || $conn->fetchOne('SELECT 1 FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$group2]) === false, 'offene Gruppe des abgebrochenen Jobs aufgelöst');
    $check($replacements->complaintCancelled($cancelValues($complaint), Context::createDefaultContext()) === 'warning', 'schon gelaufen → Warnung');
    $rj = $reader->job($rk, $admin);
    $cr = $rj['replacement']['cancelRequested'] ?? null;
    $check(($cr['result'] ?? null) === 'warning' && str_contains((string) $cr['warning'], 'Kunde verzichtet') && $rj['status'] !== 'cancelled', 'cancelRequested warning in der Akte, Job läuft weiter', $cr);
    $rb = $reader->brief($reader->load($rk, $admin), $admin);
    $check($rb['cancelRequested'] === true && $rb['replacementSummary'] === 'Ersatz für ' . $base2 . ': Druckfehler: Farbe verschoben, 20 Stück', '0.14.1: jobBrief mit cancelRequested und replacementSummary', $rb);
    $j2b = $reader->brief($reader->load($j2, $admin), $admin);
    $check($j2b['cancelRequested'] === false && $j2b['replacementSummary'] === null, '0.14.1: normaler Job ohne Hinweiszeile');
    $td = $c->get(\Lohndruckerei\Opus\Document\JobTicketRenderer::class)->data($rk, 'de-DE', $admin);
    $check(($td['kind']['code'] ?? null) === 'REKLA' && $td['kind']['label'] === 'Reklamation' && preg_match('/^#[0-9a-f]{6}$/', $td['kind']['color']) === 1
        && $td['replacementSummary'] === $rb['replacementSummary'], 'Laufzettel: Chip der Art und Hinweiszeile', [$td['kind'] ?? null, $td['replacementSummary'] ?? null]);
    $l = $logOf($rk, 'complaint.replacement_cancelled');
    $check($l !== false && $l['actor_name'] === 'Ordo', 'Protokoll complaint.replacement_cancelled (Ordo)');
    $check($replacements->complaintCancelled($cancelValues($complaint), Context::createDefaultContext()) === null, 'zweite Rücknahme: nichts');

    // 13. Ereignisse: alle mit den neuen Feldern
    $missing = array_filter($events, fn (OpusStepEvent $e) => array_diff(['baseNumber', 'kind', 'counter', 'complaintId', 'version'], array_keys($e->getValues()['opus'])) !== []
        || $e->getValues()['opus']['baseNumber'] === null);
    $check($missing === [] && count($events) > 10, 'alle opus.* mit baseNumber, kind, counter, complaintId, version', count($missing));
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment') === $vecturaShipments, 'keine Sendung bei Vectura angelegt');
} catch (\Throwable $e) {
    $check(false, 'Ausnahme: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    $jobIds = $lineItems === [] ? [] : $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id IN (UNHEX(?), UNHEX(?))', [$lineItems[0], $lineItems[1] ?? $lineItems[0]]);
    foreach ($jobIds as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = 0;
    foreach ($orders as $oid) {
        foreach (array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$oid]), $groupsBefore) as $x) {
            $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$x]);
        }
        $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$oid]), $groupsBefore));
    }
    $conn->executeStatement("DELETE FROM ld_opus_job_kind WHERE code = 'ZNMUS'");
    $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_type = ? AND subject_id = UNHEX(?)', ['job_kind', JobKindService::subjectId('ZNMUS')]);
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZN %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZN %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZN %'");
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZN%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZN %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left += (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZN%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZN %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZN %'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job_kind WHERE code = 'ZNMUS'");
    foreach ($jobIds as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Regeln unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $check($after[4] === $before[4], 'fremde Sendungsgruppen unverändert');
    $check($after[5] === $before[5], 'Job-Arten wie vorher');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher');
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
