<?php
// Shop-Test „Probas Übergabe 1.8“ (Proba-Vertrag 0.9): proba.artwork.released mit internalName und part je Datei,
// baseNumber und fileMode (merged | parts) am Ereignis. Migration (part, internal_name, file_mode an ld_opus_job_file),
// Übernahme ohne die neuen Felder (abwärtskompatibel, Protokoll wie bisher), zusammengeführt, in Teilen (alle Teile samt
// Auftragsblatt in einem Ereignis = eine Version), dieselbe Version noch einmal, ungültige Werte, Ersatz-Job kopiert die Felder.
// Ruft ArtworkHandoverService direkt auf (keine Proba-Ereignisse); der Test-Job hat keine Datenprüfung, also kein
// opus.step.* an Ordo/Proba. Legt einen eigenen Prozess, eine Station und Jobs an (Präfix ZP), räumt alles ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/ProbaHandover18ShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=ProbaHandover18ShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Migration\Migration1796002100OpusJobFileParts;
use Lohndruckerei\Opus\Service\ArtworkHandoverService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\StationService;
use Shopware\Core\Defaults;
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
(new Migration1796002100OpusJobFileParts())->update($conn); // idempotent; ldtest führt keine Migrationen aus
(new Migration1796002100OpusJobFileParts())->update($conn); // zweimal: wiederholbar

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$hex = fn (string $suffix) => '01960000000070009000000000' . $suffix;
$bin = fn (string $h) => hex2bin($h);

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$handover = $c->get(ArtworkHandoverService::class);
$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZP %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZP%' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_file f JOIN ld_opus_job j ON j.id = f.job_id WHERE j.job_number NOT LIKE \'ZP18-%\''),
];
$before = $foreign();

$st = []; $pr = [];
$jobA = $hex('00c801'); $jobB = $hex('00c802');
$active = fn (string $jobId) => $conn->fetchAllAssociative(
    'SELECT kind, name, part, internal_name, file_mode, version_number FROM ld_opus_job_file WHERE job_id = UNHEX(?) AND superseded_at IS NULL ORDER BY kind, name', [$jobId]);
// MySQL speichert JSON mit eigener Schlüsselreihenfolge: Schlüssel sortieren, Listen bleiben, wie sie sind
$sortKeys = function (mixed $v) use (&$sortKeys): mixed {
    if (!is_array($v)) { return $v; }
    $v = array_map($sortKeys, $v);
    if (!array_is_list($v)) { ksort($v); }
    return $v;
};
$logs = fn (string $jobId) => array_map(fn (array $r) => ['old' => $sortKeys(json_decode((string) $r['old_value'], true)), 'new' => $sortKeys(json_decode((string) $r['new_value'], true)), 'reason' => $r['reason']],
    $conn->fetchAllAssociative("SELECT old_value, new_value, reason FROM ld_opus_log WHERE job_id = UNHEX(?) AND action = 'files.version' ORDER BY created_at, id", [$jobId]));
$released = function (string $li, int $v, array $files, array $extra = []) use ($handover, $hex) {
    return $handover->released(['target' => 'opus', 'lineItemId' => $li, 'artworkId' => $hex('00ca01'), 'versionId' => $hex(sprintf('00cb%02d', $v)),
        'versionNumber' => $v, 'version' => $v, 'files' => $files] + $extra, Context::createDefaultContext());
};

