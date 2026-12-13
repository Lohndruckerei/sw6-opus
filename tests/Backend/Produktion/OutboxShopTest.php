<?php
// Shop-Test „Ausgangskorb“ (Vertrag 0.19): Erkennung über OutboxProbe (Dienst fehlt, false, Fehler, ohne isActive, true mit
// Verkaufskanal der Bestellung), Korb aus (Sammeln nach N6a wie bisher), Korb an (keine Sendungsgruppe, Verpackung als
// gewöhnlicher Schritt: ready, collect null, start/finish, Pflicht-Prüfliste, opus.job.finished, shipmentGroup null, kein
// collect_waiting/pickup_ready; Ordos Weg mit forward, skippable false), Umschalten aus → an mit offener Gruppe (alter Weg
// bis „Versand fertig“) und an → aus (Job ohne Gruppe kommt bei der nächsten Bewertung in eine Gruppe; 0.20: ein wartender
// Verpackungs-Schritt ohne Gruppe wird vor „Fertig“ zugeordnet, 409 SHIPPING_VIA_GROUP, Ordo ohne forward).
// 0.20: quantity in opus.job.created (normaler Job und Ersatz), bei anderen Ereignissen null.
// Vecturas Ausgangskorb wird über einen Stub-Dienst geschaltet (ein eigener Container für die OutboxProbe); ist Vecturas
// echter OutboxService im Shop, prüft der Test zusätzlich die Einstellung LdVectura.config.outboxActive und stellt sie zurück.
// Legt eigene Prozesse, Stationen, eine Regel und vier Jobs auf zwei Bestellungen an (Präfix ZO), setzt die
// Mensura-Konfiguration nur vorübergehend in die Payloads, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher)
// und räumt alles wieder ab. Eine schon vorhandene Versand-Station wird für die Dauer des Tests zurückgestellt.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/OutboxShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=OutboxShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\OutboxProbe;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\OrdoPathSubscriber;
use Psr\Log\AbstractLogger;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Container;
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
$newLogger = fn () => new class() extends AbstractLogger {
    public array $lines = [];
    public function log($level, \Stringable|string $message, array $context = []): void { $this->lines[] = [$level, (string) $message]; }
};

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$ruleService = $c->get(RoutingRuleService::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

// Vecturas Ausgangskorb als Stub (mode on/off/error), in einem eigenen Container für die OutboxProbe
$vectura = new class() {
    public string $mode = 'off';
    public array $calls = [];
    public function isActive(?string $salesChannelId = null): bool
    {
        $this->calls[] = $salesChannelId;
        if ($this->mode === 'error') {
            throw new \RuntimeException('ZO Stub kaputt');
        }

        return $this->mode === 'on';
    }
};
$stubContainer = new Container();
$stubContainer->set(OutboxProbe::SERVICE, $vectura);
$probeLog = $newLogger();
$probe = new OutboxProbe($stubContainer, $conn, $probeLog);
$korb = function (string $mode) use ($vectura, $probe): void { $vectura->mode = $mode; $probe->reset(); };

// eigener Dispatcher: alle opus.*-Ereignisse mitschreiben, nichts geht an Ordo, Vectura oder Flows
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder, null, $probe);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$originalJobs = $c->get(JobService::class);
$actorResolver = $prop($originalJobs, 'actorResolver');
$jobService = new JobService($c->get('ld_opus_job.repository'), $actorResolver, $conn, $dispatcher, $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class), $keeper);
$a = $c->get(ShipmentActionService::class);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $prop($a, 'container'), $prop($a, 'checklistResolver'));
$setVectura = fn (bool $on) => (function () use ($on) { $this->reportToVectura = $on; })->call($actions);
$setVectura(false); // keine echte Sendung bei Vectura aus diesem Test
$path = new OrdoPathService($conn, $reader, $steps, $builder, $c->get(DefinitionInstanceRegistry::class), $jobService, $actorResolver, $probe);
$pathLog = $newLogger();
$pathSub = new OrdoPathSubscriber($path, $pathLog);

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

