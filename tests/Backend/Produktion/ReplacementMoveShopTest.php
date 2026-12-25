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
    $cur = fn () => array_values(array_filter($routes->read($id, $admin)['steps'], fn ($x) => $x['state'] === 'current'))[0] ?? null;
    if ($cur()['status'] === 'blocked') { $steps->unblock($cur()['id'], 'blocked', 'Test', $admin); }
    for ($i = 0; $i < 10 && $cur()['process']['label'] !== 'Druck'; ++$i) { $steps->start($cur()['id'], 'waiting', $admin); $steps->finish($cur()['id'], 'in_progress', null, $admin, null); }
    $shape = fn () => $conn->fetchAllAssociative('SELECT HEX(id) id, status, HEX(station_id) st, position, settings, instruction FROM ld_opus_job_step WHERE job_id = UNHEX(?) ORDER BY position, id', [$id]);
    $tasks = fn () => $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, type, area, status, data FROM ld_ordo_task WHERE position_id = UNHEX(?) AND status = 'open' AND type = 'problem'", [$row['pos']]);
    $x = $cur();
    $before = $shape();
    $t = $moves->targets($id, $admin);
    file_put_contents('/tmp/opus-move-targets.json', json_encode($t));
    $flat = [];
    foreach ($t['groups'] as $g) { foreach ($g['targets'] as $v) { $flat[$v['stationId']] = $v + ['group' => $g['key']]; } }
    echo 'Ziele: ' . json_encode(array_map(fn ($g) => [$g['label'], array_map(fn ($v) => $v['name'] . ($v['warning'] ? ' ⚠ ' . $v['warning']['text'] : ''), $g['targets'])], $t['groups']), JSON_UNESCAPED_UNICODE) . PHP_EOL;
    $by = fn (string $g) => array_values(array_filter($flat, fn ($v) => $v['group'] === $g && strlen($v['stationId']) === 32));
    $check($t['movable'] && $by('same') !== [] && $by('back') !== [] && $by('handover') !== [] && isset($flat['service'], $flat['artwork']), 'Ziele in allen drei Gruppen, dazu Kundenservice und Datenprüfung');
    $check(!isset($flat[$x['station']['id']]), 'die eigene Maschine fehlt');

    $to = $by('same')[0];
    $r = $moves->move($id, ['toStationId' => $to['stationId'], 'reason' => 'Test', 'confirmWarnings' => true], $admin);
    $check($cur()['id'] === $x['id'] && $cur()['station']['id'] === $to['stationId'], 'andere Maschine: derselbe Schritt an ' . $to['name'], $cur());
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'Rückgängig: Weg wie davor', $u);
    $check(str_contains((string) $fail(fn () => $moves->undo($id, $r['moveId'], $admin)), 'OPUS__MOVE_NOT_POSSIBLE'), 'zweites Rückgängig: Satz statt Wirkung');

    $r = $moves->move($id, ['toStationId' => $by('back')[0]['stationId'], 'confirmWarnings' => true], $admin);
    $check($cur()['station']['id'] === $by('back')[0]['stationId'], 'zurück an ' . $by('back')[0]['name'], $cur());
    $u = $fail(fn () => $moves->undo($id, $r['moveId'], $admin));
    $check($u === null && $shape() === $before, 'Rückgängig: Weg wie davor', $u);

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
} catch (\Throwable $e) {
    $check(false, $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
