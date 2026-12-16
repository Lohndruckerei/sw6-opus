<?php
// Shop-Test „Sammelformen“ (Vertrag 0.21, E7): zwei Positionen einer Bestellung (500 Stück 80×80 und 1000 Stück 100×100, gleiche
// Folie, gleiches Laminat) laufen als Sammelform gemeinsam durch RIP und Druck und werden an der Verpackung wieder einzeln
// gearbeitet. Geprüft: Vorschläge (gleiche Bestellung, Material, Laminat), Bilden (Nummer SF_<Best.-Nr.>, Anteile nach Fläche,
// Summe 1, Protokoll gang.joined), Regeln (fremde Bestellung, ein Job, Verpackung), gemeinsamer Start/Fertig mit Revision
// (409 GANG_CHANGED), gang.joint in den Ereignissen, angehaltenes Mitglied (409 GANG_MEMBER_BLOCKED), Ordos forward
// (ganze Sammelform, nur Ordos Position trägt Ordos eventId), Verpackung je Position, Schließen nach dem letzten Job, Lösen
// (bei < 2 aufgelöst), Auflösen, automatisches Verlassen beim Abbruch, Laufzettel-Daten und Status für Ordo.
// Testtag 15.12. (A6), ab 0.27: andere Weiterverarbeitung (Prozesse hinter dem RIP) → gemeinsamer Vorschlag, Bilden mit Hinweis.
// 0.25 „über Bestellungen“: Vorschlag über zwei Bestellungen (nach Termin sortiert, orders[]), Bilden mit Nummer SF_<Leit-Nr>+,
// Hinzufügen aus einer anderen Bestellung ohne 422, Termin- und Express-Warnung, Laufzettel mit Bestellung/Kunde/Termin je Mitglied.
// 0.26 „je Station“: RIP und Druck mit gangs; RIP vorübergehend ohne gangs → Kandidaten leer, Bilden und Hinzufügen 422 (Pfad stationId).
// Legt eigene Prozesse, Stationen, eine Regel und vier Jobs auf zwei Bestellungen an (Präfix ZG), setzt die
// Mensura-Konfiguration nur vorübergehend in die Payloads, löst keine opus.*-Ereignisse im Shop aus (eigener Dispatcher)
// und räumt alles wieder ab. Eine schon vorhandene Versand-Station wird für die Dauer des Tests zurückgestellt.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/GangShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=GangShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Document\JobTicketData;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\ArtworkExchangeService;
use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\OutboxProbe;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Subscriber\GangSubscriber;
use Lohndruckerei\Opus\Subscriber\OrdoPathSubscriber;
use Psr\Log\AbstractLogger;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\Uuid\Uuid;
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
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$ruleService = $c->get(RoutingRuleService::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$gangReader = $c->get(GangReader::class);

// Ausgangskorb an (Stub): keine Sendungsgruppen, die Verpackung ist ein gewöhnlicher Schritt je Position
$stubContainer = new Container();
$stubContainer->set(OutboxProbe::SERVICE, new class() { public function isActive(?string $salesChannelId = null): bool { return true; } });
$probe = new OutboxProbe($stubContainer, $conn, $newLogger());

// eigener Dispatcher: alle opus.*-Ereignisse mitschreiben, nichts geht an Ordo, Vectura oder Flows; GangSubscriber hört mit
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader, $gangReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder, null, $probe);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$actorResolver = $prop($o, 'actorResolver');
$jobService = new JobService($c->get('ld_opus_job.repository'), $actorResolver, $conn, $dispatcher, $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class), $keeper);
$gangs = new GangService($conn, $gangReader, $steps, $builder, $actorResolver, $prop($o, 'stationAccess'), $dispatcher);
$subLog = $newLogger();
$dispatcher->addSubscriber(new GangSubscriber($gangs, $gangReader, $subLog));
$path = new OrdoPathService($conn, $reader, $steps, $builder, $c->get(DefinitionInstanceRegistry::class), $jobService, $actorResolver, $probe, $gangs, $gangReader);
$pathSub = new OrdoPathSubscriber($path, $newLogger());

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
$execute = function (string $action, string $stepKey, string $lineItemId, string $eventId) use ($pathSub, $positionId, $admin) {
    $e = new class($action, $stepKey, ['positionId' => $positionId, 'lineItemId' => $lineItemId], $eventId, $admin) {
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
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZG %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, code, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZG%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZG %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) id, status, revision FROM ld_opus_gang ORDER BY id'),
];
$before = $foreign();
$gangsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_gang');

