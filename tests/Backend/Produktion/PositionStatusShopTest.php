<?php
// Shop-Test Vertrag 0.6 „Stand je Position für Ordo“: Stände an der Station, Ereignisse mit Zeit/Akteur/Stand,
// customerActionRequired, opus.step.ready/skipped/problem_reported, Abbruch über Ordos Ereignisse, JobStatusProvider,
// Umhängen der Flow-Vorlage. Legt eigene Stationen und Jobs an und räumt alles wieder ab.
// Schreibt die gesammelten Ereignisse nach /tmp/opus-out/events-v06.json; ldtest.sh gibt sie aus, damit sie auf dem Host
// gegen docs/contract/schema/events.schema.json geprüft werden können.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/PositionStatusShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=PositionStatusShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
// Die Migration 1796001100 ist idempotent; der Test führt sie selbst aus, falls database:migrate noch fehlt.
declare(strict_types=1);

use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Migration\Migration1796001000OpusProblemFlow;
use Lohndruckerei\Opus\Migration\Migration1796001100OpusPositionStatus;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\JobStatusProvider;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationService;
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
    try { $fn(); return null; } catch (OpusException $e) { $err = iterator_to_array($e->getErrors(), false)[0]; return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'meta' => $err['meta'] ?? []]; }
};
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);

(new Migration1796001100OpusPositionStatus())->update($conn);

$stations = $c->get(StationService::class);
$steps = $c->get(StepService::class);
$provider = $c->get(JobStatusProvider::class);
$jobService = $c->get(JobService::class);
$dispatcher = $c->get('event_dispatcher');
$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);
$adminName = trim((string) $conn->fetchOne("SELECT CONCAT(first_name, ' ', last_name) FROM `user` WHERE id = UNHEX(?)", [$adminId]));
$proba = new Actor(LogActor::INTEGRATION, 'Proba');

// Ereignisse mitschneiden (nur die unserer Test-Jobs)
$events = [];
$ourJobs = [];
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function (OpusStepEvent $e) use (&$events, &$ourJobs) {
        if (in_array($e->getJobId(), $ourJobs, true)) {
            $events[] = $e->getValues()['opus'];
        }
    });
}
$take = function () use (&$events): array { $out = $events; $events = []; return $out; };
$names = fn (array $list) => array_column($list, 'name');
$all = [];
$ordo = fn (array $values) => new class($values) {
    public function __construct(private readonly array $values) {}
    public function getValues(): array { return $this->values; }
    public function getContext(): Context { return Context::createDefaultContext(); }
};

$jobId = $hex('00a601');
$job2 = $hex('00a602');
$stepA = $hex('00b601'); $stepB = $hex('00b602'); $stepA2 = $hex('00b603'); $stepB2 = $hex('00b604');
$created = [];
$st = [];
$flowId = Migration1796001000OpusProblemFlow::flowId();
$flowBefore = $conn->fetchAssociative('SELECT event_name, active FROM flow WHERE id = UNHEX(?)', [$flowId]);

// Sendungsgruppen, die dieser Test über den JobService erzeugt (Versand-Station vorhanden): vorher merken, danach nur
// neue, leere Gruppen löschen – bestehende Gruppen echter Bestellungen bleiben unberührt. Eine Gruppe einer echten
// Bestellung ist nie leer (der Keeper legt sie nur mit einem Job an und entfernt leere selbst).
$groupsBefore = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_shipment_group');
$cleanGroups = function () use ($conn, $groupsBefore): int {
    $empty = static fn () => $conn->fetchFirstColumn('SELECT LOWER(HEX(g.id)) FROM ld_opus_shipment_group g WHERE NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.shipment_group_id = g.id)');
    foreach (array_diff($empty(), $groupsBefore) as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE id = UNHEX(?)', [$id]);
    }

    return count(array_diff($empty(), $groupsBefore));
};