// Ordos Weg (0.18): Schritte einer Position und Aktion ausführen
$positionId = str_repeat('c', 32);
$collect = function (string $lineItemId) use ($pathSub, $positionId, $admin): array {
    $e = new class([['positionId' => $positionId, 'lineItemId' => $lineItemId, 'state' => 'in_production']], $admin) {
        public array $added = [];
        public function __construct(private array $positions, private Context $context) {}
        public function getPositions(): array { return $this->positions; }
        public function getStations(string $type): array { return []; }
        public function getContext(): Context { return $this->context; }
        public function addSteps(string $plugin, string $section, string $positionId, array $steps): void { foreach ($steps as $s) { $this->added[] = ['plugin' => $plugin, 'section' => $section, 'positionId' => $positionId] + $s; } }
    };
    $pathSub->onCollect($e);

    return $e->added;
};
$execute = function (string $action, string $stepKey, string $lineItemId) use ($pathSub, $positionId, $admin) {
    $e = new class($action, $stepKey, ['positionId' => $positionId, 'lineItemId' => $lineItemId], Uuid::randomHex(), $admin) {
        public bool $handled = false; public ?string $error = null;
        public function __construct(private string $action, private string $stepKey, private array $position, private string $eventId, private Context $context) {}
        public function getAction(): string { return $this->action; }
        public function getPlugin(): string { return 'opus'; }
        public function getStepKey(): string { return $this->stepKey; }
        public function getTargetKey(): ?string { return null; }
        public function getReason(): ?string { return null; }
        public function getActor(): array { return ['userId' => null, 'userName' => 'Test']; }
        public function getPosition(): array { return $this->position; }
        public function getEventId(): string { return $this->eventId; }
        public function getContext(): Context { return $this->context; }
        public function handled(array $result = []): void { $this->handled = true; }
        public function fail(string $message): void { $this->error = $message; }
    };
    $pathSub->onExecute($e);

    return $e;
};
$current = fn (array $added) => array_values(array_filter($added, fn ($s) => $s['actions'] !== []))[0] ?? null;

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZO %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZO%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZO %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id'),
];
$before = $foreign();

$st = []; $pr = []; $jobs = []; $payloads = []; $parkedShipping = null; $configBefore = null; $configKey = 'LdVectura.config.outboxActive';
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$named = function (string $name, ?string $jobId = null) use (&$events): array {
    return array_values(array_filter($events, fn ($e) => $e->getName() === $name && ($jobId === null || $e->getJobId() === $jobId)));
};
$opus = fn (OpusStepEvent $e) => $e->getValues()['opus'];
$view = fn (string $orderId) => $actions->view($orderId, $admin);
// nur Gruppen dieses Tests (alte leere Gruppen echter Bestellungen bleiben außen vor)
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
$newGroups = fn (string $orderId) => array_values(array_filter($view($orderId)['groups'], fn ($g) => !in_array($g['id'], $groupsBefore, true)));
$groupId = fn (string $jobId) => $conn->fetchOne('SELECT LOWER(HEX(shipment_group_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]) ?: null;
$logs = fn (string $jobId, string $action) => $conn->fetchAllAssociative('SELECT action, old_value, new_value FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at', [$jobId, $action]);
$tick = fn (array $step) => array_values(array_map(fn ($i) => ['key' => $i['key'], 'ok' => true], $step['checklist']['items'] ?? []));
$ticks = fn (array $g) => array_values(array_map(fn ($j) => ['stepId' => $j['stepId'], 'checklist' => array_column($j['checklist']['items'] ?? [], 'key')], array_filter($g['jobs'], fn ($j) => $j['checklist'] !== null)));
$lineItem = fn (string $jobId) => (string) $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);

$cleanGroups = function () use ($conn, $groupsBefore): int {
    $empty = static fn () => $conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)');
    foreach (array_diff($empty(), $groupsBefore) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
    }

    return count(array_diff($empty(), $groupsBefore));
};