try {
    // 0. Migration
    $cols = array_column($conn->fetchAllAssociative('SHOW COLUMNS FROM ld_opus_job_file'), 'Null', 'Field');
    $check(($cols['part'] ?? null) === 'YES' && ($cols['internal_name'] ?? null) === 'YES' && ($cols['file_mode'] ?? null) === 'YES', 'Migration: part, internal_name, file_mode (nullable), wiederholbar', $cols);

    // Einrichtung: ein Prozess mit einer Station (ohne Datenprüfung), zwei Jobs an freien Bestellpositionen
    $pr['ZP'] = $processes->create(['name' => ['de-DE' => 'ZP Druck'], 'position' => 9300, 'mode' => 'rule'], $admin)['id'];
    $st['ZP'] = $stations->create(['name' => 'ZP Druck', 'shortName' => 'ZPDR', 'position' => 9310, 'processId' => $pr['ZP']], $admin)['id'];
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 2", [Defaults::LIVE_VERSION]);
    if (count($items) < 2) {
        throw new RuntimeException('keine zwei Bestellpositionen ohne Job im Shop');
    }
    $old = '2026-11-01 08:00:00.000';
    foreach ([[$jobA, 'ZP18-1', $items[0], $hex('00cc01')], [$jobB, 'ZP18-2', $items[1], $hex('00cc02')]] as [$id, $number, $item, $stepId]) {
        $conn->insert('ld_opus_job', ['id' => $bin($id), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => hex2bin($item['id']),
            'order_line_item_version_id' => $item['version_id'], 'job_number' => $number, 'status' => 'waiting', 'priority' => 0, 'express' => 0, 'revision' => 0, 'created_at' => $old]);
        $conn->insert('ld_opus_job_step', ['id' => $bin($stepId), 'job_id' => $bin($id), 'station_id' => $bin($st['ZP']), 'process_id' => $bin($pr['ZP']), 'position' => 1,
            'status' => 'waiting', 'origin_type' => 'route', 'ready_at' => $old, 'created_at' => $old]);
    }
    [$liA, $liB] = [$items[0]['id'], $items[1]['id']];

    // 1. Übergabe ohne die neuen Felder (Proba vor 1.8): wie bisher, neue Spalten null, Protokoll ohne neue Schlüssel
    $r = $released($liA, 1, [['name' => '10001_1_motiv_10x_100x50.pdf', 'kind' => 'artwork', 'pageCount' => 1], ['name' => '10001_1_auftragsblatt.pdf', 'kind' => 'job_sheet']]);
    $files = $active($jobA);
    $check($r === $jobA && count($files) === 2 && array_unique(array_merge(array_column($files, 'part'), array_column($files, 'internal_name'), array_column($files, 'file_mode'))) === [null],
        'ohne 1.8-Felder: zwei Dateien, part/internalName/fileMode null', $files);
    $l = $logs($jobA);
    $check(count($l) === 1 && $l[0]['new'] === $sortKeys(['versionNumber' => 1, 'files' => ['10001_1_motiv_10x_100x50.pdf'], 'jobSheets' => ['10001_1_auftragsblatt.pdf']]) && $l[0]['old'] === null,
        'ohne 1.8-Felder: Protokoll files.version unverändert (keine neuen Schlüssel)', $l);

    // 2. 1.8 zusammengeführt (merged): eine Druckdatei ohne Teil, interner Name übernommen
    $released($liA, 2, [
        ['name' => '270001 - 1.pdf', 'kind' => 'artwork', 'part' => null, 'internalName' => '270001 - 1-2', 'baseNumber' => '270001 - 1', 'version' => 2, 'pageCount' => 2],
        ['name' => '270001 - 1_Auftragsblatt.pdf', 'kind' => 'job_sheet', 'part' => null, 'internalName' => '270001 - 1_Auftragsblatt', 'baseNumber' => '270001 - 1', 'version' => 2],
    ], ['baseNumber' => '270001 - 1', 'fileMode' => 'merged']);
    $files = array_map(fn ($f) => ['version_number' => (int) $f['version_number']] + $f, $active($jobA));
    $check($files === [
        ['version_number' => 2, 'kind' => 'artwork', 'name' => '270001 - 1.pdf', 'part' => null, 'internal_name' => '270001 - 1-2', 'file_mode' => 'merged'],
        ['version_number' => 2, 'kind' => 'job_sheet', 'name' => '270001 - 1_Auftragsblatt.pdf', 'part' => null, 'internal_name' => '270001 - 1_Auftragsblatt', 'file_mode' => 'merged'],
    ], 'merged: Druckdatei und Auftragsblatt mit internalName und fileMode, Version 2', $files);
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_file WHERE job_id = UNHEX(?) AND superseded_at IS NOT NULL', [$jobA]) === 2, 'merged: Version 1 ersetzt (bleibt erhalten)');
    $l = $logs($jobA);
    $check(($l[1]['new'] ?? null) === $sortKeys(['versionNumber' => 2, 'files' => ['270001 - 1.pdf'], 'jobSheets' => ['270001 - 1_Auftragsblatt.pdf'], 'baseNumber' => '270001 - 1', 'fileMode' => 'merged'])
        && ($l[1]['old'] ?? null) === $sortKeys(['versionNumber' => 1, 'files' => ['10001_1_motiv_10x_100x50.pdf'], 'jobSheets' => ['10001_1_auftragsblatt.pdf']]),
        'merged: Protokoll mit baseNumber und fileMode, alter Stand ohne', $l[1] ?? null);

    // 3. 1.8 in Teilen (parts): alle Teile samt Auftragsblatt in einem Ereignis → eine Version
    $parts = [
        ['name' => '270001 - 1_a.pdf', 'kind' => 'artwork', 'part' => 'a', 'internalName' => '270001 - 1-3_a', 'pageCount' => 1],
        ['name' => '270001 - 1_b.pdf', 'kind' => 'artwork', 'part' => 'b', 'internalName' => '270001 - 1-3_b', 'pageCount' => 3],
        ['name' => '270001 - 1_Auftragsblatt.pdf', 'kind' => 'job_sheet', 'part' => null, 'internalName' => '270001 - 1_Auftragsblatt'],
    ];
    $released($liA, 3, $parts, ['baseNumber' => '270001 - 1', 'fileMode' => 'parts']);
    $files = $active($jobA);
    $check(array_map(fn ($f) => [$f['kind'], $f['part'], $f['internal_name'], $f['file_mode'], (int) $f['version_number']], $files) === [
        ['artwork', 'a', '270001 - 1-3_a', 'parts', 3], ['artwork', 'b', '270001 - 1-3_b', 'parts', 3], ['job_sheet', null, '270001 - 1_Auftragsblatt', 'parts', 3],
    ], 'parts: Teile a und b plus Auftragsblatt als eine Version', $files);
    $check((int) $conn->fetchOne('SELECT version FROM ld_opus_job WHERE id = UNHEX(?)', [$jobA]) === 3, 'parts: Datenversion 3 am Job');
    $l = $logs($jobA);
    $check(count($l) === 3 && $l[2]['new'] === $sortKeys(['versionNumber' => 3, 'files' => ['270001 - 1_a.pdf', '270001 - 1_b.pdf'], 'jobSheets' => ['270001 - 1_Auftragsblatt.pdf'],
        'baseNumber' => '270001 - 1', 'fileMode' => 'parts', 'parts' => ['a', 'b']]) && $l[2]['old']['fileMode'] === 'merged' && !isset($l[2]['old']['parts']),
        'parts: ein Protokolleintrag mit parts [a, b]; alter Stand merged', $l[2] ?? null);

    // 4. dieselbe Version noch einmal (doppelte Zustellung): nichts
    $released($liA, 3, $parts, ['baseNumber' => '270001 - 1', 'fileMode' => 'parts']);
    $check(count($logs($jobA)) === 3 && count($active($jobA)) === 3, 'dieselbe Version noch einmal: keine Änderung, kein Protokoll');

    // 5. ungültige Werte: unbekannter fileMode, Teil mit Großbuchstaben/Sonderzeichen, Teil am Auftragsblatt, leerer interner Name
    $released($liB, 1, [
        ['name' => 'x_a.pdf', 'kind' => 'artwork', 'part' => 'A_', 'internalName' => '  '],
        ['name' => 'x_b.pdf', 'kind' => 'artwork', 'part' => 'b', 'internalName' => str_repeat('n', 300)],
        ['name' => 'x_blatt.pdf', 'kind' => 'job_sheet', 'part' => 'a'],
    ], ['baseNumber' => '', 'fileMode' => 'zip']);
    $files = $active($jobB);
    $check(array_map(fn ($f) => [$f['name'], $f['part'], $f['internal_name'] === null ? null : strlen($f['internal_name']), $f['file_mode']], $files) === [
        ['x_a.pdf', null, null, null], ['x_b.pdf', 'b', 255, null], ['x_blatt.pdf', null, null, null],
    ], 'ungültig: Teil nur a–z am Druckdatei-Eintrag, interner Name gekürzt bzw. null, fileMode null', $files);
    $l = $logs($jobB);
    $check(($l[0]['new'] ?? null) === $sortKeys(['versionNumber' => 1, 'files' => ['x_a.pdf', 'x_b.pdf'], 'jobSheets' => ['x_blatt.pdf'], 'parts' => ['b']]), 'ungültig: Protokoll ohne baseNumber/fileMode', $l[0] ?? null);

    // 6. anderes Ziel: nichts
    $check($handover->released(['target' => 'supplier', 'lineItemId' => $liA, 'fileMode' => 'parts', 'files' => $parts], Context::createDefaultContext()) === null
        && count($logs($jobA)) === 3, 'target supplier: ignoriert');
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $conn->executeStatement("DELETE FROM ld_opus_job WHERE job_number LIKE 'ZP18-%'");
    $ids = array_values(array_filter([...array_values($st), ...array_values($pr)]));
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZP%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZP %'");
    foreach ($ids as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job WHERE job_number LIKE 'ZP18-%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZP%'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZP %'")
        + (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job_file WHERE job_id IN (UNHEX(?), UNHEX(?))', [$jobA, $jobB])
        + (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_log WHERE job_id IN (UNHEX(?), UNHEX(?))', [$jobA, $jobB]);
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1], 'fremde Prozesse und Stationen unverändert');
    $check($after[2] === $before[2], 'Änderungsprotokoll wie vorher', [$before[2], $after[2]]);
    $check($after[3] === $before[3], 'Dateien fremder Jobs unverändert', [$before[3], $after[3]]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
