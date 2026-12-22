<?php
// Shop-Test 0.23/0.30 (S-OP-2 a, G-F1/U-2, Ordo-Vertrag 1.35): Zuordnung Mitarbeiter ↔ Maschine aus den Ordo-Arbeitsplätzen über ordo.station_access,
// einzige Quelle: fehlt der Dienst, ist er nicht eingerichtet oder wirft er, ist die Zuordnung leer (nie alle Stationen).
// Ordos Dienst wird nachgebaut (keine Ordo-Klasse); StationAccess wird mit ihm von Hand gebaut. Schreibt nur eigene Teststationen, räumt auf.
//
// Aufruf über .github/scripts/ldtest.sh (Testfenster der Hauptsitzung):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/StationAccessOrdoShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=StationAccessOrdoShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Service\StationAccess;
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
$worker = new Context(new AdminApiSource($user)); // ohne Rechte, kein Admin → sieht nicht alles

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};

/** Nachbau von Ordos Lesedienst (admin-api.md 5.21) */
final class FakeOrdoStationAccess
{
    public int $calls = 0;

    public function __construct(public bool $configured, public array $stations, public bool $throws = false)
    {
    }

    public function version(): string { return '1.0'; }
    public function isConfigured(): bool { if ($this->throws) { throw new \RuntimeException('kaputt'); } return $this->configured; }
    public function stationsOfUser(string $userId): array { $this->calls++; return $this->stations; }
}

$ids = ['A' => '0196000000007000900000000000e101', 'B' => '0196000000007000900000000000e102', 'C' => '0196000000007000900000000000e103', 'D' => '0196000000007000900000000000e104'];
$bin = fn (string $h) => hex2bin($h);
try {
    $before = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station');
    $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
    foreach ([['A', 30, 1], ['B', 10, 1], ['C', 20, 0], ['D', 40, 1]] as [$k, $pos, $active]) {
        $conn->insert('ld_opus_station', ['id' => $bin($ids[$k]), 'name' => 'Zuordnung ' . $k, 'short_name' => 'Z' . $k, 'code' => 'za_' . strtolower($k), 'position' => $pos, 'active' => $active, 'created_at' => $now]);
    }
    $stations = [
        ['id' => 'o1', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => ['opusStationIds' => [$ids['A'], strtoupper($ids['C'])]], 'edit' => true],
        ['id' => 'o2', 'plugin' => 'opus', 'typeKey' => 'opus.station', 'config' => ['opusStationIds' => [$ids['B'], $ids['A']]], 'edit' => false],
        ['id' => 'o3', 'plugin' => 'proba', 'typeKey' => 'proba.check', 'config' => ['opusStationIds' => [$ids['D']]], 'edit' => true],
    ];
    $fake = new FakeOrdoStationAccess(true, $stations);
    $access = new StationAccess($conn, $fake);

    $check($access->usesOrdo(), 'Ordo eingerichtet');
    $a = $access->assignmentOf(strtoupper($user));
    $check($a['all'] === [$ids['B'], $ids['A']], 'sehen: B, A (nach Position, inaktive C und fremder Typ D nicht)', $a);
    $check($a['edit'] === [$ids['A']], 'arbeiten: nur A (Station mit edit; A kommt in o1 mit edit)', $a['edit']);
    $access->assignmentOf($user);
    $check($fake->calls === 1, 'ein Aufruf je Benutzer und Anfrage (Zwischenspeicher)', $fake->calls);
    $check($access->visibleStationIds($worker) === [$ids['B'], $ids['A']] && $access->workStationIds($worker) === [$ids['A']], 'visibleStationIds / workStationIds');
    $vis = $access->visibility($worker, true);
    $check($vis['mode'] === 'assigned' && !array_key_exists('source', $vis) && $vis['hint'] === null, 'visibility ohne source (0.30), ohne Hinweis', $vis);

    $access->assertStation($ids['B'], $worker, true);
    $check(true, 'lesen an B (nur ansehen) erlaubt');
    try {
        $access->assertStation($ids['B'], $worker, true, true);
        $check(false, 'arbeiten an B muss 403 geben');
    } catch (\Throwable $e) {
        $check(str_contains(get_class($e), 'OpusException') && $e->getStatusCode() === 403, 'arbeiten an B (ohne edit) → 403 OPUS__STATION_NOT_ASSIGNED', $e->getMessage());
    }
    $access->assertStation($ids['A'], $worker, true, true);
    $check(true, 'arbeiten an A (edit) erlaubt');

    $empty = new StationAccess($conn, new FakeOrdoStationAccess(true, []));
    $vis = $empty->visibility($worker, true);
    $check($vis['assignedStationIds'] === [] && str_contains((string) $vis['hint'], 'Arbeitsplätze'), 'ohne Ordo-Station: Hinweis auf die Einrichtung', $vis);

    $wirft = new FakeOrdoStationAccess(true, $stations, true);
    $wirftSpaeter = new class { public function isConfigured(): bool { return true; } public function stationsOfUser(string $userId): array { throw new \RuntimeException('kaputt'); } };
    foreach ([
        'Ordo nicht eingerichtet' => [new FakeOrdoStationAccess(false, $stations), 0],
        'ohne Ordo' => [null, 0],
        'isConfigured wirft' => [$wirft, 1],
        'stationsOfUser wirft' => [$wirftSpaeter, 1],
    ] as $label => [$service, $errors]) {
        $log = new class extends \Psr\Log\AbstractLogger { public array $lines = []; public function log($level, \Stringable|string $message, array $context = []): void { $this->lines[] = [$level, (string) $message]; } };
        $none = new StationAccess($conn, $service, $log);
        $a = $none->assignmentOf($user);
        $check($a === ['all' => [], 'edit' => []] && $none->visibleStationIds($worker) === [] && $none->workStationIds($worker) === [], "$label: leere Zuordnung, nie alle Stationen", $a);
        $vis = $none->visibility($worker, true);
        $check($vis['mode'] === 'assigned' && str_contains((string) $vis['hint'], 'Arbeitsplätzen in Ordo'), "$label: Hinweis auf die Arbeitsplätze in Ordo", $vis);
        $check(count($log->lines) === $errors, "$label: " . $errors . ' Fehler im Log', $log->lines);
    }

    $admin = new AdminApiSource($user); $admin->setIsAdmin(true);
    $check($access->visibleStationIds(new Context($admin)) === null && $access->workStationIds(new Context($admin)) === null, 'Administrator sieht und arbeitet überall (unverändert)');

    $check($c->get(StationAccess::class)->usesOrdo() === ($c->has('ordo.station_access') && $c->get('ordo.station_access')->isConfigured()), 'Container: StationAccess nutzt ordo.station_access (' . ($c->has('ordo.station_access') ? 'vorhanden' : 'fehlt') . ')');
} catch (\Throwable $ex) {
    $check(false, 'Ausnahme: ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
} finally {
    foreach ($ids as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]);
    }
    $after = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station');
    echo 'Stationen vorher/nachher: ' . ($before ?? '?') . '/' . $after . (isset($before) && $before === $after ? ' (wie vorher)' : ' ABWEICHUNG') . PHP_EOL;
}
echo "$ok ok, $bad Fehler\n";
exit($bad ? 1 : 0);
