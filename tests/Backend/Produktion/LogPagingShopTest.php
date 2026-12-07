<?php
// Shop-Test „Protokoll in Seiten“ (Vertrag 0.16, o26-3) und „Recht beim Verschieben“ (o26-4).
// Akte: log höchstens 50, logTotal, logCursor; GET job/{jobId}/log blättert ohne Lücken und Doppelte, auch wenn
// zwischendurch neue Einträge dazukommen und mehrere Einträge denselben Zeitpunkt haben; ungültige/fremde Marke → 400.
// Einträge in derselben Form wie bisher (Vergleich mit der alten Umsetzung über die DAL). Route move verlangt ld_opus.worker.
// Legt zwei Jobs an (eigener Dispatcher, keine opus.*-Ereignisse an andere Plugins), schreibt Testzeilen nur in deren
// Protokoll und räumt alles ab. Benennt nichts um, ändert keine Stationen.
//
// Aufruf auf LD-DEV, nur im Testfenster der Hauptsitzung mit dem Hauptordner auf diesem Stand (neue Route):
//   docker cp tests/Backend/Produktion/LogPagingShopTest.php shopware:/tmp/opus-logpage.php && docker exec shopware php /tmp/opus-logpage.php
declare(strict_types=1);

use Lohndruckerei\Opus\Controller\Admin\OpusAdminController;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusTime;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;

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
$status = function (callable $run): ?string {
    try {
        $run();

        return null;
    } catch (\Throwable $e) {
        return (method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 0) . ' ' . (method_exists($e, 'getErrorCode') ? $e->getErrorCode() : get_class($e));
    }
};

$engine = $c->get(RoutingEngine::class);
$reader = $c->get(JobReader::class);
$original = $c->get(JobService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($original, 'actorResolver'), $conn, new EventDispatcher(), $engine, $prop($original, 'shipmentGroupKeeper'));
$adminId = (string) $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 AND active = 1 ORDER BY created_at LIMIT 1');
$admin = new Context(new AdminApiSource($adminId));
$controller = $c->get(OpusAdminController::class);
$body = fn ($response) => json_decode((string) $response->getContent(), true);

$jobs = [];
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
$vecturaBefore = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment');

