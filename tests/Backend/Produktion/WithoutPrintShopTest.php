<?php
// Shop-Test „Positionen ohne Druck“ (Benutzer 09.12., z. B. Abstandshalter SW10501): ordo.position.state_changed mit
// to released legt für eine Position ohne Druck (keine ldMensura.configuration, kein ldProba.required) mit Ziel intern
// einen Job an – Route nur bis zur Versand-Station („Verpackung“), Termin der Druckpositionen, Protokoll job.created mit
// Akteur Ordo. Kein Job bei Druckposition, Ziel extern, ohne Ordo-Dienst, anderem Status; idempotent, keine Dopplung
// durch eine spätere Proba-Freigabe. Druckjob und Job ohne Druck landen in derselben Sendungsgruppe. Akte, Stationsliste
// und Laufzettel-Daten funktionieren ohne Konfiguration. RoutingEngine::routeWithoutPrint auch ohne Versand-Station.
//
// Nimmt die echten Stationen und Prozesse (ändert sie nicht; nur der code der Versand-Station wird für einen Fall kurz
// umgestellt und im finally zurückgesetzt), setzt die Payloads zweier Positionen einer Bestellung ohne Job nur
// vorübergehend, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher) und räumt alles wieder ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/WithoutPrintShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=WithoutPrintShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Document\JobTicketData;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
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

// eigener Dispatcher: opus.*-Ereignisse mitschreiben, nichts geht an Ordo oder Flows
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder);
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, $dispatcher, $engine, $keeper);
$a = $c->get(ShipmentActionService::class);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $prop($a, 'container'), $prop($a, 'checklistResolver'));
(function () { $this->reportToVectura = false; })->call($actions); // keine echte Sendung bei Vectura

// Ordos Ziel je Position als Attrappe (lose wie der echte PositionTargetProvider)
$provider = new class() {
    public array $targets = [];
    public function forLineItem(string $lineItemId, Context $context): ?array { return $this->targets[$lineItemId] ?? null; }
};
$logger = new class() extends AbstractLogger {
    public array $errors = [];
    public function log($level, \Stringable|string $message, array $context = []): void { $this->errors[] = [$level, (string) $message, isset($context['exception']) ? $context['exception']->getMessage() : null]; }
};
$subscriber = fn (?object $p) => new OrdoPositionSubscriber($c->get(StepService::class), $c->get(Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry::class), $logger, $jobService, $conn, $p);
$event = fn (string $lineItemId, string $to, string $orderId) => new class($lineItemId, $to, $orderId) {
    public function __construct(private string $li, private string $to, private string $order) {}
    public function getValues(): array { return ['position' => ['positionId' => str_repeat('a', 32), 'lineItemId' => $this->li, 'orderId' => $this->order, 'from' => 'awaiting_payment', 'to' => $this->to, 'reason' => 'Zahlung eingegangen', 'actor' => 'system']]; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$groupsBefore = $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id');
$payloads = []; $jobs = []; $parked = null;
$jobsOf = fn (string $li) => $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$li]);

