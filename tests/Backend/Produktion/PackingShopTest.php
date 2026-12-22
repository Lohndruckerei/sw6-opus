<?php
// Shop-Test „Verpackung je Position“ (Vertrag 0.30): gewöhnlicher Schritt ohne Sendungsgruppe – ready, start/finish,
// Pflicht-Prüfliste, „Fertig“ beendet den Job (opus.step.finished, opus.job.finished ohne shipmentGroup), auch wenn andere
// Positionen der Bestellung noch offen sind; Ordos Weg mit forward, skippable false. Station „shipping“: nur eine, abwählbar.
// 0.20: quantity in opus.job.created (normaler Job und Ersatz), bei anderen Ereignissen null.
// Legt eigene Prozesse, Stationen, eine Regel und drei Jobs auf einer Bestellung an (Präfix ZO), setzt die
// Mensura-Konfiguration nur vorübergehend in die Payloads, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher)
// und räumt alles wieder ab. Eine schon vorhandene Versand-Station wird für die Dauer des Tests zurückgestellt.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/PackingShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=PackingShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\ProcessService;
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
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

// eigener Dispatcher: alle opus.*-Ereignisse mitschreiben, nichts geht an Ordo, Vectura oder Flows
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder();
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $builder);
$originalJobs = $c->get(JobService::class);
$actorResolver = $prop($originalJobs, 'actorResolver');
$jobService = new JobService($c->get('ld_opus_job.repository'), $actorResolver, $conn, $dispatcher, $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class));
$path = new OrdoPathService($conn, $reader, $steps, $builder, $c->get(DefinitionInstanceRegistry::class), $jobService, $actorResolver);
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
];
$before = $foreign();

$st = []; $pr = []; $jobs = []; $payloads = []; $parkedShipping = null;
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$named = function (string $name, ?string $jobId = null) use (&$events): array {
    return array_values(array_filter($events, fn ($e) => $e->getName() === $name && ($jobId === null || $e->getJobId() === $jobId)));
};
$opus = fn (OpusStepEvent $e) => $e->getValues()['opus'];
$logs = fn (string $jobId, string $action) => $conn->fetchAllAssociative('SELECT action, old_value, new_value FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at', [$jobId, $action]);
$tick = fn (array $step) => array_values(array_map(fn ($i) => ['key' => $i['key'], 'ok' => true], $step['checklist']['items'] ?? []));
$lineItem = fn (string $jobId) => (string) $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);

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
    $ruleService->create(['name' => 'ZO Verpackung', 'description' => 'Test 0.30', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zo_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['vers']]]], $admin);

    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if ($orders === []) {
        throw new RuntimeException('keine Bestellung mit zwei Positionen ohne Job im Shop');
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
            $jobs[] = $ids[] = $jobService->createForLineItem($row['id'], Context::createDefaultContext(), 'ZO Test', 'Test Verpackung');
            // Schritte der Standard-Route gelten als erledigt; getestet wird ZO Druck → ZO Verpackung
            $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
                WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZO%'", [end($ids)]);
            $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [end($ids)]);
        }

        return $ids;
    };

    // --- 1. Station „shipping“: nur eine, nur true/false
    $err = $fails(fn () => $stations->update($st['druck'], ['shipping' => true], $admin));
    $check(($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && array_column($err['meta']['errors'] ?? [], 'path') === ['shipping'], 'zweite Station shipping → 422 Pfad shipping', $err);
    $err = $fails(fn () => $stations->update($st['druck'], ['shipping' => 'ja'], $admin));
    $check(array_column($err['meta']['errors'] ?? [], 'path') === ['shipping'], 'shipping kein bool → 422', $err);

    // --- 2. Verpackung als gewöhnlicher Schritt, zweite Position der Bestellung noch offen
    $events = [];
    [$b1, $b2] = $make($orders[0]);
    // 0.20: quantity in opus.job.created = Stückzahl am Job
    $created = $named(OpusStepEvent::JOB_CREATED);
    $qty = fn (string $jobId) => (int) $conn->fetchOne('SELECT quantity FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);
    $check(count($created) === 2 && $opus($created[0])['quantity'] === $qty($b1) && $opus($created[1])['quantity'] === $qty($b2) && $qty($b1) >= 1,
        'opus.job.created mit quantity (Stückzahl der Position)', array_map(fn ($e) => [$e->getJobId(), $opus($e)['quantity']], $created));
    $check(array_key_exists('quantity', $opus($named(OpusStepEvent::STEP_READY, $b1)[0])) && $opus($named(OpusStepEvent::STEP_READY, $b1)[0])['quantity'] === null,
        'andere Ereignisse: quantity null');
    $steps->finish($stepAt($reader->job($b1, $admin), 'ZODR')['id'], 'waiting', null, $admin);
    $b1vs = $stepAt($reader->job($b1, $admin), 'ZOVS');
    $check($b1vs['status'] === 'waiting' && $b1vs['ready'] === true && !array_key_exists('collect', $b1vs)
    && $conn->fetchOne('SELECT status_key FROM ld_opus_job_step WHERE id = UNHEX(?)', [$b1vs['id']]) === null, 'Verpackung sofort dran, ohne collect, ohne Zwischenstand', $b1vs);
    $check(in_array('start', $b1vs['allowedActions'], true) && in_array('finish', $b1vs['allowedActions'], true), 'allowedActions mit start und finish', $b1vs['allowedActions']);
    $check(count(array_filter($named(OpusStepEvent::STEP_READY, $b1), fn ($e) => $e->getStepId() === $b1vs['id'])) === 1, 'opus.step.ready an der Verpackung wie an jedem Schritt',
        array_map(fn ($e) => $e->getName(), $events));
    $queue = $reader->queue($st['vers'], [], $admin);
    $qi = array_values(array_filter($queue['waiting'], fn ($x) => $x['stepId'] === $b1vs['id']))[0] ?? null;
    $check($qi !== null && $qi['ready'] === true && !array_key_exists('collect', $qi) && $qi['waitingSince'] !== null && in_array('start', $qi['allowedActions'], true), 'Arbeitsliste: dran, ohne collect', $qi);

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
    $check(count($fin) === 1 && !array_key_exists('shipmentGroup', $opus($fin[0])), 'opus.step.finished ohne shipmentGroup', $fin ? $opus($fin[0]) : null);
    $check(count($logs($b1, 'step.finished')) >= 2 && $reader->job($b2, $admin)['status'] !== 'done', 'Protokoll step.finished, zweite Position unberührt');

    // --- 3. shipping abwählen geht auch mit offener Verpackung, danach wieder setzen
    $check($stations->update($st['vers'], ['shipping' => false], $admin)['shipping'] === false && $stations->update($st['vers'], ['shipping' => true], $admin)['shipping'] === true, 'shipping mit offenem Schritt ab- und wieder anwählbar');

    // --- 4. 0.20: Ersatz-Job meldet seine gewählte Stückzahl
    $events = [];
    $rep = $jobService->createReplacement($lineItem($b1), ['kind' => 'ND', 'quantity' => 7, 'reason' => 'ZO Ersatz', 'source' => 'manual', 'originalJobId' => $b1], $actorResolver->resolve($admin), $admin);
    $jobs[] = $rep['jobId'];
    $created = $named(OpusStepEvent::JOB_CREATED, $rep['jobId']);
    $check($rep['created'] === true && count($created) === 1 && $opus($created[0])['quantity'] === 7 && $opus($created[0])['kind'] === 'ND',
        'Ersatz: opus.job.created mit quantity 7 und kind ND', $created ? $opus($created[0]) : $rep);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = 0;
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
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Regeln unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher', array_keys($payloads));
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
