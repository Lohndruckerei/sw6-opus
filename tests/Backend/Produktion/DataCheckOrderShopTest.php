<?php
// Shop-Test „Datenprüfung außerhalb der Reihenfolge“: Die Proba-Freigabe (proba.artwork.released) erledigt den offenen
// Schritt Datenprüfung immer; liegt er hinter einem offenen Schritt, steht im Protokoll (step.finished, reason) eine Warnung.
// Normalfall (Datenprüfung vorn) ohne Warnung. Kein neuer Log-Typ, kein neues Feld im Ereignis.
// Legt eigene Prozesse, Stationen und Jobs an (Präfix ZQ), fasst fremde Daten nicht an und räumt alles wieder ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/DataCheckOrderShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=DataCheckOrderShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\StationService;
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

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$handover = $c->get(ArtworkHandoverService::class);
$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZQ %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZQ%' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
];
$before = $foreign();

$st = []; $pr = [];
$jobX = $hex('00a901'); $jobY = $hex('00a902');
$finishLog = fn (string $jobId) => $conn->fetchAssociative("SELECT reason, actor_name FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'step.finished' ORDER BY created_at DESC LIMIT 1", [$jobId]);
try {
    foreach (['DC' => 'ZQ Prüfung', 'RP' => 'ZQ Rip'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name], 'position' => 9200 + count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['DC'] = $stations->create(['name' => 'ZQ Datenprüfung', 'shortName' => 'ZQDC', 'position' => 9210, 'processId' => $pr['DC'], 'dataCheck' => true], $admin)['id'];
    $st['RP'] = $stations->create(['name' => 'ZQ Rip', 'shortName' => 'ZQRP', 'position' => 9211, 'processId' => $pr['RP']], $admin)['id'];

    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 2", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if (count($items) < 2) {
        throw new RuntimeException('keine zwei Bestellpositionen ohne Job im Shop');
    }
    $old = '2026-11-01 08:00:00.000';
    $insertJob = function (string $id, string $number, array $item, array $rows) use ($conn, $bin, $old, $st, $pr) {
        $conn->insert('ld_opus_job', ['id' => $bin($id), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => hex2bin($item['id']), 'order_line_item_version_id' => $item['version_id'], 'job_number' => $number, 'status' => 'waiting', 'priority' => 0, 'express' => 0, 'revision' => 0, 'created_at' => $old]);
        foreach ($rows as $i => [$sid, $k]) {
            $conn->insert('ld_opus_job_step', ['id' => $bin($sid), 'job_id' => $bin($id), 'station_id' => $bin($st[$k]), 'process_id' => $bin($pr[$k]), 'position' => $i + 1, 'status' => 'waiting', 'origin_type' => 'route', 'ready_at' => $i === 0 ? $old : null, 'created_at' => $old]);
        }
    };
    $artwork = fn (array $item) => ['target' => 'opus', 'lineItemId' => $item['id'], 'versionId' => $hex('00aa91'), 'versionNumber' => 1, 'files' => []];

    // 1. Datenprüfung hinter einem offenen Schritt (Prozess steht in der Reihenfolge hinten)
    [$x1, $x2] = [$hex('00b901'), $hex('00b902')];
    $insertJob($jobX, 'ZQ-1', $items[0], [[$x1, 'RP'], [$x2, 'DC']]);
    $handover->released($artwork($items[0]), Context::createDefaultContext());
    $job = $reader->job($jobX, $admin);
    $log = $finishLog($jobX);
    $check($job['steps'][1]['status'] === 'done' && ($job['steps'][1]['finishedBy']['name'] ?? null) === 'Proba' && $job['steps'][0]['status'] === 'waiting', 'Datenprüfung hinter offenem Schritt: trotzdem erledigt (Proba), RIP bleibt offen', array_map(fn ($s) => [$s['position'], $s['status']], $job['steps']));
    $check(is_array($log) && str_starts_with((string) $log['reason'], 'Geprüft und freigegeben in Proba (Version 1) – Achtung: außerhalb der Reihenfolge erledigt, davor noch offen: ZQ Rip'), 'Protokoll step.finished mit Warnung im Grund', $log);
    $check($job['steps'][0]['ready'] === true, 'RIP ist weiter dran', $job['steps'][0]['ready']);

    // 2. Normalfall: Datenprüfung vorn, keine Warnung
    [$y1, $y2] = [$hex('00b911'), $hex('00b912')];
    $insertJob($jobY, 'ZQ-2', $items[1], [[$y1, 'DC'], [$y2, 'RP']]);
    $handover->released($artwork($items[1]), Context::createDefaultContext());
    $job = $reader->job($jobY, $admin);
    $log = $finishLog($jobY);
    $check($job['steps'][0]['status'] === 'done' && $job['steps'][1]['ready'] === true, 'Normalfall: Datenprüfung erledigt, RIP dran', array_map(fn ($s) => [$s['position'], $s['status']], $job['steps']));
    $check(is_array($log) && $log['reason'] === 'Geprüft und freigegeben in Proba (Version 1)', 'Normalfall: Grund ohne Warnung', $log);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $conn->executeStatement("DELETE FROM ld_opus_job WHERE job_number LIKE 'ZQ-%'");
    $ids = array_values(array_filter([...array_values($st), ...array_values($pr)]));
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZQ%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZQ %'");
    foreach ($ids as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job WHERE job_number LIKE 'ZQ-%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZQ%'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZQ %'");
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1], 'fremde Prozesse und Stationen unverändert');
    $check($after[2] === $before[2], 'Änderungsprotokoll wie vorher', [$before[2], $after[2]]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
