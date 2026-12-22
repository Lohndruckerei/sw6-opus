<?php
// Shop-Test „außerhalb von Opus versendet“ (Probedurchlauf 09.12., Bestellung 260144, Entscheidung „Weg b“): Meldet Ordo
// ordo.position.state_changed mit to shipped/delivered, schließt Opus den offenen normalen Job der Position: offene Schritte
// skipped (Grund „Außerhalb von Opus versendet“, Akteur Ordo; Warnung bei offenen Schritten vor der Versand-Station),
// job.finished. Andere Jobs der Bestellung bleiben unberührt. Idempotent, auch nach „Fertig“ an der Verpackung. Gilt für Jobs mit und ohne Druck.
//
// Nimmt die echten Stationen und Prozesse (ändert sie nicht), setzt die Payloads zweier Positionen einer Bestellung ohne
// Job nur vorübergehend, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher, keine Vectura-Sendung) und räumt ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/ShippedElsewhereShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=ShippedElsewhereShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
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
$engine = $c->get(RoutingEngine::class);

// eigener Dispatcher: opus.*-Ereignisse mitschreiben, nichts geht an Ordo oder Flows
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder();
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, $dispatcher, $engine);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $builder);

// Ordos Ziel je Position als Attrappe (lose wie der echte PositionTargetProvider)
$provider = new class() {
    public array $targets = [];
    public function forLineItem(string $lineItemId, Context $context): ?array { return $this->targets[$lineItemId] ?? null; }
};
$logger = new class() extends AbstractLogger {
    public array $errors = [];
    public function log($level, \Stringable|string $message, array $context = []): void { $this->errors[] = [$level, (string) $message, isset($context['exception']) ? $context['exception']->getMessage() : null]; }
};
$subscriber = fn (?object $p) => new OrdoPositionSubscriber($steps, $logger, $jobService, $conn, $p);
$event = fn (string $lineItemId, string $to, string $orderId, string $from = 'ready_to_ship') => new class($lineItemId, $to, $orderId, $from) {
    public function __construct(private string $li, private string $to, private string $order, private string $from) {}
    public function getValues(): array { return ['position' => ['positionId' => str_repeat('a', 32), 'lineItemId' => $this->li, 'orderId' => $this->order, 'from' => $this->from, 'to' => $this->to, 'reason' => 'Versand gemeldet', 'actor' => 'Lisa Versand']]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$payloads = []; $jobs = [];
$jobsOf = fn (string $li) => $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$li]);
$names = function () use (&$events): array { return array_map(fn ($e) => $e->getName() . ':' . $e->getJobId(), $events); };
$logs = fn (string $jobId) => $conn->fetchAllAssociative('SELECT action, actor_type, actor_name, reason, old_value FROM ld_opus_log WHERE job_id = UNHEX(?) ORDER BY created_at, action', [$jobId]);
$row = fn (string $jobId) => $conn->fetchAssociative('SELECT status, finished_at FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);
$stepsOf = fn (string $jobId) => $conn->fetchAllAssociative('SELECT s.status, s.skip_reason, st.code FROM ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id WHERE s.job_id = UNHEX(?) ORDER BY s.position', [$jobId]);

try {
    $orderId = $conn->fetchOne("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if (!is_string($orderId)) {
        throw new RuntimeException('keine Bestellung mit zwei Positionen ohne Job im Shop');
    }
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2", [$orderId, Defaults::LIVE_VERSION]);
    foreach ($items as $r) {
        $payloads[$r['id']] = $r['payload'];
    }
    [$print, $plain] = [$items[0]['id'], $items[1]['id']];
    $base = fn (string $id) => array_diff_key(is_string($payloads[$id]) ? (json_decode($payloads[$id], true) ?: []) : [], ['ldMensura' => 1, 'ldProba' => 1, 'ldDeliveryDate' => 1]);
    $setPayload = fn (string $id, array $p) => $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($p), $id, Defaults::LIVE_VERSION]);
    $setPayload($print, $base($print) + ['ldDeliveryDate' => '2026-12-21', 'ldMensura' => ['schema' => 1, 'calculation' => 'zv-calc', 'configuration' => ['zv' => true],
        'material' => ['id' => str_repeat('0', 32), 'key' => 'zv-folie', 'name' => 'ZV Folie'], 'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1, 'options' => []]]);
    $setPayload($plain, $base($plain));
    $sub = $subscriber($provider);
    $provider->targets = [$plain => ['internal' => true]];

    // --- 1. Job ohne Druck allein → in Ordo versendet
    $sub->onStateChanged($event($plain, 'released', $orderId));
    $plainJob = $jobsOf($plain)[0] ?? '';
    $jobs[] = $plainJob;
    $check($plainJob !== '' && $row($plainJob)['status'] === 'waiting', 'Aufbau: Job ohne Druck');
    $sub->onStateChanged($event($plain, 'in_production', $orderId));
    $check($row($plainJob)['status'] === 'waiting', 'to in_production → nichts');
    $events = [];
    $sub->onStateChanged($event($plain, 'shipped', $orderId));
    $r = $row($plainJob);
    $st = $stepsOf($plainJob);
    $check($r['status'] === 'done' && $r['finished_at'] !== null, 'shipped → Job fertig', $r);
    $check(count($st) === 1 && $st[0]['status'] === 'skipped' && $st[0]['skip_reason'] === 'Außerhalb von Opus versendet (in Ordo: Lisa Versand)', 'Versand-Schritt skipped, Grund ohne Warnung', $st);
    $l = array_column($logs($plainJob), null, 'action');
    $check(($l['step.skipped']['actor_type'] ?? null) === 'integration' && $l['step.skipped']['actor_name'] === 'Ordo' && json_decode($l['step.skipped']['old_value'], true) === ['status' => 'waiting']
        && ($l['job.finished']['actor_name'] ?? null) === 'Ordo', 'Protokoll step.skipped, job.finished mit Akteur Ordo', array_keys($l));
    $check($names() === ['opus.step.skipped:' . $plainJob, 'opus.job.finished:' . $plainJob], 'Ereignisse step.skipped, job.finished', $names());

    // --- 2. idempotent: noch einmal shipped, dann delivered
    $events = [];
    $n = count($logs($plainJob));
    $sub->onStateChanged($event($plain, 'shipped', $orderId));
    $sub->onStateChanged($event($plain, 'delivered', $orderId));
    $check($events === [] && count($logs($plainJob)) === $n && $logger->errors === [], 'erneut shipped/delivered → nichts', [$names(), $logger->errors]);

    // --- 3. Druckjob, noch vor dem Druck, zusammen mit einem neuen Job ohne Druck → Druckposition außerhalb versendet
    $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$plainJob]);
    $sub->onStateChanged($event($plain, 'released', $orderId));
    $plainJob = $jobsOf($plain)[0] ?? '';
    $jobs[] = $plainJob;
    $printJob = $jobService->createForLineItem($print, Context::createDefaultContext(), 'ZV Test', 'Test außerhalb versendet');
    $jobs[] = $printJob;
    // 3a. nie versandbereit (Paketschein zu früh): nichts abschließen, aktuellen Schritt anhalten
    $events = [];
    $sub->onStateChanged($event($print, 'shipped', $orderId, 'in_production'));
    $st = $stepsOf($printJob);
    $blocked = array_values(array_filter($st, fn ($s) => $s['status'] === 'blocked'));
    $why = $conn->fetchAssociative("SELECT block_reason, block_reason_code FROM ld_opus_job_step WHERE job_id = UNHEX(?) AND status = 'blocked'", [$printJob]);
    $check(!in_array($row($printJob)['status'], ['done', 'cancelled'], true) && count($blocked) === 1 && array_filter($st, fn ($s) => $s['status'] === 'skipped') === []
        && $names() === ['opus.step.blocked:' . $printJob], 'shipped aus in_production → Job bleibt offen, ein Schritt angehalten', [$row($printJob), $st, $names()]);
    $check(($why['block_reason_code'] ?? null) === 'other' && str_starts_with((string) $why['block_reason'], 'Als versendet gemeldet (in Ordo: Lisa Versand)'), 'Sperrgrund nennt Versand und Akteur', $why);
    $events = [];
    $sub->onStateChanged($event($print, 'shipped', $orderId, 'in_production'));
    $sub->onStateChanged($event($print, 'delivered', $orderId, 'shipped'));
    $check($events === [] && !in_array($row($printJob)['status'], ['done', 'cancelled'], true), 'erneut shipped, dann delivered aus shipped → nichts', $names());

    // 3b. von Hand versandbereit gesetzt, dann versendet: wie bisher schließen
    $events = [];
    $sub->onStateChanged($event($print, 'delivered', $orderId));
    $st = $stepsOf($printJob);
    $open = array_filter($st, fn ($s) => $s['status'] !== 'skipped');
    $warned = array_filter($st, fn ($s) => str_contains((string) $s['skip_reason'], 'Achtung: Schritt war noch offen'));
    $check($row($printJob)['status'] === 'done' && $open === [] && count($warned) === count($st) - 1
        && !str_contains((string) array_values(array_filter($st, fn ($s) => $s['code'] === 'shipping'))[0]['skip_reason'], 'Achtung'), 'delivered → alle Schritte skipped, Warnung nur vor der Versand-Station', $st);
    $check($names() !== [] && in_array('opus.job.finished:' . $printJob, $names(), true) && array_filter($names(), fn ($n) => str_ends_with($n, $plainJob)) === []
        && $row($plainJob)['status'] === 'waiting', 'Ereignisse nur zum Druckjob, Job ohne Druck unberührt', $names());

    // --- 4. erst „Fertig“ an der Verpackung, danach shipped aus Ordo → nichts doppelt
    $packing = $reader->job($plainJob, $admin)['steps'][0];
    $ticks = array_map(fn ($i) => ['key' => $i['key'], 'ok' => true], $packing['checklist']['items'] ?? []);
    $steps->finish($packing['id'], 'waiting', null, $admin, $ticks);
    $check($row($plainJob)['status'] === 'done', 'Fertig an der Verpackung → Job fertig');
    $events = [];
    $n = count($logs($plainJob));
    $sub->onStateChanged($event($plain, 'shipped', $orderId));
    $check($events === [] && count($logs($plainJob)) === $n && $stepsOf($plainJob)[0]['status'] === 'done', 'shipped nach Fertig → nichts, Schritt bleibt done');
    $check($logger->errors === [], 'keine Fehler im Logger', $logger->errors);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach (array_keys($payloads) as $id) {
        $jobs = [...$jobs, ...$jobsOf($id)];
    }
    foreach (array_unique(array_filter($jobs)) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher');
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
