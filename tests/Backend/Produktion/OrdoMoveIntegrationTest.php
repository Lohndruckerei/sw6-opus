<?php
// Gemeinsamer Test mit Ordos echtem Kern (Ordo-Vertrag 1.52 „Verschieben“, 1.53 „Abweichung“, Opus-Vertrag 0.31): alle Dienste, Hörer
// und Regeln aus dem Container, eine Position einer vorhandenen Bestellung. Nur gegen eine Testdatenbank (…_test, Kopie):
// der Test löscht den Auftrag der Position und legt ihn neu an.
//
// - Maschine A auf eine andere und rückgängig · zurück ans RIP und rückgängig · an den Kundenservice und zurück an Absender
// - in die Datenprüfung und nach erneuter Freigabe Neustart am RIP · an die Logistik mit Warnung, rückgängig · begonnen → kein Rückgängig
// - Station mit Arbeit abschalten · Abweichung beim Laminat bis zu Ordos Meldung und Aufgabe, zurückgenommen
//
// Aufruf: bash .github/scripts/wttest.sh OrdoMoveIntegrationTest
declare(strict_types=1);

use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\Route\RouteService;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Ordo\Core\Ordo\Move\Api\MoveController;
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

$controller = $c->get(MoveController::class);
$moves = $prop($controller, 'moves');
$relocate = $prop($controller, 'relocate');
// Ordo meldet die Hörer für „begonnen“ erst beim HTTP-Aufruf bzw. Befehl an; dieser Test hat keinen
foreach ($c->get('event_dispatcher')->getListeners('kernel.request') as $listener) {
    if (is_array($listener) && $listener[0] instanceof Lohndruckerei\Ordo\Core\Ordo\Move\MoveEventListener) {
        $listener[0]->register();
    }
}
$paths = $prop($moves, 'paths');
$routes = $c->get(RouteService::class);
$steps = $c->get(StepService::class);
$jobService = $c->get(JobService::class);

