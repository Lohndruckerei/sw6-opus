<?php
// Messung: Abfragen und Zeit der häufigen Admin-Lesepfade (Warteschlange je Station, Suche, Versand-Ansicht, Job-Akte,
// Kennzahlen, Vokabular). Gezählt wird über SHOW SESSION STATUS 'Questions' (Anweisungen dieser Verbindung, Messabfrage
// abgezogen); Zeit = Median aus drei Läufen nach einem Aufwärmlauf, je Lauf wie eine neue Anfrage (reset()).
// Testdaten (Präfix ZM): eigene Prozesse, Stationen (Druck, Schnitt) und Regel, Versand über die vorhandene Station, Jobs für bis zu MEASURE_ITEMS Positionen der neuesten
// Bestellungen (Payload vorübergehend mit ldMensura), Schritte in gemischten Zuständen, 30 Protokollzeilen je Job.
// Eigener Dispatcher: keine Ereignisse an andere Plugins. Räumt alles ab und stellt die Payloads wieder her.
//
// Aufruf auf LD-DEV nur im Testfenster der Hauptsitzung (lädt den Code im Hauptordner, schreibt vorübergehend in die DB):
//   docker cp tests/Backend/Produktion/AdminSpeedMeasure.php shopware:/tmp/opus-speed.php && docker exec shopware php /tmp/opus-speed.php
declare(strict_types=1);

use Lohndruckerei\Opus\Routing\RoutingConditionCatalog;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\MetricsService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Shopware\Core\Defaults;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\Dotenv\Dotenv;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create('prod', false, $classLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);

$adminId = (string) $conn->fetchOne("SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 AND active = 1 ORDER BY created_at LIMIT 1");
$source = new AdminApiSource($adminId);
$source->setIsAdmin(true);
$admin = new Context($source);

$reader = $c->get(JobReader::class);
$shipping = $c->get(ShipmentActionService::class);
$metrics = $c->get(MetricsService::class);
$catalog = $c->get(RoutingConditionCatalog::class);

// wie eine neue Anfrage: Zwischenspeicher der Dienste leeren (in Shopware über services_resetter je Anfrage)
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$resettable = array_filter([$prop($reader, 'actorResolver'), $prop($reader, 'checklistResolver')], fn ($s) => $s instanceof Symfony\Contracts\Service\ResetInterface);
$fresh = function () use ($resettable): void { foreach ($resettable as $s) { $s->reset(); } };

$questions = fn (): int => (int) $conn->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
$results = [];
$measure = function (string $name, callable $fn, int $repeat = 3) use ($questions, $fresh, &$results): void {
    $fn(); // warm (Klassen, Caches)
    $times = [];
    $q = 0;
    for ($i = 0; $i < $repeat; ++$i) {
        $fresh();
        $before = $questions();
        $t = hrtime(true);
        $out = $fn();
        $times[] = (hrtime(true) - $t) / 1e6;
        $q = $questions() - $before - 1;
    }
    sort($times);
    $results[$name] = ['queries' => $q, 'ms' => round($times[intdiv(count($times), 2)], 1), 'size' => is_array($out) ? strlen((string) json_encode($out)) : 0, 'out' => $out];
};

const ITEMS = 120;
$groupReader = $c->get(ShipmentGroupReader::class);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, new StepEventBuilder($groupReader));
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($c->get(JobService::class), 'actorResolver'), $conn, new EventDispatcher(), $c->get(RoutingEngine::class), $keeper);
$processes = $c->get(ProcessService::class);
$stations = $c->get(StationService::class);
$rules = $c->get(RoutingRuleService::class);
$payloads = []; $orders = []; $pr = []; $st = [];
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
$changeLogBefore = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log');

