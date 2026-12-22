<?php
// Shop-Test Sichtbarkeit der Stationen ohne Ordo-Arbeitsplatz (0.30), Planer, nur ansehen (0.22), 403 an fremden Stationen und Flow-Vorlage „Problem melden“ (Vertrag 0.5). Legt eigene Stationen,
// einen Test-Benutzer mit Rolle, einen Job und Schritte an und räumt alles wieder ab (auch ld_opus_change_log).
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/StationVisibilityShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=StationVisibilityShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
// Die Migration 1796001000 ist idempotent; der Test führt sie selbst aus, falls database:migrate noch fehlt.
declare(strict_types=1);

use Lohndruckerei\Opus\Migration\Migration1796001000OpusProblemFlow;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepService;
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
$fails = function (callable $fn): ?array {
    try { $fn(); return null; } catch (OpusException $e) { $err = iterator_to_array($e->getErrors(), false)[0]; return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'meta' => $err['meta'] ?? [], 'detail' => $err['detail']]; }
};
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);

(new Migration1796001000OpusProblemFlow())->update($conn);

$reader = $c->get(StationReader::class);
$access = $c->get(StationAccess::class);
$jobs = $c->get(JobReader::class);
$steps = $c->get(StepService::class);

$st = ['A' => $hex('00f101'), 'B' => $hex('00f102')];
$userId = $hex('00f201');
$roleViewer = $hex('00f301');
$rolePlanner = $hex('00f302');
$plannerId = $hex('00f202');
$jobId = $hex('00f401');
$stepB = $hex('00f501');
$admin = new Context(new AdminApiSource($conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1')));
$as = function (string $user, array $privileges): Context {
    $source = new AdminApiSource($user);
    $source->setIsAdmin(false);
    $source->setPermissions($privileges);

    return new Context($source);
};
$worker = $as($userId, ['ld_opus.viewer', 'ld_opus.worker']);
$planner = $as($plannerId, ['ld_opus.viewer', 'ld_opus.worker', 'ld_opus.planner']);

try {
    $now = '2026-11-01 00:00:00.000';
    $locale = $conn->fetchOne("SELECT id FROM locale WHERE code = 'de-DE'");
    foreach ([['A', 'ZA', 10], ['B', 'ZB', 20]] as [$k, $short, $pos]) {
        $conn->insert('ld_opus_station', ['id' => $bin($st[$k]), 'name' => 'Zuordnung ' . $k, 'short_name' => $short, 'code' => 'zx_' . strtolower($short), 'position' => $pos, 'active' => 1, 'created_at' => $now]);
    }
    foreach ([[$roleViewer, 'Opus-Test Mitarbeiter', ['ld_opus.viewer', 'ld_opus.worker']], [$rolePlanner, 'Opus-Test Planer', ['ld_opus.viewer', 'ld_opus.worker', 'ld_opus.planner']]] as [$id, $name, $priv]) {
        $conn->insert('acl_role', ['id' => $bin($id), 'name' => $name, 'privileges' => json_encode($priv), 'created_at' => $now]);
    }
    foreach ([[$userId, 'opus-test-mitarbeiter', 'Zora', 'Zuordnung', $roleViewer], [$plannerId, 'opus-test-planer', 'Paula', 'Planer', $rolePlanner]] as [$id, $username, $first, $last, $role]) {
        $conn->insert('user', ['id' => $bin($id), 'username' => $username, 'password' => password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT), 'first_name' => $first, 'last_name' => $last, 'email' => $username . '@example.invalid', 'active' => 1, 'admin' => 0, 'locale_id' => $locale, 'created_at' => $now]);
        $conn->insert('acl_user_role', ['user_id' => $bin($id), 'acl_role_id' => $bin($role), 'created_at' => $now]);
    }

    // Ohne Zuordnung: keine Station, Hinweis
    $res = $reader->withCounts($worker);
    $check($res['stations'] === [] && $res['visibility']['mode'] === 'assigned' && str_contains((string) $res['visibility']['hint'], 'Arbeitsplätze') && !array_key_exists('source', $res['visibility']), 'ohne Ordo-Arbeitsplatz: keine Station, Hinweis auf Ordo', $res['visibility']);
    $res = $reader->withCounts($planner);
    $ids = array_column($res['stations'], 'id');
    $check(in_array($st['A'], $ids, true) && in_array($st['B'], $ids, true) && $res['visibility']['mode'] === 'all' && $res['visibility']['hint'] === null, 'Planer sieht alle Stationen');
    // 0.22 (U1): nur ansehen (viewer ohne worker) sieht alle Stationen lesend, ohne Hinweis, Warteschlange ohne 403
    $viewerOnly = $as($userId, ['ld_opus.viewer']);
    $res = $reader->withCounts($viewerOnly);
    $ids = array_column($res['stations'], 'id');
    $check(in_array($st['A'], $ids, true) && in_array($st['B'], $ids, true) && $res['visibility']['mode'] === 'all' && $res['visibility']['hint'] === null, 'Nur ansehen sieht alle Stationen (0.22)', $res['visibility']);
    $check($access->visibleStationIds($viewerOnly) === null, 'Nur ansehen: keine Einschränkung der Stationen (0.22)');

    // Ohne Ordo-Arbeitsplatz keine Arbeit an einer Maschine
    $e = $fails(fn () => $access->assertStation($st['B'], $worker, true));
    $check(($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED' && $e['status'] === 403 && ($e['meta']['stationId'] ?? null) === $st['B'] && str_contains($e['detail'], 'Zuordnung B'), '403 an fremder Station', $e);
    $e = $fails(fn () => $jobs->queue($st['B'], [], $worker));
    $check(($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED', 'Liste der fremden Station → 403', $e);

    // Job mit Schritt an B: Akte lesbar, aber ohne Arbeitsaktionen; Start → 403
    $item = $conn->fetchAssociative("SELECT oli.id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if ($item !== false) {
        $conn->insert('ld_opus_job', ['id' => $bin($jobId), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => $item['id'], 'order_line_item_version_id' => $item['version_id'], 'job_number' => 'ZX-1', 'status' => 'waiting', 'created_at' => $now]);
        $conn->insert('ld_opus_job_step', ['id' => $bin($stepB), 'job_id' => $bin($jobId), 'station_id' => $bin($st['B']), 'position' => 1, 'status' => 'waiting', 'ready_at' => $now, 'created_at' => $now]);
        $akte = $jobs->job($jobId, $worker);
        $check(!array_intersect(['start', 'finish', 'block'], $akte['steps'][0]['allowedActions']), 'Akte: an fremder Station kein start/finish/block', $akte['steps'][0]['allowedActions']);
        $akte = $jobs->job($jobId, $planner);
        $check(in_array('start', $akte['steps'][0]['allowedActions'], true), 'Akte als Planer: start erlaubt', $akte['steps'][0]['allowedActions']);
        $e = $fails(fn () => $steps->start($stepB, 'waiting', $worker));
        $check(($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED', 'Start an fremder Station → 403', $e);
        $check($conn->fetchOne('SELECT status FROM ld_opus_job_step WHERE id = UNHEX(?)', [$stepB]) === 'waiting', 'Schritt unverändert');
    } else {
        $check(false, 'keine Bestellposition im Shop für den Job-Test');
    }

    // Flow-Vorlage
    $flow = $conn->fetchAssociative('SELECT name, event_name, active FROM flow WHERE id = UNHEX(?)', [Migration1796001000OpusProblemFlow::flowId()]);
    $check($flow !== false && $flow['event_name'] === 'opus.step.problem_reported' && (int) $flow['active'] === 0, 'Flow „Problem gemeldet“ inaktiv auf opus.step.problem_reported (seit 0.6)', $flow);
    $seq = $conn->fetchAssociative('SELECT action_name, config FROM flow_sequence WHERE flow_id = UNHEX(?)', [Migration1796001000OpusProblemFlow::flowId()]);
    $cfg = $seq ? json_decode($seq['config'], true) : [];
    $tpl = $conn->fetchOne('SELECT LOWER(HEX(t.id)) FROM mail_template t JOIN mail_template_type y ON y.id = t.mail_template_type_id WHERE y.technical_name = ? AND t.id = UNHEX(?)', [Migration1796001000OpusProblemFlow::TYPE, $cfg['mailTemplateId'] ?? '00']);
    $check(($seq['action_name'] ?? null) === 'action.mail.send' && ($cfg['recipient']['type'] ?? null) === 'admin' && is_string($tpl), 'Mail an Shop-E-Mail mit eigener Vorlage', $cfg);
    $check((int) $conn->fetchOne("SELECT COUNT(*) FROM mail_template_translation tt JOIN mail_template t ON t.id = tt.mail_template_id JOIN mail_template_type y ON y.id = t.mail_template_type_id WHERE y.technical_name = ? AND tt.content_plain LIKE '%opus.blockReason%'", [Migration1796001000OpusProblemFlow::TYPE]) >= 1, 'Vorlage nennt den Grund');
    (new Migration1796001000OpusProblemFlow())->update($conn);
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM mail_template_type WHERE technical_name = ?', [Migration1796001000OpusProblemFlow::TYPE]) === 1 && (int) $conn->fetchOne('SELECT COUNT(*) FROM flow_sequence WHERE flow_id = UNHEX(?)', [Migration1796001000OpusProblemFlow::flowId()]) === 1, 'Migration ein zweites Mal: nichts doppelt');
} finally {
    $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]);
    // 0.7: eigener Prozess der Station mit löschen
    foreach ($st as $id) { $conn->executeStatement('DELETE p FROM ld_opus_process p JOIN ld_opus_station s ON s.process_id = p.id WHERE s.id = UNHEX(?) AND (SELECT COUNT(*) FROM ld_opus_station x WHERE x.process_id = p.id) = 1', [$id]); $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    foreach ([$userId, $plannerId] as $id) { $conn->executeStatement('DELETE FROM `user` WHERE id = UNHEX(?)', [$id]); }
    foreach ([$roleViewer, $rolePlanner] as $id) { $conn->executeStatement('DELETE FROM acl_role WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_change_log WHERE subject_id IN (UNHEX(?), UNHEX(?), UNHEX(?), UNHEX(?))", [$userId, $plannerId, $st['A'], $st['B']]);
    $left = (int) $conn->fetchOne('SELECT COUNT(*) FROM `user` WHERE id IN (UNHEX(?), UNHEX(?))', [$userId, $plannerId]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
