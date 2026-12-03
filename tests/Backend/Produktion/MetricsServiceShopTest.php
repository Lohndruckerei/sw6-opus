<?php
// Shop-Test MetricsService (Vertrag 0.4) über den echten Container mit festen Zeiten. Schreibt nur eigene Testzeilen, räumt auf.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/MetricsServiceShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=MetricsServiceShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
// Das Skript läuft nur im Container „shopware“ (ldtest.sh kopiert es hinein); Exit-Code 1 bei Fehlern.
declare(strict_types=1);

use Lohndruckerei\Opus\Service\MetricsService;
use Lohndruckerei\Opus\Service\OpusException;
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
$user = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` ORDER BY created_at LIMIT 1');
$admin = new Context(new AdminApiSource($user));
$out = '/tmp/opus-out/'; @mkdir($out);
$save = fn (string $n, array $d) => file_put_contents($out . $n . '.json', json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$fails = function (callable $fn) {
    try { $fn(); return null; } catch (OpusException $e) { return ['code' => $e->getErrorCode(), 'path' => iterator_to_array($e->getErrors(), false)[0]['meta']['errors'][0]['path'] ?? null, 'errors' => iterator_to_array($e->getErrors(), false)]; }
};
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);
$metrics = $c->get(MetricsService::class);

$st = ['A' => $hex('00e101'), 'B' => $hex('00e102'), 'C' => $hex('00e103'), 'D' => $hex('00e104')];
$jobs = ['J1' => $hex('00e201'), 'J2' => $hex('00e202'), 'J3' => $hex('00e203'), 'J4' => $hex('00e204'), 'J5' => $hex('00e205')];
try {
    // Auf LD-DEV steht eine fremde Station („Mamaki A“), die bleibt unangetastet; gezählt wird nur, was der Test anlegt
    $before = ['stations' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station'), 'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'), 'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step'), 'logs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log'), 'changes' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log')];
    echo 'Vorher in den Opus-Tabellen: ' . json_encode($before) . PHP_EOL;
    $check((int) $conn->fetchOne("SELECT (SELECT COUNT(*) FROM ld_opus_job WHERE finished_at >= '2026-11-09' AND finished_at < '2026-11-14') + (SELECT COUNT(*) FROM ld_opus_job_step WHERE finished_at >= '2026-11-09' AND finished_at < '2026-11-14') + (SELECT COUNT(*) FROM ld_opus_log WHERE created_at >= '2026-11-09' AND created_at < '2026-11-14')") === 0, 'Ausgangslage: keine fremden Daten im Testzeitraum');
    $now = '2026-11-01 00:00:00.000';
    foreach ([['A', 'MA', 10, 1, 'c1', 'regular-search'], ['B', 'MB', 20, 1, null, null], ['C', 'MC', 30, 0, null, null], ['D', 'MD', 40, 0, 'c2', 'regular-printer']] as [$k, $short, $pos, $active, $color, $icon]) {
        $conn->insert('ld_opus_station', ['id' => $bin($st[$k]), 'name' => 'Messung ' . $k, 'short_name' => $short, 'code' => 'mx_' . strtolower($short), 'position' => $pos, 'active' => $active, 'color' => $color, 'icon' => $icon, 'created_at' => $now]);
    }
    $item = $conn->fetchAssociative("SELECT oli.id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    // Zeiten in UTC (November: Berlin = UTC+1). Zeitraum 10.–12.11.2026 = 09.11. 23:00 bis 12.11. 23:00 UTC
    $job = function (string $k, string $status, string $created, ?string $finished, ?string $due, int $express) use ($conn, $jobs, $bin, $item) {
        $conn->insert('ld_opus_job', ['id' => $bin($jobs[$k]), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => $item['id'], 'order_line_item_version_id' => $item['version_id'], 'job_number' => 'MX-' . $k, 'status' => $status, 'due_at' => $due, 'express' => $express, 'finished_at' => $finished, 'created_at' => $created]);
    };
    $job('J1', 'done', '2026-11-10 08:00:00.000', '2026-11-11 10:00:00.000', '2026-11-10 23:00:00.000', 0); // pünktlich, 26 h
    $job('J2', 'done', '2026-11-10 09:00:00.000', '2026-11-12 22:30:00.000', '2026-11-10 23:00:00.000', 1); // verspätet, Express, 61,5 h
    $job('J3', 'done', '2026-11-11 07:00:00.000', '2026-11-12 23:30:00.000', null, 0); // Berlin 13.11. 00:30 → außerhalb
    $job('J4', 'in_progress', '2026-11-11 07:00:00.000', null, null, 0);
    $job('J5', 'done', '2026-11-11 06:00:00.000', '2026-11-11 12:00:00.000', null, 0); // ohne Termin, 6 h
    $n = 0;
    $step = function (string $station, string $status, ?string $ready, ?string $started, ?string $finished) use ($conn, $st, $jobs, $bin, &$n): string {
        $id = '01960000000070009000000000e3' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        $conn->insert('ld_opus_job_step', ['id' => $bin($id), 'job_id' => $bin($jobs['J4']), 'station_id' => $bin($st[$station]), 'position' => $n, 'status' => $status, 'ready_at' => $ready, 'started_at' => $started, 'finished_at' => $finished, 'created_at' => '2026-11-01 00:00:00.000']);
        return $id;
    };
    $log = function (string $stepId, string $station, string $action, string $at, ?array $new) use ($conn, $st, $jobs, $bin) {
        $conn->insert('ld_opus_log', ['id' => random_bytes(16), 'job_id' => $bin($jobs['J4']), 'job_step_id' => $bin($stepId), 'station_id' => $bin($st[$station]), 'action' => $action, 'new_value' => $new === null ? null : json_encode($new), 'actor_type' => 'user', 'created_at' => $at]);
    };
    $step('A', 'done', '2026-11-10 08:00:00.000', '2026-11-10 08:30:00.000', '2026-11-10 09:30:00.000'); // warten 30 min, Arbeit 60 min
    $step('A', 'done', '2026-11-10 09:00:00.000', '2026-11-10 11:00:00.000', '2026-11-10 11:20:00.000'); // warten 2 h, Arbeit 20 min
    $step('A', 'done', '2026-11-11 09:00:00.000', '2026-11-11 10:00:00.000', '2026-11-11 10:00:00.000'); // Fertig ohne Start
    $a4 = $step('A', 'done', '2026-11-09 08:00:00.000', '2026-11-09 09:00:00.000', '2026-11-09 10:00:00.000'); // vor dem Zeitraum
    $log($a4, 'A', 'step.blocked', '2026-11-09 08:30:00.000', ['status' => 'blocked', 'blockReasonCode' => 'misprint']); // vor dem Zeitraum
    $a5 = $step('A', 'skipped', null, null, null);
    $log($a5, 'A', 'step.skipped', '2026-11-11 09:00:00.000', ['status' => 'skipped']);
    $b1 = $step('B', 'done', null, '2026-11-11 08:00:00.000', '2026-11-11 09:00:00.000'); // ohne waitingSince (vor 0.3), Arbeit 60 min
    $log($b1, 'B', 'step.blocked', '2026-11-11 08:10:00.000', ['status' => 'blocked']); // alter Halt ohne Code → exchange, 30 min
    $log($b1, 'B', 'step.unblocked', '2026-11-11 08:40:00.000', ['status' => 'in_progress']);
    $b2 = $step('B', 'blocked', '2026-11-12 09:00:00.000', null, null);
    $log($b2, 'B', 'step.blocked', '2026-11-12 10:00:00.000', ['status' => 'blocked', 'blockReasonCode' => 'material_missing']); // offen bis Ende 23:00 → 13 h
    $step('D', 'done', '2026-11-12 08:00:00.000', '2026-11-12 08:15:00.000', '2026-11-12 08:45:00.000'); // inaktive Station mit Werten

    $m = $metrics->summary('2026-11-10', '2026-11-12', $admin);
    $save('metrics-test', $m);
    $check($m['period'] === ['from' => '2026-11-10', 'to' => '2026-11-12', 'days' => 3, 'timezone' => 'Europe/Berlin'], 'Zeitraum 10.–12.11., 3 Tage', $m['period']);
    $check(array_keys($m) === ['period', 'generatedAt', 'jobs', 'stations', 'blockReasons', 'days'], 'Felder in Vertragsreihenfolge');
    $j = $m['jobs'];
    $check([$j['finished'], $j['onTime'], $j['late'], $j['withoutDueDate'], $j['onTimeRate']] === [3, 1, 1, 1, 0.5], 'Jobs: 3 fertig (J3 nach Mitternacht Berlin außerhalb), 1 pünktlich, 1 verspätet, 1 ohne Termin, Quote 0,5', $j);
    $check($j['leadTime'] === ['count' => 3, 'avg' => 112200, 'median' => 93600, 'p90' => 221400], 'Durchlaufzeit: Mittel 31 h 10 min, Median 26 h, 90 % 61,5 h', $j['leadTime']);
    $check($j['express'] === ['finished' => 1, 'onTime' => 0, 'late' => 1, 'withoutDueDate' => 0, 'onTimeRate' => 0.0, 'leadTime' => ['count' => 1, 'avg' => 221400, 'median' => 221400, 'p90' => 221400]], 'Express getrennt, mit withoutDueDate und onTimeRate (Punkt 10)', $j['express']);
    $check(array_keys($m['stations'][0]) === ['station', 'finished', 'finishedWithoutStart', 'skipped', 'throughTime', 'waitTime', 'workTime', 'blocked'], 'Station: Felder in Vertragsreihenfolge', array_keys($m['stations'][0]));
    $mine = array_values(array_filter($m['stations'], fn ($s) => in_array($s['station']['id'], $st, true)));
    $check(array_column(array_column($mine, 'station'), 'shortName') === ['MA', 'MB', 'MD'], 'Stationen: aktive nach Position, inaktive nur mit Werten (MC fehlt, MD dabei)', array_column(array_column($m['stations'], 'station'), 'shortName'));
    $foreign = array_values(array_filter($m['stations'], fn ($s) => !in_array($s['station']['id'], $st, true)));
    $check(array_sum(array_column($foreign, 'finished')) === 0, 'fremde Stationen ohne Werte im Zeitraum', array_column(array_column($foreign, 'station'), 'name'));
    [$sa, $sb, $sd] = $mine;
    $check($sa['station'] === ['id' => $st['A'], 'name' => 'Messung A', 'shortName' => 'MA', 'position' => 10, 'color' => 'c1', 'icon' => 'regular-search', 'active' => true], 'Station A: Angaben wie stationRef', $sa['station']);
    $check([$sa['finished'], $sa['finishedWithoutStart'], $sa['skipped']] === [3, 1, 1], 'A: 3 fertig (einer vor dem Zeitraum nicht), 1 ohne Start, 1 übersprungen', [$sa['finished'], $sa['finishedWithoutStart'], $sa['skipped']]);
    $check($sa['waitTime'] === ['count' => 2, 'avg' => 4500, 'median' => 1800, 'p90' => 7200] && $sa['workTime'] === ['count' => 2, 'avg' => 2400, 'median' => 1200, 'p90' => 3600], 'A: Warte- und Bearbeitungszeit ohne „Fertig ohne Start“', [$sa['waitTime'], $sa['workTime']]);
    $check($sa['throughTime'] === ['count' => 3, 'avg' => 5800, 'median' => 5400, 'p90' => 8400], 'A: Durchlaufzeit an der Station dran bis Fertig, auch „Fertig ohne Start“ (Punkt 8)', $sa['throughTime']);
    $check($sb['throughTime']['count'] === 0, 'B: ohne waitingSince keine Durchlaufzeit an der Station');
    $check($sa['blocked'] === ['count' => 0, 'duration' => ['count' => 0, 'avg' => null, 'median' => null, 'p90' => null], 'byReason' => []], 'A: Halt vor dem Zeitraum zählt nicht', $sa['blocked']);
    $check($sb['waitTime']['count'] === 0 && $sb['workTime'] === ['count' => 1, 'avg' => 3600, 'median' => 3600, 'p90' => 3600], 'B: Schritt ohne waitingSince nur in workTime', [$sb['waitTime'], $sb['workTime']]);
    $check($sb['blocked'] === ['count' => 2, 'duration' => ['count' => 2, 'avg' => 24300, 'median' => 1800, 'p90' => 46800], 'byReason' => [['code' => 'material_missing', 'count' => 1, 'durationTotal' => 46800], ['code' => 'exchange', 'count' => 1, 'durationTotal' => 1800]]], 'B: Halte – alter ohne Code = exchange (30 min), offener bis Ende des Zeitraums (13 h)', $sb['blocked']);
    $check($sd['station']['active'] === false && $sd['finished'] === 1 && $sd['waitTime']['median'] === 900 && $sd['workTime']['median'] === 1800 && $sd['throughTime']['median'] === 2700,'D (inaktiv): Werte da', $sd);
    $check($m['blockReasons'] === [['code' => 'material_missing', 'count' => 1, 'durationTotal' => 46800], ['code' => 'exchange', 'count' => 1, 'durationTotal' => 1800]], 'Gründe gesamt nach Anzahl, dann Dauer', $m['blockReasons']);
    $check($m['days'] === [
        ['date' => '2026-11-10', 'jobsFinished' => 0, 'onTime' => 0, 'late' => 0, 'stepsFinished' => 2, 'leadTimeAvg' => null],
        ['date' => '2026-11-11', 'jobsFinished' => 2, 'onTime' => 1, 'late' => 0, 'stepsFinished' => 2, 'leadTimeAvg' => 57600],
        ['date' => '2026-11-12', 'jobsFinished' => 1, 'onTime' => 0, 'late' => 1, 'stepsFinished' => 1, 'leadTimeAvg' => 221400],
    ], 'Tageswerte je Tag (Berlin), auch ohne Jobs, mit onTime/late (Punkt 9)', $m['days']);
    $check(array_sum(array_column($m['days'], 'onTime')) === $j['onTime'] && array_sum(array_column($m['days'], 'late')) === $j['late'], 'Summe der Tage = Jobs gesamt');

    // Vorgabe und Fehler
    $d = $metrics->summary(null, null, $admin);
    $check($d['period']['days'] === 30 && $d['period']['to'] === (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d') && count($d['days']) === 30, 'ohne Angabe: letzte 30 Tage bis heute', $d['period']);
    $check(count($metrics->summary('2025-12-01', '2026-12-01', $admin)['days']) === 366, '366 Tage erlaubt');
    $e = $fails(fn () => $metrics->summary('2025-11-30', '2026-12-01', $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $e['path'] === 'to', '367 Tage → 422 to', $e);
    if (is_array($e)) { $save('metrics-invalid', ['errors' => $e['errors']]); }
    $e = $fails(fn () => $metrics->summary('2026-11-12', '2026-11-10', $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $e['path'] === 'from', 'from nach to → 422 from', $e);
    $e = $fails(fn () => $metrics->summary('2026-02-30', null, $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && $e['path'] === 'from', 'Datum 30.02. → 422 from', $e);
} catch (\Throwable $ex) {
    $check(false, 'Ausnahme: ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
} finally {
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    // 0.7: eigener Prozess der Station mit löschen
    foreach ($st as $id) { $conn->executeStatement('DELETE p FROM ld_opus_process p JOIN ld_opus_station s ON s.process_id = p.id WHERE s.id = UNHEX(?) AND (SELECT COUNT(*) FROM ld_opus_station x WHERE x.process_id = p.id) = 1', [$id]); $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $after = ['stations' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station'), 'jobs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job'), 'steps' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_step'), 'logs' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log'), 'changes' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log')];
    echo 'Nachher in den Opus-Tabellen: ' . json_encode($after) . (isset($before) && $after === $before ? ' (wie vorher)' : ' ABWEICHUNG') . PHP_EOL;
    echo 'Reste: ' . (isset($before) && $after === $before ? 0 : 'siehe oben') . PHP_EOL;
}
echo "$ok ok, $bad Fehler\n";
exit($bad ? 1 : 0);
