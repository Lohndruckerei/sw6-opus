<?php
// Shop-Test „inDefaultRoute nur am eigenen Prozess“ (README 0.7, Bestehende Routen und Regeln laufen weiter):
// - Station mit processId und inDefaultRoute=true in einen Prozess „nur per Regel“: mode und Standardstation bleiben.
// - PATCH inDefaultRoute an einer Station eines gemeinsamen Prozesses: ohne Wirkung.
// - Station ohne processId (Aufrufer vor 0.7): eigener Prozess, inDefaultRoute steuert mode wie bisher.
// Legt eigene Prozesse und Stationen an (Präfix ZK), fasst fremde Daten (Startdaten) nicht an, prüft das und räumt
// alles wieder ab, ld_opus_change_log eingeschlossen.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/InDefaultRouteShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=InDefaultRouteShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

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

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

// Stand der fremden Daten (Startdaten) vorher, zum Vergleich am Ende
$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZK %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, in_default_route, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZK%' ORDER BY id"),
    (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_change_log"),
];
$before = $foreign();

$st = []; $pr = [];
$proc = fn (string $id) => $processes->process($id, $admin);
try {
    // --- 1. Station mit processId + inDefaultRoute=true in einen Prozess „nur per Regel“
    $pr['cut'] = $processes->create(['name' => ['de-DE' => 'ZK Schneiden'], 'position' => 9040, 'mode' => 'rule'], $admin)['id'];
    foreach (['A', 'B', 'C'] as $i => $k) {
        $s = $stations->create(['name' => 'ZK Plot ' . $k, 'shortName' => 'ZKP' . $k, 'position' => 9041 + $i, 'processId' => $pr['cut'], 'inDefaultRoute' => true], $admin);
        $st['p' . $k] = $s['id'];
    }
    $p = $proc($pr['cut']);
    $check($p['mode'] === 'rule' && $p['defaultStationId'] === null && count($p['stationIds']) === 3, 'Anlegen mit processId: inDefaultRoute=true ändert mode und Standardstation nicht', [$p['mode'], $p['defaultStationId'], $p['stationIds']]);
    $processes->update($pr['cut'], ['defaultStationId' => $st['pA']], $admin);
    $s = $stations->create(['name' => 'ZK Plot D', 'shortName' => 'ZKPD', 'position' => 9044, 'processId' => $pr['cut'], 'inDefaultRoute' => true], $admin);
    $st['pD'] = $s['id'];
    $p = $proc($pr['cut']);
    $check($p['mode'] === 'rule' && $p['defaultStationId'] === $st['pA'], 'weitere Station mit inDefaultRoute=true nimmt die Standardstation nicht weg', [$p['mode'], $p['defaultStationId']]);
    $check($s['inDefaultRoute'] === false, 'inDefaultRoute abgeleitet: Prozess nur per Regel → false', $s['inDefaultRoute']);

    // --- 2. PATCH inDefaultRoute an Stationen eines gemeinsamen Prozesses: ohne Wirkung
    $stations->update($st['pB'], ['inDefaultRoute' => true], $admin);
    $p = $proc($pr['cut']);
    $check($p['mode'] === 'rule' && $p['defaultStationId'] === $st['pA'], 'PATCH inDefaultRoute=true (gemeinsamer Prozess): ohne Wirkung', [$p['mode'], $p['defaultStationId']]);
    $processes->update($pr['cut'], ['mode' => 'required'], $admin);
    $a = $stations->update($st['pA'], ['inDefaultRoute' => false], $admin);
    $p = $proc($pr['cut']);
    $check($p['mode'] === 'required' && $p['defaultStationId'] === $st['pA'] && $a['inDefaultRoute'] === true, 'PATCH inDefaultRoute=false an der Standardstation (gemeinsamer Prozess): ohne Wirkung', [$p['mode'], $p['defaultStationId'], $a['inDefaultRoute']]);
    $b = $stations->update($st['pB'], ['name' => 'ZK Plot B2', 'inDefaultRoute' => false], $admin);
    $check($b['name'] === 'ZK Plot B2' && $b['inDefaultRoute'] === false && $proc($pr['cut'])['defaultStationId'] === $st['pA'], 'andere Felder im selben PATCH werden gespeichert', [$b['name'], $b['inDefaultRoute']]);

    // --- 3. Station mit processId in einen leeren Prozess: auch dann ignoriert (Aufrufer 0.7)
    $pr['lam'] = $processes->create(['name' => ['de-DE' => 'ZK Laminieren'], 'position' => 9030, 'mode' => 'rule'], $admin)['id'];
    $l = $stations->create(['name' => 'ZK Laminator', 'shortName' => 'ZKLA', 'position' => 9031, 'processId' => $pr['lam'], 'inDefaultRoute' => true], $admin);
    $st['la'] = $l['id'];
    $p = $proc($pr['lam']);
    $check($p['mode'] === 'rule' && $p['defaultStationId'] === null, 'einzige Station mit processId und inDefaultRoute=true: Prozess bleibt nur per Regel', [$p['mode'], $p['defaultStationId']]);

    // --- 4. Aufrufer vor 0.7 (ohne processId): eigener Prozess, Kopplung wie bisher
    $o = $stations->create(['name' => 'ZK Alt', 'shortName' => 'ZKALT', 'position' => 9050, 'inDefaultRoute' => false], $admin);
    $st['alt'] = $o['id']; $pr['alt'] = $o['processId'];
    $p = $proc($pr['alt']);
    $check($p['mode'] === 'rule' && $p['defaultStationId'] === $o['id'] && $o['inDefaultRoute'] === false, 'ohne processId: eigener Prozess nur per Regel, Station ist Standard', [$p['mode'], $p['defaultStationId']]);
    $o = $stations->update($st['alt'], ['inDefaultRoute' => true], $admin);
    $p = $proc($pr['alt']);
    $check($p['mode'] === 'required' && $p['defaultStationId'] === $st['alt'] && $o['inDefaultRoute'] === true, 'eigener Prozess: PATCH inDefaultRoute=true → Pflicht', [$p['mode'], $o['inDefaultRoute']]);
    $o = $stations->update($st['alt'], ['inDefaultRoute' => false], $admin);
    $p = $proc($pr['alt']);
    $check($p['mode'] === 'rule' && $o['inDefaultRoute'] === false, 'eigener Prozess: PATCH inDefaultRoute=false → nur per Regel', [$p['mode'], $o['inDefaultRoute']]);
    $o = $stations->update($st['alt'], ['inDefaultRoute' => true, 'processId' => $pr['alt']], $admin);
    $check($proc($pr['alt'])['mode'] === 'rule', 'eigener Prozess, aber processId im PATCH (Aufrufer 0.7): inDefaultRoute ignoriert', $proc($pr['alt'])['mode']);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $ownAlt = $conn->fetchOne("SELECT LOWER(HEX(process_id)) FROM ld_opus_station WHERE short_name = 'ZKALT'");
    $ids = array_values(array_filter([...array_values($st), ...array_values($pr), is_string($ownAlt) ? $ownAlt : null]));
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZK%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZK %'");
    foreach (array_unique($ids) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZK%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZK %'");
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1], 'fremde Prozesse und Stationen (Startdaten) unverändert');
    $check($after[2] === $before[2], 'Änderungsprotokoll wie vorher (eigene Einträge entfernt)', [$before[2], $after[2]]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