try {
    // --- Aufbau: Prozesse Druck und Versand (Pflicht-Prüfliste), Stationen, Versand-Station (Code shipping), Regel
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zo_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['druck' => 'ZO Druck', 'vers' => 'ZO Verpackung'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9600 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $processes->update($pr['vers'], ['checklistRequired' => true, 'checklist' => [['key' => 'blick', 'type' => 'text', 'label' => ['de-DE' => 'Sichtprüfung', 'en-GB' => 'Visual check']]]], $admin);
    $st['druck'] = $stations->create(['name' => 'ZO Druck', 'shortName' => 'ZODR', 'position' => 9610, 'processId' => $pr['druck']], $admin)['id'];
    $st['vers'] = $stations->create(['name' => 'ZO Verpackung', 'shortName' => 'ZOVS', 'position' => 9620, 'processId' => $pr['vers'], 'shipping' => true], $admin)['id'];
    $ruleService->create(['name' => 'ZO Ausgangskorb', 'description' => 'Test 0.19', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zo_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['vers']]]], $admin);

    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 2", [Defaults::LIVE_VERSION]);
    if (count($orders) < 2) {
        throw new RuntimeException('keine zwei Bestellungen mit je zwei Positionen ohne Job im Shop');
    }
    $make = function (string $orderId) use ($conn, &$payloads, &$jobs, $jobService): array {
        $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2", [$orderId, Defaults::LIVE_VERSION]);
        $ids = [];
        foreach ($items as $row) {
            $payloads[$row['id']] = $row['payload'];
            $payload = is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
            $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zo-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zo-folie', 'name' => 'ZO Folie'],
                'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
                'options' => [['group' => 'zo_test', 'groupName' => 'ZO Test', 'value' => 'ja', 'valueName' => 'ja']]];
            $payload['ldDeliveryDate'] = '2026-12-22';
            $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $row['id'], Defaults::LIVE_VERSION]);
            $jobs[] = $ids[] = $jobService->createForLineItem($row['id'], Context::createDefaultContext(), 'ZO Test', 'Test Ausgangskorb');
            // Schritte der Standard-Route gelten als erledigt; getestet wird ZO Druck → ZO Verpackung
            $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
                WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZO%'", [end($ids)]);
            $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [end($ids)]);
        }

        return $ids;
    };

    // --- 1. Erkennung (OutboxProbe, 0.19 §1)
    $channel = $conn->fetchOne('SELECT LOWER(HEX(sales_channel_id)) FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orders[0], Defaults::LIVE_VERSION]);
    $noneLog = $newLogger();
    $none = new OutboxProbe(new Container(), $conn, $noneLog);
    $check($none->activeForOrder($orders[0]) === false && $none->activeForOrder($orders[1]) === false && count($noneLog->lines) === 1 && $noneLog->lines[0][0] === 'info',
        'ohne Vecturas Dienst → false, ein Log-Eintrag', $noneLog->lines);
    $odd = new Container();
    $odd->set(OutboxProbe::SERVICE, new \stdClass());
    $oddLog = $newLogger();
    $check((new OutboxProbe($odd, $conn, $oddLog))->isActive(null) === false && ($oddLog->lines[0][0] ?? null) === 'warning', 'Dienst ohne isActive() → false, Warnung', $oddLog->lines);
    $korb('error');
    $check($probe->activeForOrder($orders[0]) === false && ($probeLog->lines[0][0] ?? null) === 'warning' && str_contains($probeLog->lines[0][1], 'ZO Stub kaputt'),
        'isActive wirft → false, Warnung im Log', $probeLog->lines);
    $korb('off');
    $check($probe->activeForOrder($orders[0]) === false, 'isActive false → false');
    $korb('on');
    $vectura->calls = [];
    $check($probe->activeForOrder($orders[0]) === true && $vectura->calls === [$channel], 'isActive true → true, mit dem Verkaufskanal der Bestellung', [$vectura->calls, $channel]);
    $probe->activeForOrder($orders[0]);
    $check(count($vectura->calls) === 1, 'je Verkaufskanal einmal gefragt (Merker bis reset)', $vectura->calls);
    $check($probe->activeForOrder(str_repeat('f', 32)) === true && end($vectura->calls) === null, 'unbekannte Bestellung → ohne Verkaufskanal gefragt', $vectura->calls);

    // echter Dienst (Vectura mit Ausgangskorb im Shop): Einstellung outboxActive aus → false
    if ($c->has(OutboxProbe::SERVICE)) {
        $config = $c->get(SystemConfigService::class);
        $configBefore = ['value' => $config->get($configKey)];
        $real = new OutboxProbe($c, $conn, $newLogger());
        $config->set($configKey, false);
        $check($real->isActive(null) === false, 'echter OutboxService: outboxActive aus → false');
        $config->set($configKey, true);
        $real->reset();
        $realOn = $real->isActive(null);
        $check(is_bool($realOn), 'echter OutboxService: outboxActive an → ' . ($realOn ? 'true' : 'false (Ordo fehlt?)'));
    } else {
        echo 'info   Vecturas OutboxService nicht im Shop (Vectura main): echte Einstellung nicht geprüft, Stub genügt' . PHP_EOL;
    }

    // --- 2. Korb aus: Sammeln nach N6a wie bisher (Bestellung A)
    $korb('off');
    $events = [];
    [$a1, $a2] = $make($orders[0]);
    $va = $newGroups($orders[0]);
    $check(count($va) === 1 && $va[0]['status'] === 'collecting' && $va[0]['total'] === 2, 'Korb aus: eine Sendungsgruppe, 0 von 2', $va);
    $steps->finish($stepAt($reader->job($a1, $admin), 'ZODR')['id'], 'waiting', null, $admin);
    $a1vs = $stepAt($reader->job($a1, $admin), 'ZOVS');
    $check($a1vs['ready'] === false && ($a1vs['collect']['status'] ?? null) === 'collecting' && !in_array('finish', $a1vs['allowedActions'], true), 'Korb aus: Verpackung wartet auf die Gruppe', $a1vs);
    $check(count($named(OpusStepEvent::STEP_COLLECT_WAITING, $a1)) === 1, 'Korb aus: opus.step.collect_waiting');

    // --- 3. Korb an: keine Sendungsgruppe, Verpackung gewöhnlicher Schritt (Bestellung B)
    $korb('on');
    $events = [];
    [$b1, $b2] = $make($orders[1]);
    // 0.20: quantity in opus.job.created = Stückzahl am Job
    $created = $named(OpusStepEvent::JOB_CREATED);
    $qty = fn (string $jobId) => (int) $conn->fetchOne('SELECT quantity FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);
    $check(count($created) === 2 && $opus($created[0])['quantity'] === $qty($b1) && $opus($created[1])['quantity'] === $qty($b2) && $qty($b1) >= 1,
        'opus.job.created mit quantity (Stückzahl der Position)', array_map(fn ($e) => [$e->getJobId(), $opus($e)['quantity']], $created));
    $check(array_key_exists('quantity', $opus($named(OpusStepEvent::STEP_READY, $b1)[0])) && $opus($named(OpusStepEvent::STEP_READY, $b1)[0])['quantity'] === null,
        'andere Ereignisse: quantity null');
    $check($newGroups($orders[1]) === [] && $groupId($b1) === null && $groupId($b2) === null && $logs($b1, 'shipment.grouped') === [], 'Korb an: keine Sendungsgruppe, kein shipment.grouped', $newGroups($orders[1]));
    $steps->finish($stepAt($reader->job($b1, $admin), 'ZODR')['id'], 'waiting', null, $admin);
    $b1vs = $stepAt($reader->job($b1, $admin), 'ZOVS');
    $check($b1vs['status'] === 'waiting' && $b1vs['ready'] === true && $b1vs['collect'] === null
    && $conn->fetchOne('SELECT status_key FROM ld_opus_job_step WHERE id = UNHEX(?)', [$b1vs['id']]) === null, 'Verpackung ready, collect null, kein collect_waiting-Stand', $b1vs);
    $check(in_array('start', $b1vs['allowedActions'], true) && in_array('finish', $b1vs['allowedActions'], true), 'allowedActions mit start und finish', $b1vs['allowedActions']);
    $check($named(OpusStepEvent::STEP_COLLECT_WAITING) === [] && count(array_filter($named(OpusStepEvent::STEP_READY, $b1), fn ($e) => $e->getStepId() === $b1vs['id'])) === 1, 'kein collect_waiting, opus.step.ready an der Verpackung wie an jedem Schritt',
        array_map(fn ($e) => $e->getName(), $events));
    $queue = $reader->queue($st['vers'], [], $admin);
    $qi = array_values(array_filter($queue['waiting'], fn ($x) => $x['stepId'] === $b1vs['id']))[0] ?? null;
    $check($qi !== null && $qi['ready'] === true && ($qi['collect'] ?? null) === null && in_array('start', $qi['allowedActions'], true), 'Arbeitsliste: dran, ohne collect', $qi);

    // Ordos Weg: forward am Verpackungs-Schritt, skippable false; mit Pflicht-Prüfliste → bitte in Opus quittieren
    $cur = $current($collect($lineItem($b1)));
    $check(($cur['section'] ?? null) === 'shipping' && $cur['skippable'] === false && in_array('forward', $cur['actions'], true) && !in_array('skip', $cur['actions'], true),
        'Ordos Weg: Verpackung mit forward, ohne skip', $cur);
    $e = $execute('forward', $cur['key'], $lineItem($b1));
    $check(!$e->handled && str_contains((string) $e->error, 'quittieren'), 'Ordo forward mit Pflicht-Prüfliste → fail „in Opus quittieren“', $e->error);

    $steps->start($b1vs['id'], 'waiting', $admin);
    $err = $fails(fn () => $steps->finish($b1vs['id'], 'in_progress', null, $admin, null));
    $check(($err['code'] ?? null) === 'OPUS__CHECKLIST_INCOMPLETE', 'Fertig ohne Prüfliste → 422 CHECKLIST_INCOMPLETE (Pflicht bleibt)', $err);
    $events = [];
    $steps->finish($b1vs['id'], 'in_progress', null, $admin, $tick($b1vs));
    $job = $reader->job($b1, $admin);
    $fin = $named(OpusStepEvent::STEP_FINISHED, $b1);
    $check($job['status'] === 'done' && count($named(OpusStepEvent::JOB_FINISHED, $b1)) === 1, 'Fertig an der Verpackung → Job fertig, opus.job.finished', [$job['status'], array_map(fn ($e) => $e->getName(), $events)]);
    $check(count($fin) === 1 && array_key_exists('shipmentGroup', $opus($fin[0])) && $opus($fin[0])['shipmentGroup'] === null, 'opus.step.finished mit shipmentGroup null', $fin ? $opus($fin[0]) : null);
    $check($named(OpusStepEvent::SHIPMENT_PICKUP_READY) === [] && $groupId($b1) === null && count($logs($b1, 'step.finished')) >= 2, 'kein pickup_ready, keine Gruppe, Protokoll step.finished');

    // --- 4. Umschalten aus → an mit offener Gruppe: Bestellung A läuft nach altem Weg zu Ende
    $gA = $groupId($a1);
    $events = [];
    $steps->finish($stepAt($reader->job($a2, $admin), 'ZODR')['id'], 'waiting', null, $admin);
    $a2vs = $stepAt($reader->job($a2, $admin), 'ZOVS');
    $check($groupId($a2) === $gA && $gA !== null && ($a2vs['collect']['status'] ?? null) === 'ready' && $a2vs['ready'] === true, 'Korb an: Job der offenen Gruppe bleibt dort, Gruppe ready', [$groupId($a2), $a2vs['collect']]);
    $check(count($named(OpusStepEvent::STEP_READY)) === 2, 'Gruppe ready: beide Verpackungs-Schritte zugleich dran (alter Weg)', array_map(fn ($e) => $e->getName(), $events));
    $err = $fails(fn () => $steps->finish($a2vs['id'], 'waiting', null, $admin, $tick($a2vs)));
    $check(($err['code'] ?? null) === 'OPUS__SHIPPING_VIA_GROUP', 'alte Gruppe: Fertig einzeln → 409 SHIPPING_VIA_GROUP', $err);
    $cur = $current($collect($lineItem($a2)));
    $check($cur !== null && !in_array('forward', $cur['actions'], true), 'alte Gruppe: Ordos Weg ohne forward', $cur);
    $e = $execute('forward', $cur['key'], $lineItem($a2));
    $check(!$e->handled && str_contains((string) $e->error, 'je Sendung'), 'alte Gruppe: Ordo forward → fail „je Sendung“', $e->error);
    $g = $newGroups($orders[0])[0];
    $events = [];
    $actions->finish($g['id'], ['expectedRevision' => $g['revision'], 'checklists' => $ticks($g)], $admin);
    $check($reader->job($a1, $admin)['status'] === 'done' && $reader->job($a2, $admin)['status'] === 'done'
        && $conn->fetchOne('SELECT status FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$gA]) === 'done', 'alte Gruppe: „Versand fertig“ schließt beide Jobs');

    // --- 5. Umschalten an → aus (0.20): wartender Verpackungs-Schritt ohne Gruppe wird vor „Fertig“ zugeordnet
    $steps->finish($stepAt($reader->job($b2, $admin), 'ZODR')['id'], 'waiting', null, $admin); // Korb an: kommt ohne Gruppe an
    $b2vs = $stepAt($reader->job($b2, $admin), 'ZOVS');
    $check($groupId($b2) === null && $b2vs['ready'] === true && $b2vs['collect'] === null, 'B2 an der Verpackung ohne Gruppe (Korb an)', $b2vs);
    $korb('off');
    $cur = $current($collect($lineItem($b2)));
    $check($cur !== null && ($cur['section'] ?? null) === 'shipping' && !in_array('forward', $cur['actions'], true) && $cur['skippable'] === false,
        'Korb aus: Ordos Weg ohne forward am Verpackungs-Schritt ohne Gruppe', $cur);
    $check($groupId($b2) === null, 'Lesen ordnet nicht zu (erst beim Fertigmelden)');
    $events = [];
    $err = $fails(fn () => $steps->finish($b2vs['id'], 'waiting', null, $admin, $tick($b2vs)));
    $gB2 = $groupId($b2);
    $check(($err['code'] ?? null) === 'OPUS__SHIPPING_VIA_GROUP' && $err['status'] === 409 && $gB2 !== null && ($err['meta']['groupId'] ?? null) === $gB2,
        'Korb aus: Fertig ohne Gruppe → erst zugeordnet, dann 409 SHIPPING_VIA_GROUP mit groupId', [$err, $gB2]);
    $check(count($logs($b2, 'shipment.grouped')) === 1 && $groupId($b1) === null && $conn->fetchOne('SELECT status FROM ld_opus_job_step WHERE id = UNHEX(?)', [$b2vs['id']]) === 'waiting',
        'Zuordnung bleibt (shipment.grouped), Schritt nicht fertig, B1 (fertig) ohne Gruppe');
    $check(count(array_filter($named(OpusStepEvent::STEP_READY, $b2), fn ($e) => $e->getStepId() === $b2vs['id'] && $opus($e)['shipmentGroup'] !== null)) === 1,
        'Gruppe nur mit B2 vollständig: opus.step.ready mit shipmentGroup', array_map(fn ($e) => $e->getName(), $events));
    $b2vs = $stepAt($reader->job($b2, $admin), 'ZOVS');
    $check(($b2vs['collect']['total'] ?? null) === 1 && ($b2vs['collect']['status'] ?? null) === 'ready' && !in_array('finish', $b2vs['allowedActions'], true), 'danach Gruppenweg: collect ready, kein finish', $b2vs['collect']);
    $cur = $current($collect($lineItem($b2)));
    $e = $execute('forward', $cur['key'], $lineItem($b2));
    $check(!$e->handled && str_contains((string) $e->error, 'je Sendung'), 'Ordo forward → fail „je Sendung“', $e->error);
    // Korb wieder an: Gruppe bleibt (0.19 §4), kein forward
    $korb('on');
    $cur = $current($collect($lineItem($b2)));
    $check(!in_array('forward', $cur['actions'], true) && $groupId($b2) === $gB2, 'Korb wieder an: B2 bleibt in seiner offenen Gruppe, ohne forward', $cur);

    // --- 6. 0.20: Ersatz-Job meldet seine gewählte Stückzahl
    $korb('on');
    $events = [];
    $rep = $jobService->createReplacement($lineItem($b1), ['kind' => 'ND', 'quantity' => 7, 'reason' => 'ZO Ersatz', 'source' => 'manual', 'originalJobId' => $b1], $actorResolver->resolve($admin), $admin);
    $jobs[] = $rep['jobId'];
    $created = $named(OpusStepEvent::JOB_CREATED, $rep['jobId']);
    $check($rep['created'] === true && count($created) === 1 && $opus($created[0])['quantity'] === 7 && $opus($created[0])['kind'] === 'ND',
        'Ersatz: opus.job.created mit quantity 7 und kind ND', $created ? $opus($created[0]) : $rep);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $setVectura(true);
    if ($configBefore !== null) {
        $c->get(SystemConfigService::class)->set($configKey, $configBefore['value']);
        $check($c->get(SystemConfigService::class)->get($configKey) === $configBefore['value'], 'Einstellung outboxActive wie vorher');
    }
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = $cleanGroups();
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZO %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZO %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZO %'");
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZO%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZO %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left += (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZO%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZO %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZO %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    foreach ($orders ?? [] as $orderId) { $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$orderId]), $groupsBefore)); }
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