try {
    // --- Routing: nur der Prozess der Versand-Station, an genau dieser Station
    $shipping = $conn->fetchAssociative("SELECT LOWER(HEX(s.id)) id, s.short_name, LOWER(HEX(s.process_id)) pid FROM ld_opus_station s WHERE s.code = 'shipping'");
    if ($shipping === false) {
        throw new RuntimeException('keine Versand-Station (code shipping) im Shop');
    }
    $route = $engine->routeWithoutPrint(RoutingInput::fromConfiguration(null, 3, false));
    $check(count($route['steps']) === 1 && $route['steps'][0]['stationId'] === $shipping['id'] && $route['steps'][0]['processId'] === $shipping['pid']
        && $route['rules'] === [] && $route['priority'] === 0 && $route['steps'][0]['origin']['type'] === 'route',
        'routeWithoutPrint: ein Schritt an der Versand-Station (' . $shipping['short_name'] . '), keine Regeln', $route['steps']);
    $check($engine->routeWithoutPrint(RoutingInput::fromConfiguration(null, 3, true))['priority'] === JobService::EXPRESS_PRIORITY, 'routeWithoutPrint: Express → Priorität 10');
    $full = $engine->route(RoutingInput::fromConfiguration(null, 3, false));
    $check(count($full['steps']) > 1, 'zum Vergleich: normale Route ohne Konfiguration hat mehr Schritte (' . implode(' → ', array_column($full['steps'], 'shortName')) . ')');

    // ohne Versand-Station: letzter aktiver Pflichtprozess
    $conn->executeStatement("UPDATE ld_opus_station SET code = 'zo_parked_shipping' WHERE id = UNHEX(?)", [$shipping['id']]);
    $parked = $shipping['id'];
    $lastRequired = $conn->fetchOne("SELECT LOWER(HEX(id)) FROM ld_opus_process WHERE active = 1 AND mode = 'required' ORDER BY position DESC, name DESC LIMIT 1");
    $fallback = $engine->routeWithoutPrint(RoutingInput::fromConfiguration(null, 1, false));
    $check(count($fallback['steps']) === 1 && $fallback['steps'][0]['processId'] === $lastRequired, 'ohne Versand-Station: letzter aktiver Pflichtprozess', $fallback['steps']);
    $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parked]);
    $parked = null;

    // --- Bestellung mit zwei Positionen ohne Job: Pos. 1 mit Druck (Mensura, Termin), Pos. 2 ohne Druck (kein Termin)
    $orderId = $conn->fetchOne("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 1", [Defaults::LIVE_VERSION]);
    if (!is_string($orderId)) {
        throw new RuntimeException('keine Bestellung mit zwei Positionen ohne Job im Shop');
    }
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2", [$orderId, Defaults::LIVE_VERSION]);
    foreach ($items as $row) {
        $payloads[$row['id']] = $row['payload'];
    }
    [$print, $plain] = [$items[0]['id'], $items[1]['id']];
    $base = fn (string $id) => array_diff_key(is_string($payloads[$id]) ? (json_decode($payloads[$id], true) ?: []) : [], ['ldMensura' => 1, 'ldProba' => 1, 'ldDeliveryDate' => 1]);
    $setPayload = fn (string $id, array $p) => $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($p), $id, Defaults::LIVE_VERSION]);
    $setPayload($print, $base($print) + ['ldDeliveryDate' => '2026-12-21', 'ldMensura' => ['schema' => 1, 'calculation' => 'zo-calc', 'configuration' => ['zo' => true],
        'material' => ['id' => str_repeat('0', 32), 'key' => 'zo-folie', 'name' => 'ZO Folie'], 'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1, 'options' => []]]);
    $setPayload($plain, $base($plain) + ['ldDeliveryDate' => null]);
    $sub = $subscriber($provider);
    $provider->targets = [$print => ['internal' => true], $plain => ['internal' => true]];

    // --- kein Job: anderer Status, Druckposition, Ziel extern, Ziel offen, ohne Ordo-Dienst, Proba-Pflicht
    $sub->onStateChanged($event($plain, 'in_production', $orderId));
    $check($jobsOf($plain) === [], 'to in_production → kein Job');
    $sub->onStateChanged($event($print, 'released', $orderId));
    $check($jobsOf($print) === [], 'Druckposition (ldMensura.configuration) → kein Job über Ordo');
    $provider->targets[$plain] = ['internal' => false];
    $sub->onStateChanged($event($plain, 'released', $orderId));
    $check($jobsOf($plain) === [], 'Ziel Lieferant → kein Job');
    unset($provider->targets[$plain]);
    $sub->onStateChanged($event($plain, 'released', $orderId));
    $check($jobsOf($plain) === [], 'Ziel offen → kein Job');
    $subscriber(null)->onStateChanged($event($plain, 'released', $orderId));
    $check($jobsOf($plain) === [], 'ohne Ordos PositionTargetProvider → kein Job');
    $provider->targets[$plain] = ['internal' => true];
    $setPayload($plain, $base($plain) + ['ldProba' => ['required' => true]]);
    $sub->onStateChanged($event($plain, 'released', $orderId));
    $check($jobsOf($plain) === [], 'ldProba.required → kein Job über Ordo');
    $check(OrdoPositionSubscriber::requiresArtwork(['ldMensura' => ['calculation' => 'x']]) === false && OrdoPositionSubscriber::requiresArtwork([]) === false
        && OrdoPositionSubscriber::requiresArtwork(['ldProba' => ['required' => 'ja']]) === false, 'requiresArtwork wie Ordo: nur configuration-Array oder required true');
    $setPayload($plain, $base($plain));
    $check($events === [] && $logger->errors === [], 'bis hier keine Ereignisse, keine Fehler', [array_map(fn ($e) => $e->getName(), $events), $logger->errors]);

    // --- Job ohne Druck: allein in der Bestellung (wie eine Bestellung nur aus Artikeln ohne Druck)
    $sub->onStateChanged($event($plain, 'released', $orderId));
    $jobs = [...$jobs, ...$jobsOf($plain)];
    $check(count($jobsOf($plain)) === 1 && $logger->errors === [], 'released, ohne Druck, intern → ein Job', $logger->errors);
    $plainJob = $jobsOf($plain)[0] ?? '';
    $row = $conn->fetchAssociative('SELECT configuration, due_at, kind, status, route, LOWER(HEX(shipment_group_id)) g FROM ld_opus_job WHERE id = UNHEX(?)', [$plainJob]);
    $stepRows = $conn->fetchAllAssociative('SELECT LOWER(HEX(station_id)) sid, status, ready_at FROM ld_opus_job_step WHERE job_id = UNHEX(?) ORDER BY position', [$plainJob]);
    $check($row['configuration'] === null && $row['kind'] === null && $row['status'] === 'waiting' && count($stepRows) === 1 && $stepRows[0]['sid'] === $shipping['id'],
        'Job: keine Konfiguration, ein Schritt an der Versand-Station', [$row, $stepRows]);
    $check(json_decode($row['route'], true)['type'] === 'standard' && json_decode($row['route'], true)['rules'] === [], 'Route-Schnappschuss standard, ohne Regeln', $row['route']);
    $check(str_starts_with((string) $row['due_at'], '2026-12-2'), 'Termin aus der Druckposition der Bestellung (21.12., Berlin)', $row['due_at']);
    $log = $conn->fetchAssociative("SELECT actor_type, actor_name, reason, new_value FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'job.created'", [$plainJob]);
    $check($log['actor_type'] === 'integration' && $log['actor_name'] === 'Ordo' && str_starts_with((string) $log['reason'], 'Freigabe in Ordo: Artikel ohne Druck')
        && json_decode($log['new_value'], true)['route'] === [$shipping['short_name']], 'Protokoll job.created: Ordo, Grund, Route', $log);
    $names = array_map(fn ($e) => $e->getName(), $events);
    $check(count(array_keys($names, OpusStepEvent::JOB_CREATED)) === 1, 'opus.job.created genau einmal', $names);
    $check($row['g'] !== '' && $row['g'] !== null, 'Job in einer Sendungsgruppe');
    $view = $actions->view($orderId, $admin);
    $alone = array_values(array_filter($view['groups'], fn ($g) => in_array($plainJob, array_column($g['jobs'], 'jobId'), true)))[0] ?? null;
    $check(($alone['status'] ?? null) === 'ready' && in_array('finish', $alone['allowedActions'] ?? [], true), 'allein: Gruppe ready, „Versand fertig“ möglich', $alone);

    // idempotent; spätere Proba-Freigabe nimmt denselben Job
    $events = [];
    $check($sub->releasedWithoutPrint($event($plain, 'released', $orderId)->getValues()['position'], Context::createDefaultContext()) === $plainJob && $events === [], 'zweite Freigabe → derselbe Job, keine Ereignisse');
    $sameJob = $c->get(ArtworkHandoverService::class)->released(['target' => 'opus', 'lineItemId' => $plain, 'files' => []], Context::createDefaultContext());
    $check($sameJob === $plainJob && count($jobsOf($plain)) === 1, 'Proba-Freigabe danach → derselbe Job, kein zweiter');

    // --- Druckjob derselben Bestellung (normaler Weg) → dieselbe Sendungsgruppe
    $events = [];
    $printJob = $jobService->createForLineItem($print, Context::createDefaultContext(), 'ZO Test', 'Test ohne Druck');
    $jobs[] = $printJob;
    $groups = $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, LOWER(HEX(shipment_group_id)) g FROM ld_opus_job WHERE id IN (UNHEX(?), UNHEX(?))', [$plainJob, $printJob]);
    $gids = array_unique(array_column($groups, 'g'));
    $check(count($gids) === 1 && $gids[0] !== null, 'Druckjob und Job ohne Druck in derselben Sendungsgruppe', $groups);
    $grp = $groupReader->group($gids[0], true);
    $check(($grp['status'] ?? null) === 'collecting', 'Gruppe wartet auf den Druckjob (collecting)', $grp['status'] ?? null);

    // --- Akte, Stationsliste, Laufzettel-Daten ohne Konfiguration
    $job = $reader->job($plainJob, $admin);
    $check($job['jobNumber'] !== '' && count($job['steps']) === 1 && $job['steps'][0]['station']['id'] === $shipping['id'], 'Akte lesbar, ein Schritt', array_keys($job));
    $queue = $reader->queue($shipping['id'], [], $admin);
    $inQueue = array_filter($queue['waiting'], fn ($i) => str_contains(json_encode($i), $plainJob));
    $check($inQueue !== [], 'Job in der Liste der Versand-Station (wartet)', array_map(fn ($i) => $i['jobNumber'] ?? null, $queue['waiting']));
    $ticket = JobTicketData::build($job, null, null, 'de-DE', new \DateTimeImmutable());
    $check(is_array($ticket['configuration'] ?? null), 'Laufzettel-Daten ohne Konfiguration', array_keys($ticket));
    $td = $c->get(\Lohndruckerei\Opus\Document\JobTicketRenderer::class)->data($plainJob, 'de-DE', $admin);
    $check(is_array($td), 'JobTicketRenderer::data ohne Konfiguration');
    $check($logger->errors === [], 'keine Fehler im Logger', $logger->errors);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    if ($parked !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parked]);
    }
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach (array_keys($payloads) as $id) {
        $jobs = [...$jobs, ...$jobsOf($id)];
    }
    foreach (array_unique($jobs) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $before = array_column($groupsBefore, 'id');
    foreach ($conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)') as $id) {
        if (!in_array($id, $before, true)) {
            $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
        }
    }
    $check($conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_shipment_group ORDER BY id') === $groupsBefore, 'Sendungsgruppen wie vorher');
    $check((int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE code = 'shipping'") === 1, 'Versand-Station wieder mit code shipping');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher');
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
