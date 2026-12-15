<?php
// Shop-Test Zuordnung Mitarbeiter ↔ Station und Flow-Vorlage „Problem melden“ (Vertrag 0.5). Legt eigene Stationen,
// einen Test-Benutzer mit Rolle, einen Job und Schritte an und räumt alles wieder ab (auch ld_opus_change_log).
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/StationAssignmentShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=StationAssignmentShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
// Die Migrationen 1796000900/1796001000 sind idempotent; der Test führt sie selbst aus, falls database:migrate noch fehlt.
declare(strict_types=1);

use Lohndruckerei\Opus\Migration\Migration1796000900OpusStationUser;
use Lohndruckerei\Opus\Migration\Migration1796001000OpusProblemFlow;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationAccess;
use Lohndruckerei\Opus\Service\StationAssignmentService;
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

(new Migration1796000900OpusStationUser())->update($conn);
(new Migration1796001000OpusProblemFlow())->update($conn);

$assign = $c->get(StationAssignmentService::class);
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

    // Liste der Mitarbeiter
    $list = $assign->list($planner)['users'];
    $mine = array_values(array_filter($list, fn ($u) => $u['userId'] === $userId))[0] ?? null;
    $check($mine !== null && $mine['name'] === 'Zora Zuordnung' && $mine['seesAll'] === false && $mine['stationIds'] === [], 'Liste: Mitarbeiter ohne Station, seesAll false', $mine);
    $pl = array_values(array_filter($list, fn ($u) => $u['userId'] === $plannerId))[0] ?? null;
    $check($pl !== null && $pl['seesAll'] === true, 'Liste: Planer seesAll true', $pl);
    $check(array_filter($list, fn ($u) => $u['username'] === 'admin') !== [], 'Liste: Shopware-Administrator dabei');

    // Ohne Zuordnung: keine Station, Hinweis
    $res = $reader->withCounts($worker);
    $check($res['stations'] === [] && $res['visibility']['mode'] === 'assigned' && is_string($res['visibility']['hint']), 'ohne Zuordnung: keine Station, Hinweis', $res['visibility']);
    $res = $reader->withCounts($planner);
    $ids = array_column($res['stations'], 'id');
    $check(in_array($st['A'], $ids, true) && in_array($st['B'], $ids, true) && $res['visibility']['mode'] === 'all' && $res['visibility']['hint'] === null, 'Planer sieht alle Stationen');
    // 0.22 (U1): nur ansehen (viewer ohne worker) sieht alle Stationen lesend, ohne Hinweis, Warteschlange ohne 403
    $viewerOnly = $as($userId, ['ld_opus.viewer']);
    $res = $reader->withCounts($viewerOnly);
    $ids = array_column($res['stations'], 'id');
    $check(in_array($st['A'], $ids, true) && in_array($st['B'], $ids, true) && $res['visibility']['mode'] === 'all' && $res['visibility']['hint'] === null, 'Nur ansehen sieht alle Stationen (0.22)', $res['visibility']);
    $check($c->get(\Lohndruckerei\Opus\Service\StationAccess::class)->visibleStationIds($viewerOnly) === null, 'Nur ansehen: keine Einschränkung der Stationen (0.22)');

    // Setzen, Konflikt, Prüfung
    $e = $fails(fn () => $assign->set($userId, [$st['A']], [$st['B']], $planner));
    $check(($e['code'] ?? null) === 'OPUS__ASSIGNMENT_CHANGED' && $e['status'] === 409 && ($e['meta']['assignment']['stationIds'] ?? null) === [], '409 bei veraltetem Stand', $e);
    $e = $fails(fn () => $assign->set($userId, [$hex('00f1ff')], [], $planner));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && ($e['meta']['errors'][0]['path'] ?? null) === 'stationIds/0', '422 unbekannte Station', $e);
    $e = $fails(fn () => $assign->set($hex('00f2ff'), [], [], $planner));
    $check(($e['code'] ?? null) === 'OPUS__USER_NOT_FOUND' && $e['status'] === 404, '404 unbekannter Benutzer', $e);
    $r = $assign->set($userId, [$st['A']], [], $planner);
    $check($r['stationIds'] === [$st['A']], 'Zuordnung A gesetzt', $r);
    $r = $assign->set($userId, [$st['A']], [$st['B']], $planner);
    $check($r['stationIds'] === [$st['A']], 'gleiche Menge: kein 409, keine Änderung');
    $log = $assign->log($userId, $planner)['entries'];
    $check(count($log) === 1 && $log[0]['action'] === 'updated' && $log[0]['actor']['name'] === 'Paula Planer' && $log[0]['newValue']['stations'] === ['Zuordnung A'] && $log[0]['oldValue']['stationIds'] === [], 'Protokoll: ein Eintrag mit alt/neu und Planer', $log);

    // Sichtbarkeit mit Zuordnung. 0.23: Ist Ordo eingerichtet (ordo.station_access), zählt die Opus-Tabelle nicht; der Testbenutzer
    // hat in Ordo keinen Arbeitsplatz → keine Maschine, Hinweis auf die Einrichtung. Sonst Rückfall wie bisher.
    $ordoOn = $access->usesOrdo();
    echo 'Quelle der Zuordnung: ' . ($ordoOn ? 'Ordo-Arbeitsplätze' : 'Opus-Tabelle') . PHP_EOL;
    $res = $reader->withCounts($worker);
    $check($ordoOn
        ? $res['stations'] === [] && $res['visibility']['source'] === 'ordo' && str_contains((string) $res['visibility']['hint'], 'Arbeitsplätze')
        : array_column($res['stations'], 'id') === [$st['A']] && $res['visibility']['assignedStationIds'] === [$st['A']] && $res['visibility']['hint'] === null,
        $ordoOn ? 'mit Ordo: Opus-Zuordnung zählt nicht, Hinweis auf die Einrichtung' : 'mit Zuordnung: nur Station A', $res['visibility']);
    $e = $fails(fn () => $access->assertStation($st['B'], $worker, true));
    $check(($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED' && $e['status'] === 403 && ($e['meta']['stationId'] ?? null) === $st['B'] && str_contains($e['detail'], 'Zuordnung B'), '403 an fremder Station', $e);
    $e = $fails(fn () => $access->assertStation($st['A'], $worker, true));
    $check($ordoOn ? ($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED' : $e === null, $ordoOn ? 'mit Ordo: auch A gesperrt (nur Opus-Tabelle)' : 'eigene Station erlaubt', $e);
    $e = $fails(fn () => $jobs->queue($st['B'], [], $worker));
    $check(($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED', 'Liste der fremden Station → 403', $e);
    $e = $fails(fn () => $jobs->queue($st['A'], [], $worker));
    $check($ordoOn ? ($e['code'] ?? null) === 'OPUS__STATION_NOT_ASSIGNED' : $e === null, $ordoOn ? 'mit Ordo: Liste von A → 403' : 'Liste der eigenen Station lesbar', $e);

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

    // Station löschen → Zuordnung verschwindet mit
    $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$st['A']]);
    $check($assign->get($userId)['stationIds'] === [], 'Station gelöscht: Zuordnung entfällt (Fremdschlüssel)');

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
    $left = (int) $conn->fetchOne('SELECT (SELECT COUNT(*) FROM ld_opus_station_user WHERE user_id IN (UNHEX(?), UNHEX(?))) + (SELECT COUNT(*) FROM `user` WHERE id IN (UNHEX(?), UNHEX(?)))', [$userId, $plannerId, $userId, $plannerId]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
