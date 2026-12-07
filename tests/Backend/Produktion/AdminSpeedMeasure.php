<?php
// Messung (nur lesend): Abfragen und Zeit der häufigen Admin-Lesepfade mit den Daten im Shop.
// Warteschlange je Station, Suche, Versand-Ansicht, Job-Akte, Kennzahlen, Vokabular. Schreibt nichts.
// Gezählt wird über SHOW SESSION STATUS 'Questions' (alle Anweisungen dieser Verbindung, die Messabfrage abgezogen).
//
// Aufruf auf LD-DEV (lädt den Code im Hauptordner):
//   docker cp tests/Backend/Produktion/AdminSpeedMeasure.php shopware:/tmp/opus-speed.php && docker exec shopware php /tmp/opus-speed.php
declare(strict_types=1);

use Lohndruckerei\Opus\Routing\RoutingConditionCatalog;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\MetricsService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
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
    $results[$name] = ['queries' => $q, 'ms' => round($times[intdiv(count($times), 2)], 1), 'size' => is_array($out) ? strlen((string) json_encode($out)) : 0];
};

echo 'Daten: ' . json_encode([
    'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'),
    'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step'),
    'logs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log'),
    'groups' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_shipment_group'),
]) . PHP_EOL;

// Stationen mit den meisten offenen Schritten
foreach ($conn->fetchAllAssociative("SELECT LOWER(HEX(s.id)) id, s.name, COUNT(st.id) n FROM ld_opus_station s
    LEFT JOIN ld_opus_job_step st ON st.station_id = s.id AND st.status IN ('waiting', 'in_progress', 'blocked')
    WHERE s.active = 1 GROUP BY s.id ORDER BY n DESC LIMIT 3") as $s) {
    $measure('Warteschlange ' . $s['name'] . ' (' . $s['n'] . ' offen)', fn () => $reader->queue($s['id'], ['limit' => 50], $admin));
}

$order = $conn->fetchAssociative('SELECT LOWER(HEX(j.order_id)) id, o.order_number, COUNT(*) n FROM ld_opus_job j
    JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id GROUP BY j.order_id ORDER BY n DESC LIMIT 1');
$job = $conn->fetchAssociative('SELECT LOWER(HEX(j.id)) id, j.job_number, j.base_number FROM ld_opus_job j
    ORDER BY (SELECT COUNT(*) FROM ld_opus_log l WHERE l.job_id = j.id) DESC LIMIT 1');
$measure('Suche Bestellnummer ' . $order['order_number'] . ' (' . $order['n'] . ' Jobs)', fn () => $reader->search($order['order_number'], $admin));
$measure('Suche Jobnummer ' . $job['job_number'], fn () => $reader->search((string) $job['job_number'], $admin));
$measure('Suche ohne Treffer', fn () => $reader->search('999999999', $admin));

$groupOrder = $conn->fetchAssociative('SELECT LOWER(HEX(order_id)) id, COUNT(*) n FROM ld_opus_job WHERE shipment_group_id IS NOT NULL GROUP BY order_id ORDER BY n DESC LIMIT 1');
if ($groupOrder !== false) {
    $measure('Versand-Ansicht (' . $groupOrder['n'] . ' Jobs in Gruppen)', fn () => $shipping->view($groupOrder['id'], $admin));
}
$measure('Job-Akte ' . $job['job_number'], fn () => $reader->job($job['id'], $admin));
$measure('Kennzahlen 30 Tage', fn () => $metrics->summary((new DateTimeImmutable('-30 days'))->format('Y-m-d'), (new DateTimeImmutable('today'))->format('Y-m-d'), $admin));
$measure('Vokabular der Regeln', fn () => $catalog->vocabulary(true));

foreach ($results as $name => $r) {
    printf("%-60s %5d Abfragen %8.1f ms %8d Bytes\n", $name, $r['queries'], $r['ms'], $r['size']);
}