try {
    $items = $conn->fetchFirstColumn("SELECT LOWER(HEX(oli.id)) FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND oli.parent_id IS NULL
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 2", [Defaults::LIVE_VERSION]);
    if (count($items) < 2) {
        throw new RuntimeException('keine zwei Bestellpositionen ohne Job im Shop');
    }
    $jobs[] = $long = $jobService->createForLineItem($items[0], Context::createDefaultContext(), 'ZL Test');
    $jobs[] = $short = $jobService->createForLineItem($items[1], Context::createDefaultContext(), 'ZL Test');

    // 1. Kurzes Protokoll: vollständig, Marke null; Form wie bisher (alte Umsetzung über die DAL)
    $job = $reader->job($short, $admin);
    $own = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?)', [$short]);
    $check($own > 0 && count($job['log']) === $own && $job['logTotal'] === $own && $job['logCursor'] === null, 'kurzes Protokoll: vollständig, logTotal, logCursor null', [count($job['log']), $job['logTotal'], $job['logCursor']]);
    $criteria = (new Criteria())->addFilter(new Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter('jobId', $short));
    $legacy = [];
    foreach ($c->get('ld_opus_log.repository')->search($criteria, Context::createDefaultContext())->getEntities() as $log) {
        $legacy[$log->getId()] = [
            'action' => $log->getAction(),
            'stepId' => $log->getJobStepId(),
            'stationName' => $log->getStationName(),
            'actor' => (fn () => self::actor($log->getActorType(), $log->getActorName(), $log->getUserId()))->call($reader) ?? Actor::system()->toArray(),
            'oldValue' => $log->getOldValue() ?: null,
            'newValue' => $log->getNewValue() ?: null,
            'reason' => $log->getReason(),
            'createdAt' => OpusTime::dateTime($log->getCreatedAt()),
        ];
    }
    $sameShape = true;
    foreach ($job['log'] as $entry) {
        $sameShape = $sameShape && in_array($entry, array_values($legacy), true);
    }
    $check($sameShape, 'Einträge in derselben Form wie bisher (alte Umsetzung)', [$job['log'][0] ?? null, array_values($legacy)[0] ?? null]);

    // 2. Langes Protokoll: 130 Testzeilen, je drei mit gleichem Zeitpunkt
    $base = new DateTimeImmutable('2026-01-01 08:00:00', new DateTimeZone('UTC'));
    $insert = function (string $jobId, int $n, DateTimeImmutable $at, string $tag) use ($conn) {
        $conn->executeStatement('INSERT INTO ld_opus_log (id, job_id, action, new_value, reason, actor_type, actor_name, created_at) VALUES (UNHEX(?), UNHEX(?), ?, ?, ?, ?, ?, ?)', [
            Uuid::randomHex(), $jobId, 'zl.test', json_encode(['n' => $n]), $tag . ' ' . $n, 'system', 'Automatik', $at->format('Y-m-d H:i:s.v'),
        ]);
    };
    for ($n = 0; $n < 130; ++$n) {
        $insert($long, $n, $base->modify('+' . intdiv($n, 3) . ' minutes'), 'ZL');
    }
    $expected = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_log WHERE job_id = UNHEX(?) ORDER BY created_at DESC, id DESC', [$long]);
    $total = count($expected);
    $job = $reader->job($long, $admin);
    $check(count($job['log']) === JobReader::LOG_PAGE && $job['logTotal'] === $total && is_string($job['logCursor']) && preg_match('/^[A-Za-z0-9_-]{1,100}$/', $job['logCursor']) === 1, 'Akte: 50 Einträge, logTotal ' . $total . ', Marke im Vertragsformat', [count($job['log']), $job['logTotal'], $job['logCursor']]);
    $check($job['log'][0]['createdAt'] >= $job['log'][49]['createdAt'], 'Akte: neueste zuerst');

    // Blättern mit der Marke; nach der ersten Seite kommen zwei neue Einträge dazu
    $seen = array_map(fn ($e) => json_encode($e), $job['log']);
    $cursor = $job['logCursor'];
    $insert($long, 900, new DateTimeImmutable('now', new DateTimeZone('UTC')), 'ZL neu');
    $insert($long, 901, new DateTimeImmutable('now', new DateTimeZone('UTC')), 'ZL neu');
    $pages = 0;
    $totals = [];
    while ($cursor !== null && $pages < 20) {
        $page = $reader->logPage($long, $cursor, 30);
        $totals[] = $page['total'];
        foreach ($page['items'] as $e) {
            $seen[] = json_encode($e);
        }
        $cursor = $page['nextCursor'];
        ++$pages;
    }
    $check($pages === (int) ceil(($total - 50) / 30) && count($seen) === $total, 'Mehr laden (30 je Seite): ' . $pages . ' Seiten, zusammen genau ' . $total . ' Einträge', [$pages, count($seen)]);
    $check(count(array_unique($seen)) === count($seen), 'keine Doppelten, obwohl neue Einträge dazugekommen sind');
    $check(!in_array(true, array_map(fn ($s) => str_contains($s, 'ZL neu'), $seen), true), 'neue Einträge verschieben nichts (erst beim nächsten Laden)');
    $check(end($totals) === $total + 2, 'total zählt die neuen Einträge mit', $totals);
    // Reihenfolge wie in der Datenbank (Zeitpunkt, dann ID absteigend) – auch bei gleichem Zeitpunkt
    $all = $reader->logPage($long, null, 200);
    $order = $conn->fetchFirstColumn('SELECT reason FROM ld_opus_log WHERE job_id = UNHEX(?) ORDER BY created_at DESC, id DESC', [$long]);
    $check(array_column($all['items'], 'reason') === array_slice($order, 0, 200) && $all['nextCursor'] === null && $all['total'] === $total + 2, 'eine Seite mit 200: Reihenfolge wie Zeitpunkt, dann ID absteigend; letzte Seite ohne Marke', [count($all['items']), $all['nextCursor']]);
    $joined = [];
    $cursor = null;
    do {
        $page = $reader->logPage($long, $cursor, 7);
        array_push($joined, ...array_column($page['items'], 'reason'));
        $cursor = $page['nextCursor'];
    } while ($cursor !== null);
    $check($joined === $order, 'Seiten zu 7 (Grenzen mitten in gleichen Zeitpunkten): lückenlos in derselben Reihenfolge', [count($joined), count($order)]);

    // 3. Ungültige Marken und Grenzen
    $check($status(fn () => $reader->logPage($long, 'kaputt!', 10)) === '400 FRAMEWORK__INVALID_REQUEST_PARAMETER', 'Marke mit fremden Zeichen → 400', $status(fn () => $reader->logPage($long, 'kaputt!', 10)));
    $check($status(fn () => $reader->logPage($long, 'QUJD', 10)) === '400 FRAMEWORK__INVALID_REQUEST_PARAMETER', 'verfälschte Marke → 400');
    $check($status(fn () => $reader->logPage($short, $job['logCursor'], 10)) === '400 FRAMEWORK__INVALID_REQUEST_PARAMETER', 'Marke eines anderen Jobs → 400');
    $req = fn (array $query) => new Request($query);
    $res = $body($controller->log(strtoupper($long), $req(['cursor' => $job['logCursor'], 'limit' => '5']), $admin));
    $check(count($res['items']) === 5 && $res['total'] === $total + 2 && is_string($res['nextCursor']), 'Route job/{jobId}/log: limit 5 mit Marke (ID groß geschrieben)', [count($res['items'] ?? []), $res['total'] ?? null]);
    $check(json_encode($res['items'][0]) === $seen[50], 'Route: erste Seite schließt direkt an die Akte an');
    $res = $body($controller->log($long, $req([]), $admin));
    $check(count($res['items']) === 50, 'Route ohne Marke: die neuesten 50 (wie job.log)');
    $check($status(fn () => $controller->log($long, $req(['limit' => '201']), $admin)) === '400 FRAMEWORK__INVALID_REQUEST_PARAMETER' && $status(fn () => $controller->log($long, $req(['limit' => '0']), $admin)) === '400 FRAMEWORK__INVALID_REQUEST_PARAMETER', 'limit 0 oder 201 → 400');
    $check(str_starts_with((string) $status(fn () => $controller->log(Uuid::randomHex(), $req([]), $admin)), '404'), 'unbekannter Job → 404', $status(fn () => $controller->log(Uuid::randomHex(), $req([]), $admin)));

    // 4. o26-4: Route move verlangt ld_opus.worker (Planer hängen an Mitarbeiter)
    $route = $c->get('router')->getRouteCollection()->get('api.action.ld-opus.shipment-group.move');
    $check($route !== null && $route->getDefault('_acl') === ['ld_opus.worker'], 'shipment-group/move: _acl ld_opus.worker', $route?->getDefault('_acl'));
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment') === $vecturaBefore, 'keine Sendung bei Vectura angelegt');
} catch (\Throwable $e) {
    $check(false, 'Ausnahme: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    foreach (array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)'), $groupsBefore) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
    }
    $left = 0;
    foreach ($jobs as $id) {
        $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
        $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?)', [$id]);
    }
    $left += count(array_diff($conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group'), $groupsBefore));
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
