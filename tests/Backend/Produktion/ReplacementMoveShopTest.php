<?php
// 0.31.2 „Verschieben“ für Ersatz-Aufträge, mit Ordos echtem Kern: andere Maschine, zurück ans RIP, Kundenservice und Datenprüfung als
// Aufgabe in Ordo, jeweils mit Rückgängig. Nur gegen eine Testdatenbank (…_test, Kopie).
// Aufruf: bash .github/scripts/wttest.sh ReplacementMoveShopTest
declare(strict_types=1);

use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\ReplacementService;
use Lohndruckerei\Opus\Service\Route\ReplacementMoveService;
use Lohndruckerei\Opus\Service\Route\RouteService;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Dotenv\Dotenv;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create('prod', false, $classLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);
if (!str_ends_with((string) $conn->fetchOne('SELECT DATABASE()'), '_test')) {
    echo 'FEHLER nur gegen eine Testdatenbank (…_test)' . PHP_EOL;
    exit(9);
}
$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . substr((string) json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 1800)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$source = new AdminApiSource($conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1'));
$source->setIsAdmin(true);
$admin = new Context($source);


$moves = $c->get(ReplacementMoveService::class);
$routes = $c->get(RouteService::class);
$steps = $c->get(StepService::class);
$fail = function (callable $f): ?string { try { $f(); return null; } catch (\Throwable $e) { return json_encode(['m' => $e->getMessage(), 'meta' => method_exists($e, 'getErrorCode') ? $e->getErrorCode() : null], JSON_UNESCAPED_UNICODE); } };

try {
    $row = $conn->fetchAssociative("SELECT LOWER(HEX(j.id)) id, j.job_number, LOWER(HEX(j.order_line_item_id)) li, LOWER(HEX(p.id)) pos FROM ld_opus_job j JOIN ld_ordo_position p ON p.order_line_item_id = j.order_line_item_id
        WHERE j.kind IS NULL AND j.status <> 'cancelled' AND EXISTS (SELECT 1 FROM ld_opus_job_step s JOIN ld_opus_process r ON r.id = s.process_id WHERE s.job_id = j.id AND r.name LIKE '%Druck%') ORDER BY j.job_number LIMIT 1");
    if ($row === false) { throw new RuntimeException('kein Auftrag in der Testdatenbank'); }
    $job = $c->get(ReplacementService::class)->manual($row['id'], ['reason' => 'Fehldruck (Test)', 'quantity' => 1], $admin);
    $id = $job['id'];
    echo 'Ersatz ' . $job['jobNumber'] . ' zu ' . $row['job_number'] . PHP_EOL;
    $cur = function () use (&$id, $routes, $admin): ?array { return array_values(array_filter($routes->read($id, $admin)['steps'], fn ($x) => $x['state'] === 'current'))[0] ?? null; };
    if ($cur()['status'] === 'blocked') { $steps->unblock($cur()['id'], 'blocked', 'Test', $admin); }
    for ($i = 0; $i < 10 && $cur()['process']['label'] !== 'Druck'; ++$i) { $steps->start($cur()['id'], 'waiting', $admin); $steps->finish($cur()['id'], 'in_progress', null, $admin, null); }
    $shape = function () use (&$id, $conn): array { return $conn->fetchAllAssociative('SELECT HEX(id) id, status, HEX(station_id) st, position, settings, instruction FROM ld_opus_job_step WHERE job_id = UNHEX(?) ORDER BY position, id', [$id]); };
    $tasks = fn () => $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, type, area, status, data FROM ld_ordo_task WHERE position_id = UNHEX(?) AND status = 'open' AND type = 'problem'", [$row['pos']]);
    $x = $cur();
    $before = $shape();
    $t = $moves->targets($id, $admin);
    $flat = [];
    foreach ($t['groups'] as $g) { foreach ($g['targets'] as $v) { $flat[$v['stationId']] = $v + ['group' => $g['key']]; } }
    echo 'Ziele: ' . json_encode(array_map(fn ($g) => [$g['label'], array_map(fn ($v) => $v['name'] . ($v['warning'] ? ' ⚠ ' . $v['warning']['text'] : ''), $g['targets'])], $t['groups']), JSON_UNESCAPED_UNICODE) . PHP_EOL;
    $by = fn (string $g) => array_values(array_filter($flat, fn ($v) => $v['group'] === $g && strlen($v['stationId']) === 32));
    $check($t['movable'] && $by('same') !== [] && $by('back') !== [] && $by('handover') !== [] && isset($flat['service'], $flat['artwork']), 'Ziele in allen drei Gruppen, dazu Kundenservice und Datenprüfung');
    $check(!isset($flat[$x['station']['id']]), 'die eigene Maschine fehlt');
    $check(array_unique(array_column($flat, 'more')) === [false], 'alle Ziele direkt sichtbar (more false)');

    $to = $by('same')[0];
    $r = $moves->move($id, ['toStationId' => $to['stationId'], 'reason' => 'Test', 'confirmWarnings' => true], $admin);
    $check($cur()['id'] === $x['id'] && $cur()['station']['id'] === $to['stationId'], 'andere Maschine: derselbe Schritt an ' . $to['name'], $cur());
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'Rückgängig: Weg wie davor', $u);
    $check(str_contains((string) $fail(fn () => $moves->undo($id, $r['moveId'], $admin)), 'OPUS__MOVE_NOT_POSSIBLE'), 'zweites Rückgängig: Satz statt Wirkung');

    $r = $moves->move($id, ['toStationId' => $by('back')[0]['stationId'], 'confirmWarnings' => true], $admin);
    $check($cur()['station']['id'] === $by('back')[0]['stationId'], 'zurück an ' . $by('back')[0]['name'], $cur());
    $off = $conn->fetchOne('SELECT off_route FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    $skip = $conn->fetchOne("SELECT skip_reason FROM ld_opus_job_step WHERE job_id = UNHEX(?) AND reroute IS NOT NULL AND status = 'skipped' ORDER BY updated_at DESC LIMIT 1", [$id]);
    $check((json_decode((string) $off, true)['lastReason'] ?? null) === 'Verschoben' && $skip === 'Verschoben an ' . $by('back')[0]['name'], 'ohne Grund: nur „Verschoben“', [$off, $skip]);
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'Rückgängig: Weg wie davor', $u);

    // 0.33: Werkzeugkasten und „Zurückgeben“
    $reader = $c->get(\Lohndruckerei\Opus\Service\JobReader::class);
    $akte = $reader->job($id, $admin);
    $check($akte['moveButton'] === ['mode' => 'move', 'text' => 'Verschieben', 'reason' => null] && $akte['returnButton']['enabled'] && $akte['returnButton']['text'] === 'Zurückgeben' && $akte['returnButton']['target']['via'] === 'path' && $akte['moveOut'] === null, 'Werkzeugkasten: Verschieben und Zurückgeben an ' . ($akte['returnButton']['target']['stationName'] ?? '–'), [$akte['moveButton'], $akte['returnButton']]);
    $card = null;
    foreach (['waiting', 'inProgress', 'blocked'] as $col) { foreach ($reader->queue($cur()['station']['id'], [], $admin)[$col] ?? [] as $q) { if ($q['job']['id'] === $id) { $card = $q; } } }
    $check($card !== null && $card['moveButton'] === $akte['moveButton'] && $card['returnButton'] === $akte['returnButton'], 'Karte: dieselben Felder wie die Akte', $card['returnButton'] ?? null);
    $r = $moves->giveBack($id, ['confirmWarnings' => true], $admin);
    $check($cur()['station']['id'] === $akte['returnButton']['target']['stationId'], 'Zurückgeben: Auftrag liegt an der Station, von der er kam', $cur());
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'Zurückgeben rückgängig: Weg wie davor', $u);
    // nach vorn verschoben: zurück geht es an die verlassene Station, nicht an eine nur übersprungene
    $from = $cur()['station']['id'];
    $far = $by('handover')[array_key_last($by('handover'))];
    $r = $moves->move($id, ['toStationId' => $far['stationId'], 'confirmWarnings' => true], $admin);
    $b = $reader->job($id, $admin)['returnButton'];
    $check($cur()['station']['id'] === $far['stationId'] && $b['enabled'] && $b['target']['stationId'] === $from, 'nach vorn verschoben an ' . $far['name'] . ': Zurückgeben an die verlassene Station', $b);
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'nach vorn verschoben, rückgängig: Weg wie davor', $u);
    // Laufzettel: Vorschau legt nichts an, Druck merkt sich den Stand
    $tickets = $c->get(\Lohndruckerei\Opus\Document\JobTicketService::class);
    $docs = fn () => (int) $conn->fetchOne('SELECT COUNT(*) FROM document');
    $n = $docs();
    $view = $tickets->preview($id, $admin);
    $check($view['jobNumber'] === $job['jobNumber'] && str_contains($view['html'], $job['jobNumber']) && str_contains($view['html'], 'lo-ticket') && $docs() === $n, 'Vorschau des Laufzettels ohne neues Dokument', substr($view['html'], 0, 200));
    @mkdir('/tmp/opus-out-ticket', 0777, true); file_put_contents('/tmp/opus-out-ticket/vorschau.html', $view['html']); file_put_contents('/tmp/opus-out-ticket/vorschau.json', json_encode(['html' => '<div></div>'] + $view));
    $pdf = $tickets->generate($id, $admin);
    $check($pdf['outdated'] === false && !isset($pdf['version']) && $docs() === $n + 1 && $reader->job($id, $admin)['ticket']['outdated'] === false, 'Drucken: Dokument angelegt, Laufzettel aktuell', $pdf);

    $warn = array_values(array_filter($by('handover'), fn ($v) => $v['warning'] !== null))[0] ?? null;
    $check($warn !== null && str_contains((string) $fail(fn () => $moves->move($id, ['toStationId' => $warn['stationId']], $admin)), 'OPUS__MOVE_WARNING') && $shape() === $before, 'Ziel mit Warnung: ohne Bestätigung nichts geändert', $by('handover'));

    foreach (['service' => 'Kundenservice', 'artwork' => 'Datenprüfung'] as $key => $name) {
        $open = count($tasks());
        $r = $moves->move($id, ['toStationId' => $key, 'reason' => 'Datei passt nicht'], $admin);
        $task = array_values(array_filter($tasks(), fn ($k) => str_contains((string) json_decode((string) $k['data'], true)['text'], $job['jobNumber'])))[0] ?? null;
        $check($r['undoable'] && $cur()['status'] === 'blocked' && $task !== null && $task['area'] === 'service' && str_contains(json_decode($task['data'], true)['text'], $name . ': Datei passt nicht'), $name . ': angehalten, Aufgabe beim Kundenservice nennt den Ersatz-Auftrag', [$cur()['status'], $tasks()]);
        if ($key === 'service') { $check($moves->targets($id, $admin)['movable'] === true, 'angehalten: Ziele bleiben wählbar'); }
        $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
        $check($u === null && $cur()['status'] === 'waiting' && $cur()['station']['id'] === $x['station']['id'] && count($tasks()) === $open, 'Rückgängig: Auftrag frei, Aufgabe erledigt', [$u, $cur()['status'], $tasks()]);
    }

    $r = $moves->move($id, ['toStationId' => $to['stationId'], 'confirmWarnings' => true], $admin);
    $steps->start($cur()['id'], 'waiting', $admin);
    $check($fail(fn () => $moves->undo($id, $r['moveId'], $admin)) !== null, 'begonnen: kein Rückgängig mehr');
    $check($fail(fn () => $moves->targets($row['id'], $admin)) !== null, 'Auftrag mit Ordo-Position: geht über Ordo');

    // --- REKLA: echte Reklamation in Ordo mit interner Neuproduktion
    $oc = $c->get(\Lohndruckerei\Ordo\Controller\Api\ComplaintController::class);
    $complaints = $prop($oc, 'complaints');
    $execution = $prop($oc, 'execution');
    $who = ['type' => 'staff', 'userId' => $source->getUserId(), 'name' => 'Test', 'owner' => 'staff-test'];
    $ordoOrder = $conn->fetchOne('SELECT LOWER(HEX(ordo_order_id)) FROM ld_ordo_position WHERE id = UNHEX(?)', [$row['pos']]);
    $cid = $complaints->create($ordoOrder, ['positions' => [['positionId' => $row['pos'], 'quantity' => 1]], 'problemType' => 'print_error', 'description' => 'Streifen im Druck (Test)', 'channel' => 'phone', 'visibleToCustomer' => false], $who, $admin);
    $complaints->review($cid, null, $who, $admin);
    $execution->decide($cid, ['resolution' => 'reproduction', 'reason' => 'Test', 'startReplacement' => true], $who, $admin);
    $rk = $conn->fetchAssociative('SELECT LOWER(HEX(id)) id, job_number FROM ld_opus_job WHERE complaint_id = UNHEX(?)', [$cid]);
    $check($rk !== false, 'REKLA-Auftrag aus Ordos Reklamation angelegt');
    $id = $rk['id'];
    echo 'Ersatz ' . $rk['job_number'] . PHP_EOL;
    if ($cur()['status'] === 'blocked') { $steps->unblock($cur()['id'], 'blocked', 'Test', $admin); }
    $ctasks = fn () => array_values(array_filter($conn->fetchAllAssociative("SELECT LOWER(HEX(id)) tid, area, data FROM ld_ordo_task WHERE type = 'complaint_execute' AND status = 'open'"), fn ($k) => str_contains((string) $k['data'], $cid)));
    foreach (['service' => 'Kundenservice', 'artwork' => 'Datenprüfung'] as $key => $name) {
        $x = $cur();
        $r = $moves->move($id, ['toStationId' => $key, 'reason' => 'Farbe unklar'], $admin);
        $task = $ctasks()[0] ?? null;
        // Ordo schreibt den Satz der Aufgabe in den Verlauf der Bestellung (Eintrag mit der Aufgaben-ID)
        $text = $task === null ? '' : (string) json_encode(array_map(fn ($l) => array_filter($l, fn ($v) => is_string($v) && mb_check_encoding($v, 'UTF-8')), $conn->fetchAllAssociative("SELECT message FROM ld_ordo_event WHERE payload LIKE ?", ['%' . $task['tid'] . '%'])), JSON_UNESCAPED_UNICODE);
        $check($cur()['status'] === 'blocked' && $task !== null && $task['area'] === 'service' && str_contains($text, $rk['job_number']) && str_contains($text, 'Farbe unklar'), 'REKLA an ' . $name . ': angehalten, Aufgabe an der Reklamation', [$cur()['status'], $task['area'] ?? null, $text]);
        $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
        $check($u === null && $cur()['status'] === 'waiting' && $cur()['id'] === $x['id'] && $ctasks() === [], 'REKLA Rückgängig: frei, Aufgabe erledigt', [$u, $cur()['status'], count($ctasks())]);
    }
    for ($i = 0; $i < 10 && $cur()['process']['label'] !== 'Druck'; ++$i) { $steps->start($cur()['id'], 'waiting', $admin); $steps->finish($cur()['id'], 'in_progress', null, $admin, null); }
    $x = $cur();
    $before = $shape();
    $r = $moves->move($id, ['toStationId' => array_values(array_filter($moves->targets($id, $admin)['groups'], fn ($g) => $g['key'] === 'same'))[0]['targets'][0]['stationId'], 'confirmWarnings' => true], $admin);
    $check($cur()['id'] === $x['id'] && $cur()['station']['id'] !== $x['station']['id'], 'REKLA: andere Maschine');
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'REKLA Rückgängig: Weg wie davor', $u);
} catch (\Throwable $e) {
    $check(false, $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