try {
    // Versand: die vorhandene Station „Versand“ (code shipping) samt Prozess nutzen, nichts daran ändern –
    // andere Sitzungen können parallel Jobs anlegen und brauchen sie unverändert
    $shippingStation = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id, LOWER(HEX(process_id)) process_id FROM ld_opus_station WHERE code = 'shipping'");
    if ($shippingStation === false || $shippingStation['process_id'] === null) {
        throw new RuntimeException('keine Station „Versand“ mit Prozess im Shop');
    }
    foreach (['druck' => 'ZM Druck', 'schnitt' => 'ZM Schnitt'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9700 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZM Druck', 'shortName' => 'ZMDR', 'position' => 9710, 'processId' => $pr['druck']], $admin)['id'];
    $st['schnitt'] = $stations->create(['name' => 'ZM Schnitt', 'shortName' => 'ZMSC', 'position' => 9720, 'processId' => $pr['schnitt']], $admin)['id'];
    $rules->create(['name' => 'ZM Messung', 'description' => 'Messung', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zm_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['schnitt']], ['type' => 'addProcess', 'processId' => $shippingStation['process_id']]]], $admin);

    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) id, LOWER(HEX(oli.order_id)) order_id, oli.payload FROM order_line_item oli
        JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.version_id
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND oli.parent_id IS NULL
          AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id)
        ORDER BY o.order_number DESC, oli.position LIMIT " . ITEMS, [Defaults::LIVE_VERSION]);
    $created = [];
    foreach ($items as $i => $item) {
        $payloads[$item['id']] = $item['payload'];
        $orders[$item['order_id']] = true;
        $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zm-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zm-folie-' . ($i % 3), 'name' => 'ZM Folie ' . ($i % 3)],
            'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
            'options' => [['group' => 'zm_test', 'groupName' => 'ZM Test', 'value' => 'ja', 'valueName' => 'ja']]];
        $payload['ldDeliveryDate'] = (new DateTimeImmutable('+' . ($i % 10) . ' days'))->format('Y-m-d');
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $item['id'], Defaults::LIVE_VERSION]);
        $created[$i] = $jobService->createForLineItem($item['id'], Context::createDefaultContext(), 'Messung', 'ZM');
    }
    // gemischte Zustände: Schritte ohne ZM-Station (z. B. Datenprüfung) erledigt; dann je Job anders weit
    foreach ($created as $i => $jobId) {
        $conn->executeStatement("UPDATE ld_opus_job_step s LEFT JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3) - INTERVAL 2 DAY
            WHERE s.job_id = UNHEX(?) AND (st.short_name IS NULL OR st.short_name NOT LIKE 'ZM%')", [$jobId]);
        $sql = match ($i % 5) {
            0 => "UPDATE ld_opus_job_step SET status = 'done', started_at = NOW(3) - INTERVAL 3 HOUR, finished_at = NOW(3) - INTERVAL 1 HOUR WHERE job_id = UNHEX(?) AND station_id = UNHEX('" . $st['druck'] . "')",
            1 => "UPDATE ld_opus_job_step SET status = 'in_progress', started_at = NOW(3) - INTERVAL 1 HOUR WHERE job_id = UNHEX(?) AND station_id = UNHEX('" . $st['druck'] . "')",
            2 => "UPDATE ld_opus_job_step SET status = 'blocked', blocked_at = NOW(3), block_reason = 'ZM', block_reason_code = 'other' WHERE job_id = UNHEX(?) AND station_id = UNHEX('" . $st['druck'] . "')",
            3 => "UPDATE ld_opus_job_step SET status = 'done', started_at = NOW(3) - INTERVAL 5 HOUR, finished_at = NOW(3) - INTERVAL 4 HOUR WHERE job_id = UNHEX(?) AND station_id IN (UNHEX('" . $st['druck'] . "'), UNHEX('" . $st['schnitt'] . "'))",
            default => null,
        };
        if ($sql !== null) {
            $conn->executeStatement($sql, [$jobId]);
        }
        $conn->executeStatement("INSERT INTO ld_opus_log (id, job_id, action, reason, actor_type, actor_name, created_at)
            SELECT UNHEX(REPLACE(UUID(), '-', '')), UNHEX(?), 'zm.measure', CONCAT('Messzeile ', n), 'system', 'Automatik', NOW(3) - INTERVAL n MINUTE
            FROM (SELECT 1 n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10) a
            CROSS JOIN (SELECT 0 m UNION SELECT 1 UNION SELECT 2) b", [$jobId]);
    }

    echo 'Daten: ' . json_encode([
        'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'),
        'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step'),
        'logs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log'),
        'groups' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_shipment_group'),
    ]) . PHP_EOL;

    // Stationen mit den meisten offenen Schritten
    foreach ($conn->fetchAllAssociative("SELECT LOWER(HEX(s.id)) id, s.name, COUNT(st.id) n FROM ld_opus_station s
        LEFT JOIN ld_opus_job_step st ON st.station_id = s.id AND st.status IN ('waiting', 'in_progress', 'blocked')
        WHERE s.active = 1 AND (s.short_name LIKE 'ZM%' OR s.code = 'shipping') GROUP BY s.id ORDER BY n DESC") as $s) {
        $measure('Warteschlange ' . $s['name'] . ' (' . $s['n'] . ' offen)', fn () => $reader->queue($s['id'], ['limit' => 50], $admin));
    }

    $order = $conn->fetchAssociative('SELECT LOWER(HEX(j.order_id)) id, o.order_number, COUNT(*) n FROM ld_opus_job j
        JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id GROUP BY j.order_id ORDER BY n DESC, o.order_number LIMIT 1');
    $job = $conn->fetchAssociative('SELECT LOWER(HEX(j.id)) id, j.job_number, j.base_number FROM ld_opus_job j
        ORDER BY (SELECT COUNT(*) FROM ld_opus_log l WHERE l.job_id = j.id) DESC, j.job_number LIMIT 1');
    $measure('Suche Bestellnummer ' . $order['order_number'] . ' (' . $order['n'] . ' Jobs)', fn () => $reader->search($order['order_number'], $admin));
    $measure('Suche Jobnummer ' . $job['job_number'], fn () => $reader->search((string) $job['job_number'], $admin));
    $measure('Suche ohne Treffer', fn () => $reader->search('999999999', $admin));

    $groupOrder = $conn->fetchAssociative('SELECT LOWER(HEX(order_id)) id, COUNT(*) n FROM ld_opus_job WHERE shipment_group_id IS NOT NULL GROUP BY order_id ORDER BY n DESC, order_id LIMIT 1');
    if ($groupOrder !== false) {
        $measure('Versand-Ansicht (' . $groupOrder['n'] . ' Jobs in Gruppen)', fn () => $shipping->view($groupOrder['id'], $admin));
    }
    $measure('Job-Akte ' . $job['job_number'], fn () => $reader->job($job['id'], $admin));
    $measure('Kennzahlen 30 Tage', fn () => $metrics->summary((new DateTimeImmutable('-30 days'))->format('Y-m-d'), (new DateTimeImmutable('today'))->format('Y-m-d'), $admin));
    $measure('Vokabular der Regeln', fn () => $catalog->vocabulary(true));

    // MEASURE_DUMP=<Datei>: Ausgaben zum Vergleich zweier Stände (IDs und Zeiten unterscheiden sich je Lauf)
    if (is_string(getenv('MEASURE_DUMP')) && getenv('MEASURE_DUMP') !== '') {
        file_put_contents(getenv('MEASURE_DUMP'), json_encode(array_map(fn ($r) => $r['out'], $results), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    foreach ($results as $name => $r) {
        printf("%-60s %5d Abfragen %8.1f ms %8d Bytes\n", $name, $r['queries'], $r['ms'], $r['size']);
    }

} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach (array_keys($payloads) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$id]);
    }
    foreach (array_keys($orders) as $oid) {
        foreach (array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$oid]), $groupsBefore) as $x) {
            $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$x]);
        }
    }
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZM %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZM %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZM %'");
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZM%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZM %'");
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZM%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZM %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZM %'")
        + array_sum(array_map(fn ($id) => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$id]), array_keys($payloads)))
        + array_sum(array_map(fn ($oid) => count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$oid]), $groupsBefore)), array_keys($orders)))
        + abs((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log') - $changeLogBefore);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