try {
    // Position mit Laminat aus Mensura
    $pos = null;
    foreach ($conn->fetchAllAssociative("SELECT LOWER(HEX(p.id)) id, LOWER(HEX(p.order_line_item_id)) li, LOWER(HEX(l.order_id)) oid, o.order_number, l.payload FROM ld_ordo_position p
        JOIN order_line_item l ON l.id = p.order_line_item_id AND l.version_id = UNHEX(?) JOIN `order` o ON o.id = l.order_id AND o.version_id = l.version_id WHERE p.target = 'internal' ORDER BY o.order_number", [Defaults::LIVE_VERSION]) as $row) {
        $p = json_decode((string) $row['payload'], true)['ldMensura'] ?? [];
        if (array_filter($p['options'] ?? [], fn ($x) => stripos((string) ($x['groupName'] ?? ''), 'laminat') !== false && stripos((string) $x['valueName'], 'ohne') === false && stripos((string) $x['valueName'], 'kein') === false) !== []) {
            $pos ??= $row;
        }
    }
    if ($pos === null) { throw new RuntimeException('keine interne Ordo-Position mit Laminat in der Testdatenbank'); }
    echo 'Position aus Bestellung ' . $pos['order_number'] . ' (Kopie)' . PHP_EOL;
    $stateId = fn (string $name) => $conn->fetchOne("SELECT s.id FROM state_machine_state s JOIN state_machine m ON m.id = s.state_machine_id WHERE m.technical_name = 'ld_ordo_position.state' AND s.technical_name = ?", [$name]);
    $state = fn () => $conn->fetchOne('SELECT s.technical_name FROM ld_ordo_position p JOIN state_machine_state s ON s.id = p.state_id WHERE p.id = UNHEX(?)', [$pos['id']]);
    $column = fn (string $f) => $conn->fetchOne("SELECT `$f` FROM ld_ordo_position WHERE id = UNHEX(?)", [$pos['id']]);
    $job = '';
    $new = function () use (&$job, $conn, $pos, $stateId, $jobService): void {
        $conn->executeStatement('DELETE FROM ld_ordo_move WHERE position_id = UNHEX(?)', [$pos['id']]);
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE order_line_item_id = UNHEX(?)', [$pos['li']]);
        $conn->executeStatement('DELETE FROM ld_ordo_task WHERE position_id = UNHEX(?)', [$pos['id']]);
        $conn->executeStatement('UPDATE ld_ordo_position SET state_id = ?, hold_reason = NULL, hold_by_move_id = NULL, customer_freeze = NULL, off_path = 0, off_path_info = NULL WHERE id = UNHEX(?)', [$stateId('released'), $pos['id']]);
        $job = (string) $jobService->createForLineItem($pos['li'], Context::createDefaultContext(), 'Test', 'gemeinsamer Test');
    };
    $cur = function () use (&$job, $routes, $admin): ?array { return array_values(array_filter($routes->read($job, $admin)['steps'], fn ($x) => $x['state'] === 'current'))[0] ?? null; };
    $shape = function () use (&$job, $conn): array { return $conn->fetchAllAssociative('SELECT HEX(id) id, status, HEX(station_id) st, position, settings, instruction, machine FROM ld_opus_job_step WHERE job_id = UNHEX(?) ORDER BY position, id', [$job]); };
    $done = function (string $until) use ($cur, $steps, $admin): void {
        for ($i = 0; $i < 12 && ($x = $cur()) !== null && $x['process']['label'] !== $until; ++$i) {
            $steps->start($x['id'], 'waiting', $admin);
            $steps->finish($x['id'], 'in_progress', null, $admin, null);
        }
    };
    $targets = function () use ($moves, $pos, $admin): array {
        $t = $moves->targetsOf($pos['id'], null, $admin);
        $flat = [];
        foreach ($t['groups'] ?? [] as $g) { foreach ($g['targets'] as $x) { $flat[$x['stationId'] ?? $x['id']] = $x + ['group' => $g['key'] ?? $g['name'] ?? $g['label'] ?? null]; } }
        return ['raw' => $t, 'flat' => $flat];
    };
    $go = function (string $to, bool $confirm = false) use ($moves, $pos, $admin): string|array {
        try {
            $r = $moves->move(['positionIds' => [$pos['id']], 'toStationId' => $to, 'confirmWarnings' => $confirm, 'text' => 'gemeinsamer Test'], $admin);

            return $r['results'][0]['moveId'] ?? ['error' => $r];
        } catch (\Throwable $e) { return ['error' => $e::class . ': ' . $e->getMessage()]; }
    };
    $undo = function (mixed $id) use ($moves, $admin): ?string { try { $moves->undo((string) (is_string($id) ? $id : ''), $admin); return null; } catch (\Throwable $e) { return $e::class . ': ' . $e->getMessage(); } };
    $moveState = fn (mixed $id) => is_string($id) ? $conn->fetchOne('SELECT state FROM ld_ordo_move WHERE id = UNHEX(?)', [$id]) : null;

    // Ordo-Station je Opus-Station (nur aktive in einem Arbeitsplatz)
    $ordo = [];
    $byType = [];
    foreach ($conn->fetchAllAssociative('SELECT DISTINCT LOWER(HEX(s.id)) id, s.name, s.type_key, s.config FROM ld_ordo_station s JOIN ld_ordo_workspace_station ws ON ws.station_id = s.id WHERE s.active = 1') as $s) {
        foreach (json_decode((string) $s['config'], true)['opusStationIds'] ?? [] as $sid) { $ordo[strtolower($sid)] = $s; }
        $byType[$s['type_key']][] = $s;
    }
    $names = $conn->fetchAllKeyValue('SELECT LOWER(HEX(id)), name FROM ld_opus_station');

    // --- 1. Maschine A auf eine andere, rückgängig
    $new();
    echo 'Weg: ' . implode(' → ', array_map(fn ($x) => $x['process']['label'] . ' (' . ($x['station']['name'] ?? '–') . ')', $routes->read($job, $admin)['steps'])) . PHP_EOL;
    $done('Druck');
    $x = $cur();
    $check(($x['process']['label'] ?? null) === 'Druck' && $state() === 'in_production', 'Auftrag am Druck, Position in Produktion', [$x['process'] ?? null, $state()]);
    $from = $x['station']['id'];
    $t = $targets();
    $check(($t['raw']['movable'] ?? null) === true, 'verschiebbar', $t['raw']['reason'] ?? null);
    $same = array_values(array_filter($t['flat'], fn ($v, $k) => array_filter($x['machines'], fn ($m) => ($ordo[$m['station']['id']]['id'] ?? null) === $k && $m['suitable']) !== [], ARRAY_FILTER_USE_BOTH));
    $check($same !== [], 'andere Druckmaschinen als Ziel', array_map(fn ($v) => $v['name'] ?? null, $t['flat']));
    echo 'Gruppen: ' . json_encode(array_map(fn ($g) => [$g['key'] ?? null, $g['name'] ?? $g['label'] ?? null, array_map(fn ($v) => $v['name'] . (isset($v['warning']) ? ' ⚠ ' . $v['warning']['text'] : '') . (empty($v['enabled']) ? ' ✗ ' . ($v['blocked']['text'] ?? '') : ''), $g['targets'])], $t['raw']['groups']), JSON_UNESCAPED_UNICODE) . PHP_EOL;
    $to = $same[0]['stationId'] ?? $same[0]['id'];
    $before = $shape();
    $m = $go($to);
    $y = $cur();
    $check(is_string($m) && $y['id'] === $x['id'] && ($ordo[$y['station']['id']]['id'] ?? null) === $to && (int) $column('off_path') === 0, 'Maschinenwechsel: derselbe Schritt an ' . ($y['station']['name'] ?? '?') . ', Weg nicht verlassen', [$m, $y['station'] ?? null, $column('off_path')]);
    $check($moveState($m) === 'open', 'Verschiebung bleibt offen (eigene Ereignisse zählen nicht als Beginn)', $moveState($m));
    $card = null;
    foreach ($c->get(\Lohndruckerei\Opus\Service\JobReader::class)->queue($y['station']['id'], [], $admin)['waiting'] as $q) { $card = $q['stepId'] === $y['id'] ? $q : $card; }
    $check(($card['moveIn']['moveId'] ?? null) === $m && ($card['moveIn']['text'] ?? null) === 'gemeinsamer Test', 'Opus-Karte zeigt „hierher verschoben“ aus ordo.move_info', $card['moveIn'] ?? null);
    $file = $c->get(\Lohndruckerei\Opus\Service\JobReader::class)->job($job, $admin);
    $check(($card['ordoPositionId'] ?? null) === $pos['id'] && $file['ordoPositionId'] === $pos['id'] && ($file['moveIn']['moveId'] ?? null) === $m, 'Karte und Akte nennen die Ordo-Position', [$card['ordoPositionId'] ?? null, $file['ordoPositionId'], $file['moveIn']]);
    $u = $undo($m);
    $check($u === null && $shape() === $before && $moveState($m) === 'undone', 'Rückgängig: Weg wie davor', $u);

    // --- 2. zurück ans RIP, rückgängig
    $rip = $conn->fetchOne("SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE code = 'rip'");
    $m = $go($ordo[$rip]['id'], true);
    $check(is_string($m) && ($cur()['station']['id'] ?? null) === $rip, 'zurück ans RIP', [$m, $cur()['station'] ?? null]);
    $u = $undo($m);
    $check($u === null && $shape() === $before, 'Rückgängig vom RIP: Weg wie davor', $u);

    // --- 3. an den Kundenservice, rückgängig, noch einmal, zurück an Absender
    $service = array_values(array_filter($targets()['flat'], fn ($v) => str_contains((string) ($v['typeKey'] ?? '') . ($v['name'] ?? ''), 'Auftragsannahme') && !empty($v['enabled'])))[0] ?? null;
    $check($service !== null, 'Kundenservice als Ziel angeboten');
    $sid = $service['stationId'] ?? $service['id'] ?? '';
    $m = $go($sid, true);
    $check(is_string($m) && $state() === 'on_hold' && $cur()['status'] === 'blocked', 'an den Kundenservice: Position angehalten, Auftrag angehalten', [$m, $state(), $cur()['status'] ?? null]);
    $u = $undo($m);
    $check($u === null && $state() === 'in_production' && $cur()['status'] === 'waiting' && ($cur()['station']['id'] ?? null) === $from, 'Rückgängig: läuft an der alten Maschine weiter', [$u, $state(), $cur()['status'] ?? null]);
    $m = $go($sid, true);
    try { $moves->returnToSender((string) $m, [], $admin); $r = null; } catch (\Throwable $e) { $r = $e::class . ': ' . $e->getMessage(); }
    $check($r === null && $state() === 'in_production' && $cur()['status'] === 'waiting' && ($cur()['station']['id'] ?? null) === $from, 'zurück an Absender: Auftrag wieder am Druck', [$r, $state(), $cur()['status'] ?? null, $cur()['station'] ?? null]);

    // --- 4. an die Datenprüfung, erneute Freigabe, Neustart
    $jobBefore = $job;
    $artwork = array_values(array_filter($targets()['flat'], fn ($v) => ($v['section'] ?? null) === 'artwork' && !empty($v['enabled'])))[0]
        ?? array_values(array_filter($targets()['flat'], fn ($v) => !empty($v['enabled']) && (str_starts_with((string) ($v['typeKey'] ?? ''), 'proba.') || str_contains((string) ($v['typeKey'] ?? ''), 'ld.proba.workspace'))))[0] ?? null;
    if ($artwork === null) {
        $check(false, 'Datenprüfung als Ziel angeboten', array_map(fn ($v) => [$v['name'] ?? null, $v['typeKey'] ?? null, $v['section'] ?? null, $v['enabled'] ?? null, $v['blocked']['text'] ?? null], $targets()['flat']));
    } else {
        $m = $go($artwork['stationId'] ?? $artwork['id'], true);
        $check(is_string($m) && $state() === 'artwork_check' && $cur()['status'] === 'blocked', 'an die Datenprüfung (' . ($artwork['name'] ?? '') . '): Position in Prüfung, Auftrag angehalten', [$m, $state(), $cur()['status'] ?? null]);
        $check($column('customer_freeze') !== null, 'Kundenstand eingefroren');
        $u = $undo($m);
        $check($u === null && $state() === 'in_production' && $cur()['status'] === 'waiting', 'Rückgängig aus der Datenprüfung', [$u, $state(), $cur()['status'] ?? null]);
        $m = $go($artwork['stationId'] ?? $artwork['id'], true);
        // erneute Freigabe: Statuswechsel über Ordos Dienst
        $ofs = $prop($moves, 'orderFileService');
        $rel = null;
        try {
            $actions = array_column($conn->fetchAllAssociative("SELECT t.action_name a FROM state_machine_transition t JOIN state_machine_state f ON f.id = t.from_state_id JOIN state_machine_state z ON z.id = t.to_state_id JOIN state_machine sm ON sm.id = t.state_machine_id
                WHERE sm.technical_name = 'ld_ordo_position.state' AND f.technical_name = 'artwork_check' AND z.technical_name = 'released'"), 'a');
            $ofs->transition($pos['id'], $actions[0], 'gemeinsamer Test', $admin);
        } catch (\Throwable $e) { $rel = $e::class . ': ' . $e->getMessage(); }
        $check($rel === null && in_array($state(), ['released', 'in_production'], true) && $job === $jobBefore && ($cur()['station']['id'] ?? null) === $rip && $cur()['status'] === 'waiting', 'erneut freigegeben: derselbe Auftrag beginnt am RIP', [$rel, $state(), $cur()['station'] ?? null, $cur()['status'] ?? null]);
    }

    // --- 5. an die Logistik mit Warnung, rückgängig
    $new();
    $done('Druck');
    $before = $shape();
    $pack = $conn->fetchOne("SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE code = 'shipping'");
    $check(isset($ordo[$pack]), 'Verpackung ist eine Station in Ordo');
    $t = $targets()['flat'][$ordo[$pack]['id']] ?? null;
    $check(str_starts_with((string) ($t['warning']['text'] ?? ''), 'Wird übersprungen: Druck'), 'Logistik: Warnung nennt die Schritte', $t);
    $e = $go($ordo[$pack]['id']);
    $check(is_array($e) && str_contains($e['error'], 'Wird übersprungen'), 'ohne Bestätigung abgelehnt', $e);
    $m = $go($ordo[$pack]['id'], true);
    $check(is_string($m) && ($cur()['station']['id'] ?? null) === $pack && $moveState($m) === 'open', 'an die Logistik: Verpackung ist dran, Rückgängig noch möglich', [$m, $cur()['station'] ?? null, $moveState($m), $state()]);
    $u = $undo($m);
    $check($u === null && $shape() === $before && $state() === 'in_production', 'Rückgängig aus der Logistik: übersprungene Schritte wieder da', [$u, $state()]);
    $m = $go($to, true);
    $steps->start($cur()['id'], 'waiting', $admin);
    $check($moveState($m) === 'started' && $undo($m) !== null, 'begonnen: kein Rückgängig mehr', $moveState($m));

    // --- 6. Station mit Arbeit abschalten
    $here = $cur()['station']['id'];
    $pv = $relocate->preview($ordo[$here]['id'], $admin);
    $check($pv['count'] >= 1 && $pv['suggestion'] !== null && $pv['relocator'] === true, 'Vorschau: Zahl und Vorschlag', array_diff_key($pv, ['targets' => 1]));
    $other = array_values(array_filter($cur()['machines'], fn ($q) => $q['station']['id'] !== $here && $q['suitable'] && isset($ordo[$q['station']['id']])))[0]['station']['id'] ?? $from;
    $r = $relocate->relocate($ordo[$here]['id'], ['toStationId' => $ordo[$pack]['id'], 'deactivate' => true], $admin);
    $check($r['failed'] !== [] && $r['deactivated'] === false, 'falsches Ziel: bleibt aktiv, mit Satz', $r);
    $r = $relocate->relocate($ordo[$here]['id'], ['toStationId' => $ordo[$other]['id'], 'deactivate' => true], $admin);
    $check($r['failed'] === [] && $r['deactivated'] === true && ($cur()['station']['id'] ?? null) === $other, 'verlegt nach ' . $names[$other] . ' und abgeschaltet, nichts verwaist', [$r, $cur()['station'] ?? null]);

    // --- 7. Abweichung beim Laminat bis Ordo
    $new();
    $r = $routes->read($job, $admin);
    $lam = null; $key = null; $value = null;
    foreach ($r['steps'] as $st) { foreach ($st['fields'] as $f) { if ($f['key'] === 'laminate' && ($f['value'] ?? null) !== null) { $lam = $st; $key = $f; } } }
    $check($lam !== null, 'Weg hat ein Laminat aus der Bestellung', array_map(fn ($q) => [$q['process']['label'], array_column($q['fields'], 'value', 'key')], $r['steps']));
    $value = array_values(array_filter(array_column($key['options'] ?? [], 'key') ?: array_column($key['options'] ?? [], 'value'), fn ($v) => $v !== $key['value']))[0] ?? null;
    if ($value === null) {
        $all = json_decode((string) $conn->fetchOne("SELECT options FROM ld_opus_setting_type WHERE `key` = 'laminate'"), true) ?: [];
        $value = array_values(array_filter(array_column($all, 'key'), fn ($v) => $v !== $key['value']))[0] ?? 'anderes Laminat';
    }
    $save = function (?array $change) use (&$job, $routes, $admin, &$lam): void {
        $r = $routes->read($job, $admin);
        $body = ['expectedRevision' => $r['job']['revision'], 'steps' => array_values(array_map(fn ($q) => ['id' => $q['id']] + ($q['id'] === $lam['id'] && $change !== null ? ['settings' => $change] : []), array_filter($r['steps'], fn ($q) => $q['status'] === 'waiting')))];
        $body['confirmedWarnings'] = array_column($routes->preview($job, $body, $admin)['warnings'], 'key');
        $routes->save($job, $body, $admin);
    };
    $save(['laminate' => $value]);
    $rows = $conn->fetchAllAssociative('SELECT * FROM ld_ordo_deviation WHERE position_id = UNHEX(?) ORDER BY created_at DESC', [$pos['id']]);
    $rows = array_map(fn ($q) => array_map(fn ($v) => is_string($v) && !mb_check_encoding($v, 'UTF-8') ? bin2hex($v) : $v, $q), $rows);
    $check(count($rows) === 1, 'Ordo hat eine Abweichung', $rows);
    echo 'Abweichung in Ordo: ' . substr((string) json_encode($rows[0] ?? null, JSON_UNESCAPED_UNICODE), 0, 900) . PHP_EOL;
    $tasks = $conn->fetchAllAssociative("SELECT * FROM ld_ordo_task WHERE position_id = UNHEX(?) ORDER BY created_at DESC", [$pos['id']]);
    $tasks = array_map(fn ($q) => array_filter(array_map(fn ($v) => is_string($v) && !mb_check_encoding($v, 'UTF-8') ? bin2hex($v) : $v, $q), fn ($v) => $v !== null), $tasks);
    $check(count($tasks) === 1, 'Ordo hat eine Aufgabe für den Kundenservice', $tasks);
    echo 'Aufgabe in Ordo: ' . substr((string) json_encode($tasks[0] ?? null, JSON_UNESCAPED_UNICODE), 0, 700) . PHP_EOL;
    $save(['laminate' => $key['value']]);
    $after = $conn->fetchAllAssociative('SELECT * FROM ld_ordo_deviation WHERE position_id = UNHEX(?)', [$pos['id']]);
    $after = array_map(fn ($q) => array_map(fn ($v) => is_string($v) && !mb_check_encoding($v, 'UTF-8') ? bin2hex($v) : $v, $q), $after);
    $check(json_encode($after) !== json_encode($rows), 'wieder wie bestellt: Ordo nimmt die Abweichung zurück', $after);
    echo 'danach: ' . substr((string) json_encode($after[0] ?? null, JSON_UNESCAPED_UNICODE), 0, 600) . PHP_EOL;
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e::class . ' ' . $e->getMessage() . (method_exists($e, 'getMeta') ? json_encode($e->getMeta(), JSON_UNESCAPED_UNICODE) : '') . ' in ' . basename($e->getFile()) . ':' . $e->getLine(), array_map(fn ($t) => basename($t['file'] ?? '') . ':' . ($t['line'] ?? ''), array_slice($e->getTrace(), 0, 10)));
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