$st = []; $pr = []; $jobs = []; $payloads = []; $parkedShipping = null;
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$stepOf = fn (string $jobId, string $short) => $stepAt($reader->job($jobId, $admin), $short);
$named = function (string $name, ?string $jobId = null) use (&$events): array {
    return array_values(array_filter($events, fn ($e) => $e->getName() === $name && ($jobId === null || $e->getJobId() === $jobId)));
};
$opus = fn (OpusStepEvent $e) => $e->getValues()['opus'];
$logs = fn (string $jobId, string $action) => $conn->fetchAllAssociative('SELECT action, old_value, new_value FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = ? ORDER BY created_at', [$jobId, $action]);
$lineItem = fn (string $jobId) => (string) $conn->fetchOne('SELECT LOWER(HEX(order_line_item_id)) FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);
$tick = fn (array $step) => array_values(array_map(fn ($i) => ['key' => $i['key'], 'ok' => true], $step['checklist']['items'] ?? []));
$gangRow = fn (string $gangId) => $conn->fetchAssociative('SELECT number, status, revision FROM ld_opus_gang WHERE id = UNHEX(?)', [$gangId]);

try {
    // --- Aufbau: Prozesse RIP, Druck, Verpackung; Stationen; Versand-Station (Code shipping); Regel
    $parked = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id FROM ld_opus_station WHERE code = 'shipping'");
    if ($parked !== false) {
        $parkedShipping = $parked['id'];
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zg_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['rip' => 'ZG RIP', 'druck' => 'ZG Druck', 'vers' => 'ZG Verpackung'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9700 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['rip'] = $stations->create(['name' => 'ZG RIP', 'shortName' => 'ZGRP', 'position' => 9700, 'processId' => $pr['rip'], 'gangs' => true], $admin)['id'];
    $st['druck'] = $stations->create(['name' => 'ZG Druck', 'shortName' => 'ZGDR', 'position' => 9710, 'processId' => $pr['druck'], 'gangs' => true], $admin)['id'];
    $st['vers'] = $stations->create(['name' => 'ZG Verpackung', 'shortName' => 'ZGVS', 'position' => 9720, 'processId' => $pr['vers'], 'shipping' => true], $admin)['id'];
    $ruleService->create(['name' => 'ZG Sammelform', 'description' => 'Test 0.21', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zg_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['rip']], ['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['vers']]]], $admin);

    $orders = $conn->fetchFirstColumn("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?)
          AND (SELECT COUNT(*) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL) >= 2
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_id = o.id)
        ORDER BY o.order_number DESC LIMIT 2", [Defaults::LIVE_VERSION]);
    // Nach dem Neuaufbau (15.12.) gibt es keine Bestellung mit zwei Positionen: dann zwei Testbestellungen kopieren
    // (direkt per SQL, ohne Ereignisse; Nummer ZG-…, im finally wieder gelöscht).
    if (count($orders) < 2) {
        $copy = function (string $table, array $set) use ($conn): void {
            $cols = $conn->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                AND EXTRA NOT LIKE '%GENERATED%' AND EXTRA NOT LIKE '%auto_increment%' ORDER BY ORDINAL_POSITION", [$table]);
            $select = array_map(fn ($c) => array_key_exists($c, $set) ? $set[$c] : '`' . $c . '`', $cols);
            $conn->executeStatement(sprintf('INSERT INTO `%s` (`%s`) SELECT %s FROM `%s` WHERE %s', $table, implode('`, `', $cols), implode(', ', $select), $table, $set['__where']));
        };
        $src = $conn->fetchAssociative("SELECT LOWER(HEX(o.id)) AS id, (SELECT LOWER(HEX(oli.id)) FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id
                AND oli.type = 'product' AND oli.parent_id IS NULL ORDER BY oli.position LIMIT 1) AS item
            FROM `order` o WHERE o.version_id = UNHEX(?) HAVING item IS NOT NULL ORDER BY o.created_at DESC LIMIT 1", [Defaults::LIVE_VERSION]);
        if ($src === false) {
            throw new RuntimeException('keine Bestellung mit Position im Shop');
        }
        $clonedOrders = [];
        foreach ([1, 2] as $n) {
            $oid = Uuid::randomHex();
            $copy('order', ['id' => 'UNHEX(' . $conn->quote($oid) . ')', 'order_number' => $conn->quote('ZG-' . $n . '-' . substr($oid, 0, 6)), 'deep_link_code' => $conn->quote('zg' . substr($oid, 0, 30)), 'primary_order_delivery_id' => 'NULL', 'primary_order_transaction_id' => 'NULL',
                '__where' => 'id = UNHEX(' . $conn->quote($src['id']) . ') AND version_id = UNHEX(' . $conn->quote(Defaults::LIVE_VERSION) . ')']);
            foreach ([1, 2] as $pos) {
                $copy('order_line_item', ['id' => 'UNHEX(' . $conn->quote(Uuid::randomHex()) . ')', 'order_id' => 'UNHEX(' . $conn->quote($oid) . ')', 'position' => (string) $pos,
                    '__where' => 'id = UNHEX(' . $conn->quote($src['item']) . ') AND version_id = UNHEX(' . $conn->quote(Defaults::LIVE_VERSION) . ')']);
            }
            $clonedOrders[] = $oid;
        }
        $orders = $clonedOrders;
        echo 'Testbestellungen kopiert: ' . implode(', ', array_map($orderNumberOf = fn ($id) => (string) $conn->fetchOne('SELECT order_number FROM `order` WHERE id = UNHEX(?)', [$id]), $orders)) . PHP_EOL;
    }
    $orderNumber = fn (string $orderId) => (string) $conn->fetchOne('SELECT order_number FROM `order` WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$orderId, Defaults::LIVE_VERSION]);
    // je Position: [Breite, Höhe, Stück, Laminat]
    $make = function (string $orderId, array $specs) use ($conn, &$payloads, &$jobs, $jobService): array {
        $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 2", [$orderId, Defaults::LIVE_VERSION]);
        $ids = [];
        foreach ($items as $i => $row) {
            [$w, $h, $qty, $laminate] = $specs[$i];
            $payloads[$row['id']] = $row['payload'];
            $payload = is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
            $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zg-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zg-folie', 'name' => 'ZG Folie weiß'],
                'format' => ['width' => $w, 'height' => $h, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
                'area' => ['total' => round($w * $h * $qty / 1_000_000, 4)],
                'options' => [['group' => 'zg_test', 'groupName' => 'ZG Test', 'value' => 'ja', 'valueName' => 'ja'],
                    ['group' => 'laminat', 'groupName' => 'Laminat', 'value' => $laminate, 'valueName' => 'Laminat ' . $laminate]]];
            $payload['ldDeliveryDate'] = '2026-12-22';
            $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $row['id'], Defaults::LIVE_VERSION]);
            $jobs[] = $ids[] = $jobService->createForLineItem($row['id'], Context::createDefaultContext(), 'ZG Test', 'Test Sammelform');
            // Schritte der Standard-Route gelten als erledigt; getestet wird ZG RIP → ZG Druck → ZG Verpackung
            $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
                WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZG%'", [end($ids)]);
            $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [end($ids)]);
        }

        return $ids;
    };

    // Bestellung A: 500 Stück 80×80 (3,2 m²) und 1000 Stück 100×100 (10 m²), Folie und Laminat gleich
    [$a1, $a2] = $make($orders[0], [[80, 80, 500, 'matt'], [100, 100, 1000, 'matt']]);
    // Bestellung B: gleiche Folie, eine Position mit anderem Laminat
    [$b1, $b2] = $make($orders[1], [[80, 80, 500, 'matt'], [50, 50, 200, 'glanz']]);
    $numA = $orderNumber($orders[0]);
    $numB = $orderNumber($orders[1]);

    // --- 1. Vorschläge am RIP (0.25: über Bestellungen; A1, A2 und B1 passen, B2 hat anderes Laminat)
    $cand = $gangs->candidates($st['rip'], $admin);
    $sugA = array_values(array_filter($cand['suggestions'], fn ($s) => in_array($a1, array_column($s['jobs'], 'jobId'), true)))[0] ?? null;
    $sugIds = array_column($sugA['jobs'] ?? [], 'jobId');
    sort($sugIds);
    $want = [$a1, $a2, $b1];
    sort($want);
    $check($sugA !== null && $sugIds === $want && $sugA['material']['key'] === 'zg-folie' && $sugA['laminate']['key'] === 'laminat:matt' && abs($sugA['areaSqm'] - 16.4) < 0.0001,
        'Vorschlag am RIP über beide Bestellungen: A1, A2, B1, Folie, Laminat matt, 16,4 m²', $sugA);
    $check($sugA !== null && !str_contains($sugA['key'], $orders[0]) && !str_contains($sugA['key'], $orders[1]) && count($sugA['orders'] ?? []) === 2
        && ($sugA['orders'][0]['id'] ?? null) === $sugA['order']['id'] && array_sum(array_column($sugA['orders'], 'jobCount')) === 3,
        'Vorschlag: Schlüssel ohne Bestellung, orders[] mit beiden Bestellungen, Leitbestellung zuerst', [$sugA['key'] ?? null, $sugA['orders'] ?? null]);
    $inB2 = array_values(array_filter($cand['suggestions'], fn ($s) => in_array($b2, array_column($s['jobs'], 'jobId'), true)));
    $check($inB2 === [], 'B2: anderes Laminat → in keinem Vorschlag', $inB2);

    // --- 1b. Testtag 15.12. (A6), ab 0.27 nur Hinweis. A2 läuft vorübergehend ohne Druck weiter (Schritt übersprungen),
    // A1 mit Druck: trotzdem gemeinsamer Vorschlag, Bilden mit Hinweis; Probe-Sammelform wird wieder entfernt.
    $finishing = GangReader::finishing($gangReader->loadJobs([$a1], $admin)->get($a1));
    $check(($finishing['label'] ?? null) === 'ZG Druck → ZG Verpackung', 'Weiterverarbeitung von A1: ZG Druck → ZG Verpackung', $finishing);
    $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'skipped' WHERE s.job_id = UNHEX(?) AND st.short_name = 'ZGDR'", [$a2]);
    try {
        $cand = $gangs->candidates($st['rip'], $admin);
        $together = array_values(array_filter($cand['suggestions'], fn ($s) => in_array($a1, array_column($s['jobs'], 'jobId'), true) && in_array($a2, array_column($s['jobs'], 'jobId'), true)));
        // 0.27 (Benutzer 16.12.): andere Weiterverarbeitung ist kein Hindernis mehr, nur ein Hinweis beim Bilden
        $check(count($together) === 1, '0.27: andere Weiterverarbeitung → trotzdem gemeinsamer Vorschlag', $together);
        $res = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$a1, $a2]], $admin);
        $hint = array_values(array_filter($res['warnings'] ?? [], fn ($w) => str_contains($w, 'anders weiterverarbeitet')));
        $check(count($hint) === 1, '0.27: Bilden mit Hinweis „anders weiterverarbeitet“', $res['warnings'] ?? null);
        // Probe-Sammelform wieder entfernen, damit Nummern und Zähler der folgenden Abschnitte bleiben
        $gangs->dissolve($res['gang']['id'], ['reason' => 'ZG 0.27 geprüft', 'expectedRevision' => $res['gang']['revision']], $admin);
        $conn->executeStatement('DELETE FROM ld_opus_gang_job WHERE gang_id = UNHEX(?)', [$res['gang']['id']]);
        $conn->executeStatement('DELETE FROM ld_opus_gang WHERE id = UNHEX(?)', [$res['gang']['id']]);
        // auch ihre Protokolleinträge (gang.joined/dissolved): die späteren Prüfungen zählen gang.joined an A1/A2
        $conn->executeStatement("DELETE FROM ld_opus_log WHERE job_id IN (UNHEX(?), UNHEX(?)) AND action LIKE 'gang.%'", [$a1, $a2]);
    } finally {
        $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'waiting' WHERE s.job_id = UNHEX(?) AND st.short_name = 'ZGDR'", [$a2]);
    }

    // --- 2. Regeln beim Bilden
    $err = $fails(fn () => $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$a1]], $admin));
    $check($err !== null, 'nur ein Job → abgelehnt', $err);
    $err = $fails(fn () => $gangs->create(['stationId' => $st['vers'], 'jobIds' => [$a1, $a2]], $admin));
    $check($err !== null && str_contains(json_encode($err['meta'] ?? [], JSON_UNESCAPED_UNICODE), 'Verpackung'), 'an der Verpackung → abgelehnt', $err);

    // --- 2a. 0.26: Station ohne Sammelformen
    // 0.26: Schalter gangs am ZG RIP vorübergehend aus (direkt, ohne Änderungsprotokoll), im finally wieder an
    $ripGangs = function (bool $on) use ($conn, &$st): void {
        $conn->executeStatement('UPDATE ld_opus_station SET gangs = ? WHERE id = UNHEX(?)', [(int) $on, $st['rip']]);
    };
    $noGangs = fn (?array $err) => ($err['status'] ?? null) === 422 && ($err['code'] ?? null) === 'OPUS__VALIDATION_FAILED'
        && ($err['meta']['errors'][0]['path'] ?? null) === 'stationId'
        && str_contains($err['meta']['errors'][0]['message'] ?? '', 'An ZG RIP werden keine Sammelformen gebildet');
    $ripGangs(false);
    try {
        $cand = $gangs->candidates($st['rip'], $admin);
        $check($cand['suggestions'] === [] && $cand['openGangs'] === [] && ($cand['station']['id'] ?? null) === $st['rip'],
            '0.26: RIP ohne gangs → Kandidaten leer (kein Fehler)', [count($cand['suggestions']), count($cand['openGangs'])]);
        $err = $fails(fn () => $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$a1, $a2]], $admin));
        $check($noGangs($err), '0.26: Bilden an RIP ohne gangs → 422 OPUS__VALIDATION_FAILED, Pfad stationId, Stationsname im Text', $err);
    } finally {
        $ripGangs(true);
    }
    $check(count($gangs->candidates($st['rip'], $admin)['suggestions']) > 0, '0.26: RIP wieder mit gangs → Vorschläge wieder da');

    // --- 2b. über Bestellungen (0.25): A später fällig und Express, B1 führt
    $saved = $conn->fetchAllKeyValue('SELECT LOWER(HEX(id)), CONCAT_WS("|", IFNULL(due_at, ""), express) FROM ld_opus_job WHERE id IN (UNHEX(?), UNHEX(?), UNHEX(?))', [$a1, $a2, $b1]);
    try {
        $conn->executeStatement("UPDATE ld_opus_job SET due_at = '2026-12-22 11:00:00.000', express = 0 WHERE id = UNHEX(?)", [$b1]);
        $conn->executeStatement("UPDATE ld_opus_job SET due_at = '2026-12-29 11:00:00.000', express = 1 WHERE id IN (UNHEX(?), UNHEX(?))", [$a1, $a2]);
        $cand = $gangs->candidates($st['rip'], $admin);
        $sug = array_values(array_filter($cand['suggestions'], fn ($s) => in_array($b1, array_column($s['jobs'], 'jobId'), true)))[0] ?? null;
        $check(($sug['jobs'][0]['jobId'] ?? null) === $b1 && ($sug['order']['id'] ?? null) === $orders[1] && ($sug['orders'][0]['id'] ?? null) === $orders[1]
            && ($sug['orders'][1]['jobCount'] ?? null) === 2,
            'Vorschlag nach Termin: B1 (22.12.) zuerst, Leitbestellung B, A mit zwei Jobs danach', [array_column($sug['jobs'] ?? [], 'dueDate'), $sug['orders'] ?? null]);

        $res = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$b1, $a1]], $admin);
        $gx = $res['gang'];
        $check($gx['number'] === 'SF_' . $numB . '+' && $gx['order']['id'] === $orders[1], 'Bilden über zwei Bestellungen (früher 422): Nummer SF_' . $numB . '+, Leitbestellung B', [$gx['number'], $gx['order']]);
        $check(array_column($gx['orders'] ?? [], 'jobCount', 'id') === [$orders[1] => 1, $orders[0] => 1], 'gang.orders[]: B (Leitbestellung) und A mit je einem Job', $gx['orders'] ?? null);
        $warn = implode(' / ', $res['warnings']);
        $check(str_contains($warn, 'Unterschiedliche Termine: ' . $numB . ' bis 22.12., ' . $numA . ' bis 29.12.') && str_contains($warn, 'richtet sich nach dem frühesten'),
            'Termin-Warnung beim Bilden (mehr als ein Arbeitstag auseinander)', $res['warnings']);
        $check(str_contains($warn, 'Nur ein Teil ist Express: ' . $numA . ' Express'), 'Express-Warnung beim Bilden (nur A ist Express)', $res['warnings']);
        $shares = array_column($gx['members'], 'share');
        $check(abs(array_sum($shares) - 1) < 0.00001 && abs($shares[0] - 0.5) < 0.00001, 'Anteile über Bestellungen nach Fläche (3,2 / 3,2 m²)', $shares);

        // 0.26: Hinzufügen an einer Station ohne gangs → 422, die Sammelform bleibt wie sie ist
        $ripGangs(false);
        try {
            $err = $fails(fn () => $gangs->add($gx['id'], ['jobIds' => [$a2], 'expectedRevision' => $gx['revision']], $admin));
            $check($noGangs($err), '0.26: Hinzufügen an RIP ohne gangs → 422, Pfad stationId', $err);
            $check(($gangReader->format($gx['id'], $admin)['revision'] ?? null) === $gx['revision'], '0.26: Sammelform nach abgelehntem Hinzufügen unverändert');
        } finally {
            $ripGangs(true);
        }

        $res = $gangs->add($gx['id'], ['jobIds' => [$a2], 'expectedRevision' => $gx['revision']], $admin);
        $gx = $res['gang'];
        $check($gx['number'] === 'SF_' . $numB . '+' && array_column($gx['orders'] ?? [], 'jobCount', 'id') === [$orders[1] => 1, $orders[0] => 2] && count($res['warnings']) === 2,
            'Hinzufügen aus der anderen Bestellung (kein 422): Nummer bleibt, orders[] A mit zwei Jobs, Warnungen wieder da', [$gx['number'], $gx['orders'] ?? null, $res['warnings']]);
        $joined = json_decode((string) ($logs($a2, 'gang.joined')[0]['new_value'] ?? 'null'), true);
        $check(count($joined['jobNumbers'] ?? []) === 3 && str_contains(implode(',', $joined['jobNumbers'] ?? []), $numB), 'gang.joined nennt die Jobnummern aller Mitglieder (mit Bestellnummer)', $joined);

        $cand = $gangs->candidates($st['rip'], $admin);
        $og = array_values(array_filter($cand['openGangs'], fn ($o) => $o['gang']['id'] === $gx['id']))[0] ?? null;
        $check($og !== null && count($og['orders'] ?? []) === 2 && $og['order']['id'] === $orders[1], 'openGangs[]: orders[] mit beiden Bestellungen', $og);

        $ticket = $c->get(\Lohndruckerei\Opus\Document\JobTicketRenderer::class)->data($a1, 'de-DE', $admin);
        $rows = $ticket['gang']['rows'] ?? [];
        $rowB = array_values(array_filter($rows, fn ($r) => ($r['order']['number'] ?? null) === $numB))[0] ?? null;
        $rowA = array_values(array_filter($rows, fn ($r) => ($r['order']['number'] ?? null) === $numA))[0] ?? null;
        $check(($ticket['gang']['multipleOrders'] ?? false) === true && count($rows) === 3 && ($rowB['order']['dueDate'] ?? null) === '22.12.2026' && ($rowA['order']['express'] ?? null) === true
            && array_key_exists('customer', $rowA['order'] ?? []),
            'Laufzettel: je Mitglied Bestellung, Kunde und Termin', $rows);

        $gx = $gangs->dissolve($gx['id'], ['reason' => 'ZG über Bestellungen geprüft', 'expectedRevision' => $gx['revision']], $admin)['gang'];
        $check($gx['status'] === 'dissolved' && count($gx['orders'] ?? []) === 2, 'aufgelöst; orders[] aus den Mitgliedern bleibt lesbar', $gx['orders'] ?? null);
    } finally {
        foreach ($saved as $id => $v) {
            [$due, $express] = explode('|', $v);
            $conn->executeStatement('UPDATE ld_opus_job SET due_at = ?, express = ? WHERE id = UNHEX(?)', [$due === '' ? null : $due, (int) $express, $id]);
        }
    }

    // --- 3. Bilden
    $events = [];
    $res = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$a1, $a2], 'note' => 'ZG ein Bogen'], $admin);
    $g = $res['gang'];
    $gA = $g['id'];
    $share = array_column($g['members'], 'share', 'jobId');
    $check($g['number'] === 'SF_' . $numA && $g['status'] === 'open' && count($g['members']) === 2, 'Sammelform SF_' . $numA . ' offen mit zwei Positionen', $g);
    $check(abs($share[$a1] - 0.2424) < 0.00001 && abs($share[$a2] - 0.7576) < 0.00001 && abs(array_sum($share) - 1) < 0.00001, 'Anteile nach Fläche 0,2424 / 0,7576, Summe 1', $share);
    $check(count($logs($a1, 'gang.joined')) === 2 && count($logs($a2, 'gang.joined')) === 2, 'Protokoll gang.joined an beiden Jobs (zweites nach 2b)');
    $err = $fails(fn () => $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$a1, $a2]], $admin));
    $check($err !== null, 'Job schon in einer offenen Sammelform → kein zweites Bilden', $err);
    $q = $reader->queue($st['rip'], [], $admin);
    $qi = array_values(array_filter($q['waiting'], fn ($x) => ($x['jobId'] ?? $x['job']['id'] ?? null) === $a2))[0] ?? null;
    $check(($qi['gang']['number'] ?? null) === 'SF_' . $numA && abs($qi['gang']['share'] - 0.7576) < 0.00001 && $qi['gang']['jobCount'] === 2, 'Arbeitsliste: Eintrag mit gang (Nummer, Anteil)', $qi['gang'] ?? $qi);
    $check(($reader->job($a1, $admin)['gang']['id'] ?? null) === $gA, 'Akte: job.gang');
    $status = $c->get(JobStatusProvider::class)->forOrder($orders[0], $admin);
    $check(str_contains(json_encode($status), 'SF_' . $numA), 'Status für Ordo: Einträge mit gang', $status);
    $ticket = JobTicketData::build($reader->job($a1, $admin), null, null, 'de-DE', new \DateTimeImmutable());
    $check(($ticket['gang']['number'] ?? null) === 'SF_' . $numA && count($ticket['gang']['rows']) === 2 && in_array(true, array_column($ticket['gang']['rows'], 'self'), true),
        'Laufzettel: Block Sammelform mit beiden Positionen, eigene markiert', $ticket['gang'] ?? null);

    // --- 4. gemeinsamer Start am RIP
    $err = $fails(fn () => $gangs->start($gA, ['stationId' => $st['rip'], 'expectedRevision' => $g['revision'] + 5], $admin));
    $check(($err['code'] ?? null) === 'OPUS__GANG_CHANGED' && $err['status'] === 409, 'falsche Revision → 409 GANG_CHANGED', $err);
    $events = [];
    $g = $gangs->start($gA, ['stationId' => $st['rip'], 'expectedRevision' => $g['revision']], $admin)['gang'];
    $started = $named(OpusStepEvent::STEP_STARTED);
    $check($stepOf($a1, 'ZGRP')['status'] === 'in_progress' && $stepOf($a2, 'ZGRP')['status'] === 'in_progress', 'Alle starten: beide RIP-Schritte in Arbeit');
    $check(count($started) === 2 && array_reduce($started, fn ($k, $e) => $k && ($opus($e)['gang']['joint'] ?? null) === true && $opus($e)['gang']['number'] === 'SF_' . $numA, true),
        'zwei opus.step.started mit gang.joint true', array_map(fn ($e) => $opus($e)['gang'] ?? null, $started));
    $check(array_key_exists('triggeredBy', $opus($started[0])['gang'] ?? []) && $opus($started[0])['gang']['triggeredBy'] === null, 'Sammelaktion am Arbeitsplatz: triggeredBy null');

    // --- 5. gemeinsam fertig am RIP
    $events = [];
    $g = $gangs->finish($gA, ['stationId' => $st['rip'], 'expectedRevision' => $g['revision'], 'note' => 'ZG geript'], $admin)['gang'];
    $fin = $named(OpusStepEvent::STEP_FINISHED);
    $check(count($fin) === 2 && $stepOf($a1, 'ZGRP')['status'] === 'done' && $stepOf($a2, 'ZGRP')['status'] === 'done', 'Alle fertig: beide RIP-Schritte erledigt', array_map(fn ($e) => $e->getName(), $events));
    $check(abs(($opus($named(OpusStepEvent::STEP_FINISHED, $a1)[0])['gang']['share'] ?? 0) - 0.2424) < 0.00001 && ($opus($fin[0])['gang']['areaSqm'] ?? null) !== null,
        'opus.step.finished mit gang.share und areaSqm (Nachkalkulation)', $opus($fin[0])['gang'] ?? null);
    $check(count($fin) === count(array_unique(array_map(fn ($e) => $e->getEventId(), $fin))), 'jedes Ereignis mit eigener eventId');
    $druck = array_values(array_filter($g['stations'], fn ($s) => $s['station']['id'] === $st['druck']))[0] ?? null;
    $check($druck !== null && count($druck['jobIds']) === 2 && in_array('gangStart', $druck['allowedActions'], true), 'Sammelform steht jetzt am Druck, gemeinsamer Start möglich', $g['stations']);

    // Pause für die Browser-Prüfung (nur mit ZG_PAUSE=1): IDs nach /tmp/zg-ids.json, weiter mit /tmp/zg-weiter (höchstens 240 s)
    if (getenv('ZG_PAUSE') === '1') {
        @unlink('/tmp/zg-weiter');
        file_put_contents('/tmp/zg-ids.json', json_encode(['druck' => $st['druck'], 'rip' => $st['rip'], 'a1' => $a1, 'a2' => $a2, 'gang' => $gA]));
        echo 'PAUSE  Daten liegen bereit: /tmp/zg-ids.json' . PHP_EOL;
        for ($i = 0; $i < 240 && !file_exists('/tmp/zg-weiter'); ++$i) { sleep(1); }
        @unlink('/tmp/zg-ids.json');
    }

    // --- 6. angehaltenes Mitglied blockiert die gemeinsame Aktion
    $d2 = $stepOf($a2, 'ZGDR');
    $steps->block($d2['id'], 'waiting', 'material_missing', 'ZG Folie fehlt', $admin);
    $err = $fails(fn () => $gangs->start($gA, ['stationId' => $st['druck'], 'expectedRevision' => $gangReader->format($gA, $admin)['revision']], $admin));
    $check(($err['code'] ?? null) === 'OPUS__GANG_MEMBER_BLOCKED' && $err['status'] === 409 && in_array($a2, $err['meta']['jobIds'] ?? [], true), 'angehaltenes Mitglied → 409 GANG_MEMBER_BLOCKED', $err);
    $check($gangRow($gA)['status'] === 'open' && ($reader->job($a2, $admin)['gang']['id'] ?? null) === $gA, 'Anhalten (kein Datentausch) lässt die Position in der Sammelform');
    $steps->unblock($stepOf($a2, 'ZGDR')['id'], 'blocked', null, $admin);

    // --- 7. Ordos forward am Druck: ganze Sammelform fertig, nur Ordos Position trägt Ordos eventId
    $cur = $current($collect($lineItem($a1)));
    $check(str_starts_with((string) ($cur['hint'] ?? ''), 'Sammelform SF_' . $numA . ' mit ') && str_contains($cur['hint'], 'ZG geript'), 'Ordos Weg: Hinweis „Sammelform SF_… mit …“ vor dem Hinweis vom RIP', $cur['hint'] ?? $cur);
    $events = [];
    $ordoEvent = Uuid::randomHex();
    $e = $execute('forward', $cur['key'], $lineItem($a1), $ordoEvent);
    $f1 = $named(OpusStepEvent::STEP_FINISHED, $a1);
    $f2 = $named(OpusStepEvent::STEP_FINISHED, $a2);
    $check($e->handled && $stepOf($a1, 'ZGDR')['status'] === 'done' && $stepOf($a2, 'ZGDR')['status'] === 'done', 'Ordo forward an A1 → Druck für beide Positionen fertig', [$e->error, array_map(fn ($x) => $x->getName(), $events)]);
    $check(count($f1) === 1 && count($f2) === 1 && $f1[0]->getEventId() === $ordoEvent && $f2[0]->getEventId() !== $ordoEvent && ($opus($f2[0])['gang']['joint'] ?? null) === true,
        'nur Ordos Position trägt Ordos eventId, die andere eine eigene (gang.joint true)', [$f1 ? $f1[0]->getEventId() : null, $f2 ? $f2[0]->getEventId() : null, $ordoEvent]);
    $check(($opus($f2[0])['gang']['triggeredBy'] ?? null) === $lineItem($a1) && ($opus($f1[0])['gang']['triggeredBy'] ?? null) === $lineItem($a1),
        'gang.triggeredBy = Position, an der Ordo gemeldet hat', $f2 ? $opus($f2[0])['gang'] : null);

    // --- 8. Verpackung: je Position, keine gemeinsame Aktion
    $g = $gangReader->format($gA, $admin);
    $vers = array_values(array_filter($g['stations'], fn ($s) => $s['station']['id'] === $st['vers']))[0] ?? null;
    $check($vers !== null && $vers['allowedActions'] === [], 'an der Verpackung keine gemeinsamen Aktionen', $vers);
    $err = $fails(fn () => $gangs->start($gA, ['stationId' => $st['vers'], 'expectedRevision' => $g['revision']], $admin));
    $check($err !== null, 'Alle starten an der Verpackung → abgelehnt', $err);
    $v1 = $stepOf($a1, 'ZGVS');
    $steps->start($v1['id'], 'waiting', $admin);
    $events = [];
    $steps->finish($v1['id'], 'in_progress', null, $admin, $tick($v1));
    $check($reader->job($a1, $admin)['status'] === 'done' && $stepOf($a2, 'ZGVS')['status'] === 'waiting', 'A1 einzeln verpackt und fertig, A2 wartet noch (getrennt bis zum Versand)');
    $check(($opus($named(OpusStepEvent::STEP_FINISHED, $a1)[0])['gang']['joint'] ?? null) === false, 'Einzelaktion: gang.joint false');
    $check($gangRow($gA)['status'] === 'open', 'Sammelform bleibt offen, solange A2 läuft');
    $v2 = $stepOf($a2, 'ZGVS');
    $steps->start($v2['id'], 'waiting', $admin);
    $steps->finish($v2['id'], 'in_progress', null, $admin, $tick($v2));
    $check($gangRow($gA)['status'] === 'closed' && $logs($a2, 'gang.closed') !== [], 'letzter Job fertig → Sammelform geschlossen, Protokoll gang.closed', $gangRow($gA));
    $check(($reader->job($a1, $admin)['gang']['status'] ?? null) === 'closed', 'Akte nach dem Ende: job.gang zeigt die geschlossene Sammelform');

    // --- 9. Lösen (bei < 2 aufgelöst) und erneutes Bilden mit Zähler (Bestellung B, gleiches Laminat erzwungen)
    $conn->executeStatement("UPDATE ld_opus_job SET configuration = JSON_SET(configuration, '$.options[1].value', 'matt') WHERE id = UNHEX(?)", [$b2]);
    // Zähler je Leitbestellung, eine Zählung für beide Formen: SF_<B>+ aus 2b zählt mit
    $gB = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$b1, $b2]], $admin)['gang'];
    $check($gB['number'] === 'SF2_' . $numB, 'Sammelform SF2_' . $numB . ' (nach SF_' . $numB . '+)', $gB['number']);
    $err = $fails(fn () => $gangs->leave($gB['id'], ['jobId' => $b1, 'expectedRevision' => $gB['revision']], $admin));
    $check($err !== null, 'Lösen ohne Grund → abgelehnt', $err);
    $gB2 = $gangs->leave($gB['id'], ['jobId' => $b1, 'reason' => 'ZG passt nicht', 'expectedRevision' => $gB['revision']], $admin)['gang'];
    $check($gB2['status'] === 'dissolved' && count($logs($b1, 'gang.left')) === 1 && count($logs($b2, 'gang.dissolved')) === 1, 'eine Position gelöst → nur noch eine übrig → aufgelöst', $gB2['status']);
    $gB3 = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$b1, $b2]], $admin)['gang'];
    $check($gB3['number'] === 'SF3_' . $numB, 'nächste Sammelform derselben Bestellung: SF3_' . $numB, $gB3['number']);

    $gB3d = $gangs->dissolve($gB3['id'], ['reason' => 'ZG falsch zusammengestellt', 'expectedRevision' => $gB3['revision']], $admin)['gang'];
    $check($gB3d['status'] === 'dissolved' && $gB3d['allowedActions'] === [] && count($logs($b1, 'gang.dissolved')) >= 1, 'von Hand aufgelöst, beide Positionen wieder einzeln', $gB3d['status']);
    $gB3 = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$b1, $b2]], $admin)['gang'];
    $check($gB3['number'] === 'SF4_' . $numB, 'vierte Sammelform: SF4_' . $numB, $gB3['number']);

    // --- 10. automatisches Verlassen beim Abbruch eines Jobs
    $events = [];
    $steps->cancelJob($b2, 'position_cancelled', 'ZG Test', Actor::system(), null, Context::createDefaultContext());
    $check($gangRow($gB3['id'])['status'] === 'dissolved' && count($logs($b2, 'gang.left')) >= 1 && $subLog->lines === [], 'Job abgebrochen → verlässt die Sammelform, Rest aufgelöst', [$gangRow($gB3['id']), $subLog->lines]);

    // --- 10b. Datentausch an einem schon angehaltenen Mitglied (kein neues step.blocked): Position verlässt die Sammelform trotzdem
    $nd = $jobService->createReplacement($lineItem($b1), ['kind' => 'ND', 'quantity' => 5, 'reason' => 'ZG Ersatz', 'source' => 'manual', 'originalJobId' => $b1], $actorResolver->resolve($admin), $admin)['jobId'];
    $jobs[] = $nd;
    $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
        WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZG%'", [$nd]);
    $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [$nd]);
    $conn->executeStatement("UPDATE ld_opus_job SET configuration = (SELECT configuration FROM (SELECT configuration FROM ld_opus_job WHERE id = UNHEX(?)) x) WHERE id = UNHEX(?)", [$b1, $nd]);
    $g4 = $gangs->create(['stationId' => $st['rip'], 'jobIds' => [$b1, $nd]], $admin)['gang'];
    $steps->block($stepOf($nd, 'ZGRP')['id'], 'waiting', 'other', 'ZG anderer Grund', $admin); // Datentausch trifft den neuesten Job der Position
    $check($gangRow($g4['id'])['status'] === 'open', 'Mitglied aus anderem Grund angehalten → bleibt in der Sammelform', $gangRow($g4['id']));
    $exchange = new ArtworkExchangeService($reader, $steps, $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $conn, $gangs);
    $exchange->requested(['target' => ArtworkHandoverService::TARGET_OPUS, 'lineItemId' => $lineItem($b1), 'versionId' => Uuid::randomHex(), 'versionNumber' => 2, 'source' => 'proba'], $admin);
    $check($gangRow($g4['id'])['status'] === 'dissolved' && str_contains((string) $conn->fetchOne('SELECT left_reason FROM ld_opus_gang_job WHERE gang_id = UNHEX(?) AND job_id = UNHEX(?)', [$g4['id'], $nd]), 'Datentausch'),
        'Datentausch (Proba, neue Version) am angehaltenen Mitglied → verlässt die Sammelform, Rest aufgelöst', [$gangRow($g4['id']), $logs($b1, 'gang.left')]);

    // --- 11. aufgelöste Sammelform: keine weiteren Aktionen
    $err = $fails(fn () => $gangs->dissolve($gB3['id'], ['reason' => 'ZG', 'expectedRevision' => $gangRow($gB3['id'])['revision']], $admin));
    $check($err !== null, 'aufgelöste Sammelform lässt sich nicht nochmal auflösen', $err);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($orders ?? [] as $orderId) {
        $conn->executeStatement('DELETE FROM ld_opus_gang WHERE order_id = UNHEX(?)', [$orderId]);
    }
    foreach ($clonedOrders ?? [] as $orderId) {
        $conn->executeStatement('DELETE FROM order_line_item WHERE order_id = UNHEX(?)', [$orderId]);
        $conn->executeStatement('DELETE FROM `order` WHERE id = UNHEX(?)', [$orderId]);
    }
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_gang_job WHERE job_id = UNHEX(?)', [$id]);
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZG %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZG %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZG %'");
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZG%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZG %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZG%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZG %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZG %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_gang'), $gangsBefore));
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2], 'fremde Prozesse, Stationen und Regeln unverändert');
    $check($after[3] === $before[3], 'Änderungsprotokoll wie vorher', [$before[3], $after[3]]);
    $check($after[4] === $before[4], 'fremde Sammelformen unverändert');
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $now = $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]);
        // kopierte Testbestellungen sind samt Positionen gelöscht (false = nicht mehr da)
        $restored = $restored && ($now === $payload || ($now === false && ($clonedOrders ?? []) !== []));
    }
    $check($restored, 'Payloads der Bestellpositionen wie vorher', array_keys($payloads));
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
