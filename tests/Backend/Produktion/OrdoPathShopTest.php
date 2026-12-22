<?php
// Shop-Test Vertrag 0.18 „Stationen Stufe 2“ (Ordo-Vertrag 1.22, admin-api.md 5.13): Opus im Auftragsweg von Ordo.
// - Wareneingang (ordo.position.goods_received): Job mit RIP, Druck, Laminieren plus Verpackung; nochmal → derselbe Job
// - collect: Abschnitte production/shipping, Zustände, Knöpfe nur am aktuellen Schritt, skippable, stationRef, problemHandler
// - execute: forward (eventId von Ordo im opus.step.finished), skip (genau ein opus.step.skipped mit Ordos eventId),
//   fremdes Plugin → keine Antwort, Verpackung nicht überspringbar, move vorwärts auf einen späteren Schritt
// - Anhalten durch Ordo: on_hold → ordo_hold, unblock in Opus → 409, artwork_check → Halt bleibt (Grund), released mit
//   afterArtworkRequest → frei und derselbe Job beginnt beim RIP neu; doppeltes Ereignis ändert nichts
// - Problem melden ohne Anhalten (holdJob false): Schritt bleibt, opus.step.problem_reported mit holdJob, text, workspaceId
//
// Nimmt die echten Stationen und Prozesse (ändert sie nicht), legt einen Job an einer Bestellposition ohne Job an, löst keine
// opus.*-Ereignisse im Shop aus (eigener Dispatcher) und räumt ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/OrdoPathShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=OrdoPathShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\OrdoPathSubscriber;
use Lohndruckerei\Opus\Subscriber\OrdoPositionSubscriber;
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
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

