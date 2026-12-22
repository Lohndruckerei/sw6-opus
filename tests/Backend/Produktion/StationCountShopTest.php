<?php

declare(strict_types=1);

// Shop-Test (nur lesend): Zählvertrag Ordo 1.44 (StationCountSubscriber) und „Einrichtung ansehen“ (SetupReadAccess).
// Aufruf im Container: php /tmp/opus-StationCountShopTest.php

use Lohndruckerei\Opus\Controller\Admin\OpusAdminController;
use Lohndruckerei\Opus\Controller\Admin\OpusSetupController;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Subscriber\StationCountSubscriber;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Dotenv\Dotenv;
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
$as = static function (string ...$privileges): Context {
    $source = new AdminApiSource(Uuid::randomHex());
    $source->setPermissions($privileges);

    return new Context($source);
};
$event = static fn (array $stations, Context $context) => new class($stations, $context) {
    public array $counts = [];
    public function __construct(private readonly array $stations, private readonly Context $context) {}
    public function getStations(): array { return $this->stations; }
    public function getContext(): Context { return $this->context; }
    public function setCount(string $id, ?int $todo, int $info = 0, int $warn = 0): void { $this->counts[$id] = [$todo, $info, $warn]; }
};

// --- Summe
$check(StationCountSubscriber::sum(['a' => ['waiting' => '2', 'in_progress' => '1', 'blocked' => '1', 'upcoming' => '4', 'overdue' => '1'], 'b' => ['waiting' => 3]]) === [7, 4, 2], 'Summe über mehrere Maschinen');
$check(StationCountSubscriber::sum([]) === [0, 0, 0], 'ohne Arbeitsaufträge 0');

// --- Ereignis gegen die Zähler der Stationsliste
$list = $c->get(StationReader::class)->withCounts(Context::createDefaultContext())['stations'];
$stations = [];
$want = [];
foreach ($list as $i => $s) {
    $stations[] = ['id' => 'o' . $i, 'typeKey' => 'opus.station', 'plugin' => 'opus', 'config' => ['opusStationIds' => [$s['id']]], 'name' => $s['name']];
    $n = $s['counts'];
    $want['o' . $i] = [$n['waiting'] + $n['inProgress'] + $n['blocked'], $n['upcoming'], $n['overdue'] + $n['blocked']];
}
$stations[] = ['id' => 'm', 'typeKey' => 'opus.metrics', 'plugin' => 'opus', 'config' => [], 'name' => 'Kennzahlen'];
$stations[] = ['id' => 'fremd', 'typeKey' => 'proba.check', 'plugin' => 'proba', 'config' => [], 'name' => 'Proba'];
$stations[] = ['id' => 'liste', 'typeKey' => 'list:ld.opus.workspace/' . $list[0]['id'], 'plugin' => 'opus', 'config' => [], 'name' => 'Liste'];
$sub = $c->get(StationCountSubscriber::class);
$sub->onCounts($e = $event($stations, $as('ld_opus.viewer', 'ld_opus.metrics')));
$check(array_intersect_key($e->counts, $want) === $want, 'opus.station: dieselben Zahlen wie die Stationsliste', $e->counts);
$check(($e->counts['m'] ?? null) === [null, 0, 0], 'opus.metrics ohne Zahl');
$check(!isset($e->counts['fremd']), 'fremde Station unbeantwortet');
$check(($e->counts['liste'] ?? null) === $want['o0'], 'Typ „Liste“ der Maschine');
$sub->onCounts($e = $event($stations, $as()));
$check($e->counts === [], 'ohne Leserecht keine Antwort', $e->counts);

// --- Einrichtung ansehen
$status = static function (callable $f): int { try { return $f()->getStatusCode(); } catch (Throwable $e) { return method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500; } };
$admin = $c->get(OpusAdminController::class);
$setup = $c->get(OpusSetupController::class);
$inactive = new Request(['inactive' => '1']);
foreach (['ld_opus.setup_view' => [200, 403, 200], 'ld_opus.viewer' => [200, 200, 200], 'order:read' => [403, 403, 403]] as $privilege => $expected) {
    $ctx = $as($privilege);
    $got = [$status(fn () => $admin->stations($inactive, $ctx)), $status(fn () => $admin->stations(new Request(), $ctx)), $status(fn () => $setup->rules($ctx))];
    $check($got === $expected, $privilege . ': Einrichtung, Leiste, Regeln', $got);
}
$worker = $as('ld_opus.viewer', 'ld_opus.worker', 'ld_opus.setup_view');
$all = json_decode($admin->stations($inactive, $worker)->getContent(), true)['stations'];
$check(count($all) === (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_station'), 'Mitarbeiter mit „Einrichtung ansehen“ sieht dort alle Maschinen', count($all));
$check(json_decode($admin->stations(new Request(), $worker)->getContent(), true)['stations'] === [], 'in der Leiste weiter nur zugeordnete');
$simulate = static function (array $body): Request { $r = new Request([], $body, [], [], [], [], json_encode($body)); return $r; };
$check($status(fn () => $setup->simulate($simulate(['jobId' => Uuid::randomHex()]), $as('ld_opus.setup_view'))) === 403, 'Probelauf mit Arbeitsauftrag nur mit ld_opus.viewer');

echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