try {
    // (b) Stände an der Station
    $a = $stations->create(['name' => 'Stand A', 'shortName' => 'ZSA', 'inDefaultRoute' => true, // damit JobService eine Route findet
        'statusOnStart' => ['key' => 'zs_a_started', 'label' => 'Wird gemacht A'], 'statusOnFinish' => ['key' => 'zs_a_done', 'label' => 'A fertig']], $admin);
    $b = $stations->create(['name' => 'Stand B', 'shortName' => 'ZSB', 'inDefaultRoute' => false], $admin);
    $st = ['A' => $a['id'], 'B' => $b['id']];
    $check($a['statusOnStart'] === ['key' => 'zs_a_started', 'label' => 'Wird gemacht A'] && $a['statusOnFinish']['key'] === 'zs_a_done' && $b['statusOnStart'] === null, 'Station mit Ständen angelegt und gelesen', [$a['statusOnStart'] ?? null, $b['statusOnStart'] ?? null]);
    $e = $fails(fn () => $stations->update($st['B'], ['statusOnStart' => ['key' => 'Groß Klein', 'label' => 'x']], $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED' && ($e['meta']['errors'][0]['path'] ?? null) === 'statusOnStart', '422 bei ungültigem Schlüssel', $e);
    $e = $fails(fn () => $stations->update($st['B'], ['statusOnFinish' => ['key' => 'b_done']], $admin));
    $check(($e['code'] ?? null) === 'OPUS__VALIDATION_FAILED', '422 ohne Text', $e);
    $bb = $stations->update($st['B'], ['statusOnFinish' => ['key' => 'zs_b_done', 'label' => 'B fertig']], $admin);
    $check($bb['statusOnFinish'] === ['key' => 'zs_b_done', 'label' => 'B fertig'] && $bb['statusOnStart'] === null, 'Stand bei Fertig nachgetragen', $bb['statusOnFinish']);
    $log = $conn->fetchOne("SELECT new_value FROM ld_opus_change_log WHERE subject_id = UNHEX(?) AND action = 'updated' ORDER BY created_at DESC LIMIT 1", [$st['B']]);
    $check(is_string($log) && str_contains($log, 'zs_b_done'), 'Änderung im Protokoll der Station', $log);

    // Testposition ohne Job
    $item = $conn->fetchAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if ($item === false) {
        throw new RuntimeException('keine Bestellposition ohne Job im Shop');
    }
    $now = '2026-11-01 08:00:00.000';
    $insertJob = function (string $id, string $number, array $stepRows) use ($conn, $bin, $item, $now, &$ourJobs) {
        $ourJobs[] = $id;
        $conn->insert('ld_opus_job', ['id' => $bin($id), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => hex2bin($item['id']), 'order_line_item_version_id' => $item['version_id'], 'job_number' => $number, 'status' => 'waiting', 'priority' => 0, 'express' => 0, 'created_at' => $now]);
        foreach ($stepRows as $i => [$sid, $station]) {
            $conn->insert('ld_opus_job_step', ['id' => $bin($sid), 'job_id' => $bin($id), 'station_id' => $bin($station), 'position' => $i + 1, 'status' => 'waiting', 'origin_type' => 'manual', 'ready_at' => $i === 0 ? $now : null, 'created_at' => $now]);
        }
    };
    $insertJob($jobId, 'ZS-1', [[$stepA, $st['A']], [$stepB, $st['B']]]);

    // Start an A: Stand, Zeit, Akteur
    $steps->start($stepA, 'waiting', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.started', 'opus.job.started'], 'Start: step.started, job.started', $names($ev));
    $check(($ev[0]['statusKey'] ?? null) === 'zs_a_started' && $ev[0]['statusLabel'] === 'Wird gemacht A' && ($ev[1]['statusKey'] ?? null) === 'zs_a_started', 'Start trägt statusOnStart (auch job.started)', $ev[0]);
    $check(($ev[0]['actor']['type'] ?? null) === 'user' && $ev[0]['actor']['userId'] === $adminId && $ev[0]['actor']['name'] === $adminName && is_string($ev[0]['occurredAt']) && str_contains($ev[0]['occurredAt'], 'T'), 'Akteur und occurredAt', [$ev[0]['actor'] ?? null, $ev[0]['occurredAt'] ?? null]);
    $logAt = $conn->fetchOne("SELECT created_at FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'step.started'", [$jobId]);
    $check(abs((new DateTimeImmutable($ev[0]['occurredAt']))->getTimestamp() - (new DateTimeImmutable($logAt . ' UTC'))->getTimestamp()) < 1, 'occurredAt = Protokollzeit', [$ev[0]['occurredAt'], $logAt]);
    $s = $provider->forLineItem($item['id'], $admin);
    $check(($s['statusKey'] ?? null) === 'zs_a_started' && $s['blocked'] === null && $s['cancelled'] === null && ($s['currentStation']['id'] ?? null) === $st['A'] && is_string($s['updatedAt']), 'Provider: Stand nach Start', $s);
    // 0.29 (W3): Restzeit – A läuft, B wartet; Summen = Summe der Schritte; Grundlage station/process/default
    $r = $s['remaining'] ?? null;
    $check(is_array($r) && array_column($r['steps'], 'stepId') === [$stepA, $stepB] && array_column($r['steps'], 'status') === ['in_progress', 'waiting']
        && $r['workSeconds'] === array_sum(array_column($r['steps'], 'workSeconds')) && $r['throughSeconds'] === array_sum(array_column($r['steps'], 'throughSeconds'))
        && in_array($r['steps'][1]['basis'], ['station', 'process', 'default'], true) && ($r['steps'][1]['station']['id'] ?? null) === $st['B'], '0.29 remaining: offene Schritte mit Dauer', $r);
    $check(\Lohndruckerei\Opus\Service\StepDurationEstimator::median([5, 1, 3]) === 3 && \Lohndruckerei\Opus\Service\StepDurationEstimator::median([1, 2, 3, 4]) === 2, '0.29 Median');
    // 0.29 (W2): findByCode – Jobnummer (Strichcode), Job-ID (QR), unbekannter Code
    $byNumber = $provider->findByCode('ZS-1', $admin);
    $byId = $provider->findByCode(strtoupper($jobId), $admin);
    $check(($byNumber[0]['jobId'] ?? null) === $jobId && ($byId[0]['jobId'] ?? null) === $jobId && count($byId) === 1 && array_key_exists('remaining', $byId[0]), '0.29 findByCode: Jobnummer und Job-ID', [$byNumber[0]['jobId'] ?? null, count($byId)]);
    $check($provider->findByCode('ZS-kein-solcher-Code', $admin) === [] && $provider->findByCode('Z', $admin) === [], '0.29 findByCode: unbekannt und zu kurz leer');
    // 0.29: Code 128 (B): Start 104, Zeichen, Prüfzeichen (104 + 33·1) % 103 = 34, Stop – 3·6 + 7 Module, Summe 3·11 + 13
    $mod = \Lohndruckerei\Opus\Document\Code128::modules('A');
    $check(is_array($mod) && count($mod) === 25 && array_sum($mod) === 46 && implode('', array_slice($mod, 0, 6)) === '211214' && implode('', array_slice($mod, 12, 6)) === '131123'
        && \Lohndruckerei\Opus\Document\Code128::modules("ä") === null && str_starts_with((string) \Lohndruckerei\Opus\Document\Code128::dataUri('ZS-1'), 'data:image/'), '0.29 Code 128', $mod);

    // Problem melden: blocked + problem_reported; Freigeben: customerActionRequired false
    $steps->block($stepA, 'in_progress', 'material_missing', 'Rolle leer', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.blocked', 'opus.step.problem_reported'], 'Problem melden: blocked, dann problem_reported', $names($ev));
    $check(($ev[0]['customerActionRequired'] ?? null) === false && $ev[0]['blockReasonCode'] === 'material_missing' && $ev[1]['blockReason'] === $ev[0]['blockReason'] && $ev[1]['occurredAt'] === $ev[0]['occurredAt'], 'Material fehlt: Kunde muss nichts tun; problem_reported gleich', $ev);
    $s = $provider->forLineItem($item['id'], $admin);
    $check(($s['blocked']['blockReasonCode'] ?? null) === 'material_missing' && $s['blocked']['customerActionRequired'] === false && $s['blocked']['stepId'] === $stepA && $s['status'] === 'blocked', 'Provider: blocked', $s['blocked'] ?? null);
    $steps->unblock($stepA, 'blocked', 'Material ist da', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.unblocked'] && $ev[0]['customerActionRequired'] === false && $ev[0]['blockReasonCode'] === 'material_missing' && str_starts_with((string) $ev[0]['blockReason'], 'Material fehlt'), 'Freigeben: Grund des aufgehobenen Halts, false', $ev);
    $steps->block($stepA, 'in_progress', 'data_error', 'Kontur fehlt', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check(($ev[0]['customerActionRequired'] ?? null) === true && ($ev[1]['customerActionRequired'] ?? null) === true, 'Datenfehler: Kunde muss handeln', $ev[0] ?? null);
    $steps->unblock($stepA, 'blocked', null, $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check(($ev[0]['customerActionRequired'] ?? null) === false, 'Freigeben nach Datenfehler: false');

    // Fertig an A: Stand bei Fertig, B ist dran
    $steps->finish($stepA, 'in_progress', 'Rand prüfen', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.finished', 'opus.step.ready'] && $ev[0]['statusKey'] === 'zs_a_done' && $ev[1]['stepId'] === $stepB && $ev[1]['statusKey'] === null, 'Fertig: finished mit Stand, dann ready für B', $ev);
    $s = $provider->forLineItem($item['id'], $admin);
    $check(($s['statusKey'] ?? null) === 'zs_a_done' && $s['statusLabel'] === 'A fertig' && ($s['currentStation']['id'] ?? null) === $st['B'], 'Provider: Stand nach Fertig, B ist dran', $s);

    // Datentausch an B: nur blocked (kein problem_reported), customerActionRequired true; Freigabe durch Proba false
    $steps->blockByIntegration($stepB, $proba, 'Klärung Datentausch', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.blocked'] && $ev[0]['blockReasonCode'] === 'exchange' && $ev[0]['customerActionRequired'] === true && $ev[0]['actor'] === ['type' => 'integration', 'name' => 'Proba', 'userId' => null], 'Datentausch: nur blocked, Kunde muss handeln, Akteur Proba', $ev);
    $check(($provider->forLineItem($item['id'], $admin)['blocked']['customerActionRequired'] ?? null) === true, 'Provider: Datentausch customerActionRequired true');
    $steps->unblockByIntegration($stepB, 'waiting', $proba, 'Datentausch abgelehnt', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.unblocked'] && $ev[0]['customerActionRequired'] === false && $ev[0]['blockReasonCode'] === 'exchange', 'Freigabe nach Datentausch: false', $ev);

    // Abbruch über Ordo: B läuft → angehalten (job_cancelled), Job cancelled, nur opus.job.cancelled
    $steps->start($stepB, 'waiting', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.started'] && $ev[0]['statusKey'] === null, 'Start an B ohne Stand: statusKey null', $ev);
    $dispatcher->dispatch($ordo(['target' => ['lineItemId' => $item['id'], 'orderId' => null, 'internal' => true, 'previousTarget' => 'internal', 'target' => 'internal', 'reason' => 'x', 'actor' => 'tester']]), 'ordo.position.target_changed');
    $check($take() === [] && $conn->fetchOne('SELECT status FROM ld_opus_job WHERE id = UNHEX(?)', [$jobId]) === 'in_progress', 'target_changed mit internal true: nichts');
    $dispatcher->dispatch($ordo(['target' => ['lineItemId' => $item['id'], 'orderId' => null, 'previousSupplierId' => null, 'supplierId' => null, 'internal' => false, 'previousTarget' => 'internal', 'target' => 'supplier', 'reason' => 'Laminator ausgefallen', 'actor' => 'tester', 'source' => 'manual']]), 'ordo.position.target_changed');
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.job.cancelled'] && $ev[0]['cancelReasonCode'] === 'target_changed' && $ev[0]['cancelReason'] === 'Umgeleitet an anderen Lieferanten: Laminator ausgefallen' && $ev[0]['haltedStepId'] === $stepB && $ev[0]['jobStatus'] === 'cancelled' && $ev[0]['actor']['name'] === 'Ordo' && $ev[0]['stepId'] === null, 'Umleitung: opus.job.cancelled mit Grund und haltedStepId', $ev);
    $row = $conn->fetchAssociative('SELECT s.status, s.block_reason_code, j.status AS job_status, j.cancel_reason_code FROM ld_opus_job_step s JOIN ld_opus_job j ON j.id = s.job_id WHERE s.id = UNHEX(?)', [$stepB]);
    $check($row['status'] === 'blocked' && $row['block_reason_code'] === 'job_cancelled' && $row['job_status'] === 'cancelled' && $row['cancel_reason_code'] === 'target_changed', 'B angehalten (job_cancelled), Job abgebrochen', $row);
    $logRow = $conn->fetchAssociative("SELECT reason, actor_type, actor_name FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'job.cancelled'", [$jobId]);
    $check($logRow !== false && str_contains((string) $logRow['reason'], 'in Ordo: tester') && $logRow['actor_type'] === 'integration' && $logRow['actor_name'] === 'Ordo', 'Protokoll job.cancelled mit Ordos Akteur', $logRow);
    $s = $provider->forLineItem($item['id'], $admin);
    $check($s['status'] === 'cancelled' && $s['currentStation'] === null && ($s['cancelled']['cancelReasonCode'] ?? null) === 'target_changed' && is_string($s['cancelled']['cancelledAt']), 'Provider: cancelled', $s);
    $check(array_key_exists('remaining', $s) && $s['remaining'] === null, '0.29 remaining null bei abgebrochenem Job', $s['remaining'] ?? 'fehlt');
    $dispatcher->dispatch($ordo(['target' => ['lineItemId' => $item['id'], 'internal' => false, 'previousTarget' => 'internal', 'reason' => 'nochmal', 'actor' => 'tester']]), 'ordo.position.target_changed');
    $check($take() === [] && (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'job.cancelled'", [$jobId]) === 1, 'zweiter Abbruch: nichts (idempotent)');
    $e = $fails(fn () => $steps->unblock($stepB, 'blocked', null, $admin));
    $check(($e['code'] ?? null) === 'OPUS__JOB_CANCELLED', 'Freigeben am abgebrochenen Job → Fehler', $e);

    // Neuer Job über JobService: job.created, dann step.ready (Job-ID erst beim Anlegen bekannt → vorher mitschneiden)
    $dispatcher->addListener(OpusStepEvent::JOB_CREATED, function (OpusStepEvent $e) use (&$ourJobs) { $ourJobs[] = $e->getJobId(); }, 100);
    $newId = $jobService->createForLineItem($item['id'], $admin, 'Ordo', 'Test 0.6');
    $created[] = $newId;
    $ev = $take(); $all = [...$all, ...$ev];
    $check($newId !== $jobId && array_slice($names($ev), 0, 2) === ['opus.job.created', 'opus.step.ready'] && $ev[0]['actor'] === ['type' => 'integration', 'name' => 'Ordo', 'userId' => null] && is_string($ev[1]['stepId']) && is_string($ev[1]['stationName']), 'Anlegen: job.created, dann step.ready mit Station', $names($ev));
    $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$newId]);

    // Überspringen und Fertig: skipped → ready → finished → job.finished; Storno danach wird übergangen
    $insertJob($job2, 'ZS-2', [[$stepA2, $st['A']], [$stepB2, $st['B']]]);
    $steps->skip($stepA2, 'waiting', 'Kunde holt ab', $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.step.skipped', 'opus.step.ready'] && $ev[0]['skipReason'] === 'Kunde holt ab' && $ev[1]['stepId'] === $stepB2, 'Überspringen: skipped mit Grund, dann ready', $ev);
    $steps->finish($stepB2, 'waiting', null, $admin);
    $ev = $take(); $all = [...$all, ...$ev];
    // A übersprungen → B ist der erste begonnene Schritt, also auch job.started
    $check($names($ev) === ['opus.step.started', 'opus.job.started', 'opus.step.finished', 'opus.job.finished'] && $ev[0]['statusKey'] === null && $ev[2]['statusKey'] === 'zs_b_done', 'Fertig ohne Start: started, job.started, finished (Stand B), job.finished', $names($ev));
    $s = $provider->forLineItem($item['id'], $admin);
    $check($s['jobId'] === $job2 && $s['status'] === 'done' && is_string($s['finishedAt']) && $s['statusKey'] === 'zs_b_done', 'Provider: fertiger Job mit finishedAt', $s);
    $check(count($provider->forOrder(bin2hex($item['order_id']), $admin)) >= 1, 'forOrder liefert Einträge');
    $dispatcher->dispatch($ordo(['position' => ['positionId' => null, 'lineItemId' => $item['id'], 'orderId' => null, 'from' => 'in_production', 'to' => 'cancelled', 'reason' => 'Kunde storniert', 'actor' => 'tester']]), 'ordo.position.state_changed');
    $check($take() === [] && $conn->fetchOne('SELECT status FROM ld_opus_job WHERE id = UNHEX(?)', [$job2]) === 'done'
        && (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'job.cancel_ignored'", [$job2]) === 1, 'Storno bei fertigem Job: bleibt fertig, nur Protokoll');

    // Storno eines wartenden Jobs
    $conn->executeStatement("UPDATE ld_opus_job SET status = 'waiting' WHERE id = UNHEX(?)", [$job2]);
    $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'waiting', finished_at = NULL WHERE id = UNHEX(?)", [$stepB2]);
    $dispatcher->dispatch($ordo(['position' => ['lineItemId' => $item['id'], 'to' => 'in_production']]), 'ordo.position.state_changed');
    $check($take() === [], 'state_changed nicht cancelled: nichts');
    $dispatcher->dispatch($ordo(['position' => ['lineItemId' => $item['id'], 'to' => 'cancelled', 'reason' => 'Kunde storniert', 'actor' => 'tester']]), 'ordo.position.state_changed');
    $ev = $take(); $all = [...$all, ...$ev];
    $check($names($ev) === ['opus.job.cancelled'] && $ev[0]['cancelReasonCode'] === 'position_cancelled' && $ev[0]['cancelReason'] === 'Position storniert: Kunde storniert' && $ev[0]['haltedStepId'] === null, 'Storno: position_cancelled, kein Schritt lief', $ev);

    // Flow-Vorlage umhängen: nur inaktiv und unverändert
    if ($flowBefore !== false) {
        $conn->executeStatement("UPDATE flow SET event_name = 'opus.step.blocked', active = 1 WHERE id = UNHEX(?)", [$flowId]);
        (new Migration1796001100OpusPositionStatus())->update($conn);
        $check($conn->fetchOne('SELECT event_name FROM flow WHERE id = UNHEX(?)', [$flowId]) === 'opus.step.blocked', 'aktiver Flow bleibt auf opus.step.blocked');
        $conn->executeStatement("UPDATE flow SET active = 0 WHERE id = UNHEX(?)", [$flowId]);
        (new Migration1796001100OpusPositionStatus())->update($conn);
        $check($conn->fetchOne('SELECT event_name FROM flow WHERE id = UNHEX(?)', [$flowId]) === 'opus.step.problem_reported', 'inaktiver, unveränderter Flow hängt an opus.step.problem_reported');
    } else {
        $check(false, 'Flow „Problem gemeldet“ fehlt (Migration 1796001000)');
    }
    $flowEvents = array_keys($c->get(Shopware\Core\Framework\Event\BusinessEventCollector::class)->collect(Context::createDefaultContext())->getElements());
    $check(!array_diff(['opus.step.problem_reported', 'opus.step.ready', 'opus.step.skipped', 'opus.job.cancelled'], $flowEvents), 'neue Ereignisse im Flow Builder wählbar');

} catch (Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    @mkdir('/tmp/opus-out', 0777, true);
    file_put_contents('/tmp/opus-out/events-v06.json', json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo 'Ereignisse mitgeschnitten: ' . count($all) . PHP_EOL;
    foreach ([$jobId, $job2, ...$created] as $id) { $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    foreach ($st as $id) {
        $conn->executeStatement('DELETE p FROM ld_opus_process p JOIN ld_opus_station s ON s.process_id = p.id WHERE s.id = UNHEX(?) AND (SELECT COUNT(*) FROM ld_opus_station x WHERE x.process_id = p.id) = 1', [$id]); // 0.7: eigener Prozess der Station
        $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]);
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    if ($flowBefore !== false) {
        // Stand vor dem Test wiederherstellen, dann wie database:migrate umhängen
        $conn->executeStatement('UPDATE flow SET event_name = ?, active = ? WHERE id = UNHEX(?)', [$flowBefore['event_name'], $flowBefore['active'], $flowId]);
        (new Migration1796001100OpusPositionStatus())->update($conn);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job WHERE job_number LIKE 'ZS-%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name IN ('ZSA', 'ZSB')");
    $left += $cleanGroups();
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