$reader = $c->get(JobReader::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$engine = $c->get(RoutingEngine::class);
$registry = $c->get(DefinitionInstanceRegistry::class);

$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder);
$originalJobs = $c->get(JobService::class);
$actorResolver = $prop($originalJobs, 'actorResolver');
$jobService = new JobService($c->get('ld_opus_job.repository'), $actorResolver, $conn, $dispatcher, $engine, $keeper);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $actorResolver, $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$path = new OrdoPathService($conn, $reader, $steps, $builder, $registry, $jobService, $actorResolver);
$logger = new class() extends AbstractLogger {
    public array $errors = [];
    public function log($level, \Stringable|string $message, array $context = []): void { $this->errors[] = [$level, (string) $message, isset($context['exception']) ? $context['exception']->getMessage() : null]; }
};
$pathSub = new OrdoPathSubscriber($path, $logger);
$posSub = new OrdoPositionSubscriber($steps, $registry, $logger, $jobService, $conn, null, null, null, $dispatcher, $path);

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$positionId = str_repeat('b', 32);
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
$execute = function (string $action, string $stepKey, string $lineItemId, ?string $target = null, ?string $reason = null, string $plugin = 'opus') use ($pathSub, $positionId, $admin) {
    $e = new class($action, $plugin, $stepKey, $target, $reason, ['positionId' => $positionId, 'lineItemId' => $lineItemId], Uuid::randomHex(), $admin) {
        public bool $handled = false; public ?string $error = null; public array $result = [];
        public function __construct(private string $action, private string $plugin, private string $stepKey, private ?string $target, private ?string $reason, private array $position, private string $eventId, private Context $context) {}
        public function getAction(): string { return $this->action; }
        public function getPlugin(): string { return $this->plugin; }
        public function getStepKey(): string { return $this->stepKey; }
        public function getTargetKey(): ?string { return $this->target; }
        public function getReason(): ?string { return $this->reason; }
        public function getActor(): array { return ['userId' => null, 'userName' => 'Test']; }
        public function getPosition(): array { return $this->position; }
        public function getEventId(): string { return $this->eventId; }
        public function getContext(): Context { return $this->context; }
        public function handled(array $result = []): void { $this->handled = true; $this->result = $result; }
        public function fail(string $message): void { $this->error = $message; }
    };
    $pathSub->onExecute($e);

    return $e;
};
$state = fn (string $lineItemId, string $to, ?string $from = null, ?string $after = null) => $posSub->onStateChanged(new class($lineItemId, $to, $from, $after) {
    public function __construct(private string $li, private string $to, private ?string $from, private ?string $after) {}
    public function getValues(): array { return ['position' => ['positionId' => str_repeat('b', 32), 'lineItemId' => $this->li, 'from' => $this->from, 'to' => $this->to, 'reason' => 'Rückfrage Kunde', 'actor' => 'Max', 'afterArtworkRequest' => $this->after]]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
});
$stepsOf = fn (string $jobId) => $conn->fetchAllAssociative('SELECT LOWER(HEX(s.id)) id, s.status, s.block_reason_code, s.block_reason, st.code, st.name FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id WHERE s.job_id = UNHEX(?) ORDER BY s.position', [$jobId]);
$current = fn (array $added) => array_values(array_filter($added, fn ($s) => $s['state'] === 'current' || $s['state'] === 'blocked'))[0] ?? null;
$names = function () use (&$events): array { return array_map(fn ($e) => $e->getName(), $events); };

$groupsBefore = $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id');
$jobs = [];
$lineItem = null;
try {
    $lineItem = $conn->fetchOne("SELECT LOWER(HEX(oli.id)) FROM order_line_item oli JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.version_id
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND oli.parent_id IS NULL
          AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if (!is_string($lineItem)) {
        throw new RuntimeException('keine Bestellposition ohne Job im Shop');
    }
    $proc = fn (string $name) => $conn->fetchOne('SELECT LOWER(HEX(id)) FROM ld_opus_process WHERE name = ? AND active = 1', [$name]);
    $processes = array_values(array_filter([$proc('RIP'), $proc('Druck'), $proc('Laminieren')]));
    $check(count($processes) === 3, 'Aufbau: Prozesse RIP, Druck, Laminieren vorhanden', $processes);

    // --- 1. Wareneingang
    $goods = new class($lineItem, $processes) {
        public function __construct(private string $li, private array $p) {}
        public function getValues(): array { return ['path' => ['positionId' => str_repeat('b', 32), 'lineItemId' => $this->li, 'next' => 'production', 'processes' => $this->p, 'reason' => 'Ware von Comdatek']]; }
        public function getContext(): Context { return Context::createDefaultContext(); }
    };
    $pathSub->onGoodsReceived($goods);
    $jobIds = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$lineItem]);
    $jobs = $jobIds;
    $jobId = $jobIds[0] ?? '';
    $st = $stepsOf($jobId);
    $check(count($jobIds) === 1 && count($st) === 4 && $st[3]['code'] === 'shipping', 'Wareneingang → ein Job mit 3 Arbeitsschritten plus Verpackung', array_column($st, 'name'));
    $pathSub->onGoodsReceived($goods);
    $check(count($conn->fetchFirstColumn('SELECT 1 FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$lineItem])) === 1, 'Wareneingang doppelt → derselbe Job');
    $reason = $conn->fetchOne("SELECT reason FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'job.created'", [$jobId]);
    $check(is_string($reason) && str_contains($reason, 'Wareneingang in Ordo: Weiterverarbeitung (Ware von Comdatek)'), 'Protokoll job.created mit Grund', $reason);

    // --- F10: Stationstypen opus.station und opus.metrics
    $types = new class {
        public array $types = [];
        public array $offers = [];
        public function addType(array $t): void { $this->types[$t['key']] = $t; }
        public function addOffer(array $o): void { $this->offers[$o['key']] = $o; }
    };
    (new ReflectionClass(Lohndruckerei\Opus\Subscriber\OrdoPathSubscriber::class))->newInstanceWithoutConstructor()->onStationTypes($types);
    $check(isset($types->types['opus.station']) && ($types->types['opus.metrics']['kind'] ?? null) === 'overview'
        && $types->types['opus.metrics']['privileges'] === ['view' => ['ld_opus.metrics'], 'edit' => ['ld_opus.metrics']]
        && ($types->offers['opus.metrics']['typeKey'] ?? null) === 'opus.metrics', 'Stationstyp opus.metrics mit Vorschlag', $types->types['opus.metrics'] ?? null);

    // --- 2. collect
    $added = $collect($lineItem);
    $check(array_column($added, 'section') === ['production', 'production', 'production', 'shipping'] && array_unique(array_column($added, 'plugin')) === ['opus'], 'collect: 3× production, Verpackung unter shipping', array_column($added, 'section'));
    $check(array_column($added, 'state') === ['current', 'planned', 'planned', 'planned'], 'collect: RIP current, Rest planned', array_column($added, 'state'));
    $check($added[0]['key'] === 'opus:step:' . $st[0]['id'] && $added[0]['stationTypeKey'] === 'opus.station' && str_starts_with($added[0]['stationRef'] ?? '', 'opus.station:')
        && ($added[0]['problemHandler'] ?? null) === 'opus.problem', 'collect: key, stationTypeKey, stationRef, problemHandler', $added[0]);
    $plain = array_values(array_filter($added[0]['actions'], 'is_string'));
    $check($plain === ['forward', 'back', 'move', 'skip'] && $added[1]['actions'] === [], 'collect: Knöpfe nur am aktuellen Schritt', $added[0]['actions']);
    $check(array_column($added, 'skippable') === [true, true, true, false], 'collect: Verpackung nicht überspringbar', array_column($added, 'skippable'));

    // --- 3. forward
    $events = [];
    $e = $execute('forward', $added[0]['key'], $lineItem, null, null, 'proba');
    $check(!$e->handled && $e->error === null, 'execute für fremdes Plugin → keine Antwort');
    $e = $execute('forward', $added[0]['key'], $lineItem);
    $fin = array_values(array_filter($events, fn ($x) => $x->getName() === 'opus.step.finished'));
    $check($e->handled && $stepsOf($jobId)[0]['status'] === 'done' && count($fin) === 1 && $fin[0]->getEventId() === $prop($e, 'eventId'), 'forward → RIP done, opus.step.finished mit Ordos eventId', [$e->error, $names()]);
    $e2 = $execute('forward', $added[0]['key'], $lineItem);
    $check(!$e2->handled && is_string($e2->error), 'forward am alten Schritt → fail', $e2->error);

    // --- 4. skip
    $added = $collect($lineItem);
    $events = [];
    $e = $execute('skip', $current($added)['key'], $lineItem, null, 'Druck schon beim Lieferanten');
    $sk = array_values(array_filter($events, fn ($x) => $x->getName() === 'opus.step.skipped'));
    $check($e->handled && $stepsOf($jobId)[1]['status'] === 'skipped' && count($sk) === 1 && $sk[0]->getEventId() === $prop($e, 'eventId'), 'skip → Druck skipped, genau ein opus.step.skipped mit Ordos eventId', [$e->error, $names()]);
    $check($conn->fetchOne("SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'step.skipped'", [$jobId]) == 1, 'skip → ein Protokolleintrag in Opus');

    // --- 5. Anhalten durch Ordo, Datenprüfung, Neustart ab RIP
    $state($lineItem, 'on_hold', 'in_production');
    $lam = $stepsOf($jobId)[2];
    $check($lam['status'] === 'blocked' && $lam['block_reason_code'] === 'ordo_hold' && $lam['block_reason'] === 'In Ordo angehalten: Rückfrage Kunde', 'on_hold → Laminieren blocked ordo_hold', $lam);
    $state($lineItem, 'on_hold', 'in_production');
    $check($conn->fetchOne("SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'step.blocked'", [$jobId]) == 1, 'on_hold doppelt → nichts');
    try {
        $steps->unblock($lam['id'], 'blocked', null, $admin);
        $check(false, 'unblock bei ordo_hold → 409');
    } catch (OpusException $x) {
        $check($x->getErrorCode() === 'OPUS__STEP_BLOCKED_BY_ORDO', 'unblock bei ordo_hold → 409 OPUS__STEP_BLOCKED_BY_ORDO', $x->getErrorCode());
    }
    $added = $collect($lineItem);
    $check($current($added)['state'] === 'blocked' && !in_array('forward', $current($added)['actions'], true), 'collect: angehalten ohne forward', $current($added));
    $state($lineItem, 'artwork_check', 'on_hold');
    $lam = $stepsOf($jobId)[2];
    $check($lam['status'] === 'blocked' && $lam['block_reason'] === 'In Ordo angehalten: Wartet auf die Datenprüfung', 'artwork_check → Halt bleibt, Grund Datenprüfung', $lam);
    $events = [];
    $state($lineItem, 'released', 'awaiting_approval', str_repeat('c', 32));
    $after = $stepsOf($jobId);
    $cur = array_values(array_filter($after, fn ($s) => in_array($s['status'], ['waiting', 'in_progress', 'blocked'], true)))[0] ?? null;
    $check($after[2]['status'] === 'skipped' && $cur !== null && $cur['code'] === $after[0]['code'] && $cur['status'] === 'waiting', 'released mit afterArtworkRequest → frei, derselbe Job beginnt beim RIP', array_map(fn ($s) => $s['code'] . ':' . $s['status'], $after));
    $check(in_array('opus.step.unblocked', $names(), true) && in_array('opus.step.rerouted', $names(), true), 'Ereignisse unblocked und rerouted', $names());
    $n = count($stepsOf($jobId));
    $state($lineItem, 'released', 'awaiting_approval', str_repeat('c', 32));
    $check(count($stepsOf($jobId)) === $n, 'released doppelt → nichts');
    $check(count($conn->fetchFirstColumn('SELECT 1 FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$lineItem])) === 1, 'kein zweiter Job');

    // --- 6. Problem melden ohne Anhalten
    $added = $collect($lineItem);
    $curStep = substr($current($added)['key'], strlen('opus:step:'));
    $events = [];
    $ws = str_repeat('d', 32);
    $steps->block($curStep, 'waiting', 'material_missing', 'Rolle leer', $admin, null, false, $ws);
    $pr = array_values(array_filter($events, fn ($x) => $x->getName() === 'opus.step.problem_reported'));
    $v = $pr !== [] ? $pr[0]->getValues()['opus'] : [];
    $check($names() === ['opus.step.problem_reported'] && ($v['holdJob'] ?? null) === false && ($v['text'] ?? null) === 'Material fehlt: Rolle leer' && ($v['workspaceId'] ?? null) === $ws
        && ($v['blockReasonCode'] ?? null) === 'material_missing', 'holdJob false → nur opus.step.problem_reported mit holdJob, text, workspaceId', [$names(), $v]);
    $check($conn->fetchOne('SELECT status FROM ld_opus_job_step WHERE id = UNHEX(?)', [$curStep]) === 'waiting', 'holdJob false → Schritt bleibt wartend');

    // --- 7. move vorwärts auf die Verpackung, Verpackung nicht überspringen, forward an der Verpackung abgelehnt
    $added = $collect($lineItem);
    $pack = end($added);
    $e = $execute('move', $current($added)['key'], $lineItem, $pack['key'], 'Kunde braucht es sofort');
    $check($e->handled, 'move vorwärts auf die Verpackung', $e->error);
    $added = $collect($lineItem);
    $check($current($added)['key'] === $pack['key'] && $current($added)['skippable'] === false && !in_array('skip', $current($added)['actions'], true)
        && !in_array('forward', $current($added)['actions'], true), 'Verpackung current, ohne skip und ohne forward', $current($added));
    $e = $execute('skip', $pack['key'], $lineItem, null, 'egal');
    $check(!$e->handled && is_string($e->error), 'skip an der Verpackung → fail', $e->error);
    $check($logger->errors === [], 'keine Fehler im Logger', $logger->errors);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    if (is_string($lineItem)) {
        $jobs = [...$jobs, ...$conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$lineItem])];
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
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
