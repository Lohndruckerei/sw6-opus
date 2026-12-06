<?php
// Shop-Test „Vokabular aus Mensura“ (Kern 0.10.1): routing/conditions liefert Kalkulationen, Materialien und Optionsgruppen
// aus den Mensura-Tabellen (nur lesend, Name in der Sprache des Benutzers, ohne Preise), ergänzt um Schlüssel aus Jobs;
// Rückfall auf die Jobs, wenn die Tabellen fehlen (simuliert über ein anderes Tabellenpräfix, Mensura bleibt unverändert).
// Legt nur einen eigenen Job an (Präfix ZV) und räumt ihn wieder ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/VocabularyShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=VocabularyShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Routing\RoutingConditionCatalog;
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
$catalog = $c->get(RoutingConditionCatalog::class);
// 0.12.2: Mensuras VocabularyProvider im Test austauschen (null = Mensura fehlt)
$mensuraVocabulary = $c->get(Lohndruckerei\Opus\Routing\MensuraVocabulary::class);
$realProvider = (function () { return $this->provider; })->call($mensuraVocabulary);
$setProvider = fn (?object $provider) => (function () use ($provider) { $this->provider = $provider; })->call($mensuraVocabulary);

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$mensuraState = fn () => [
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_mensura_material'), (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_mensura_option_value'),
    (string) $conn->fetchOne('SELECT MAX(updated_at) FROM ld_mensura_material'), (string) $conn->fetchOne('SELECT MAX(updated_at) FROM ld_mensura_option_value'),
];
$before = $mensuraState();
$jobCount = fn () => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job');
$foreignJobs = $jobCount();
$jobId = '0196000000007000900000000000d901';
$groupOf = fn (array $v, string $g) => array_values(array_filter($v['options'], fn ($x) => $x['group'] === $g))[0] ?? null;
$keys = fn (array $list) => array_column($list, 'key');

try {
    // 1. Quelle mensura (deutsch)
    $r = $catalog->vocabularyWithSource(true);
    $v = $r['vocabulary'];
    $check($r['source'] === 'mensura', 'Quelle mensura, wenn Mensura aktiv', $r['source']);
    $dbLam = $conn->fetchFirstColumn("SELECT DISTINCT v.technical_name FROM ld_mensura_option_value v JOIN ld_mensura_option_group g ON g.id = v.option_group_id WHERE g.technical_name = 'laminat'");
    $lam = $groupOf($v, 'laminat');
    $check($lam !== null && count($lam['values']) === count($dbLam) && array_diff($dbLam, $keys($lam['values'])) === [], 'Gruppe laminat mit allen Werten aus Mensura', [count($dbLam), $lam === null ? null : count($lam['values'])]);
    $deName = $conn->fetchOne("SELECT t.name FROM ld_mensura_option_group g JOIN ld_mensura_option_group_translation t ON t.ld_mensura_option_group_id = g.id
        JOIN language l ON l.id = t.language_id JOIN locale lo ON lo.id = l.locale_id WHERE g.technical_name = 'laminat' AND lo.code = 'de-DE' LIMIT 1");
    $check($lam !== null && ($deName === false || $lam['label'] === trim((string) $deName)), 'Name der Gruppe auf Deutsch aus der Übersetzung', [$lam['label'] ?? null, $deName]);
    $vDe = $conn->fetchOne("SELECT t.name FROM ld_mensura_option_value v JOIN ld_mensura_option_group g ON g.id = v.option_group_id JOIN ld_mensura_option_value_translation t ON t.ld_mensura_option_value_id = v.id
        JOIN language l ON l.id = t.language_id JOIN locale lo ON lo.id = l.locale_id WHERE g.technical_name = 'laminat' AND v.technical_name = '3j-laminat-matt' AND lo.code = 'de-DE' LIMIT 1");
    $lv = array_values(array_filter($lam['values'] ?? [], fn ($x) => $x['key'] === '3j-laminat-matt'))[0] ?? null;
    $check($lv !== null && ($vDe === false || $lv['label'] === trim((string) $vDe)), 'Wert 3j-laminat-matt mit deutschem Namen', [$lv, $vDe]);
    $dbMat = $conn->fetchFirstColumn('SELECT DISTINCT technical_name FROM ld_mensura_material WHERE active = 1 OR active IS NULL');
    $check(array_diff($dbMat, $keys($v['material'])) === [] && count($v['material']) >= count($dbMat), 'alle aktiven Materialien', [count($dbMat), count($v['material'])]);
    $dbCalc = $conn->fetchFirstColumn('SELECT DISTINCT technical_name FROM ld_mensura_calculation WHERE active = 1 OR active IS NULL');
    $check(array_diff($dbCalc, $keys($v['calculation'])) === [], 'alle aktiven Kalkulationen', [count($dbCalc), count($v['calculation'])]);
    $shapeOk = true;
    foreach ([...$v['calculation'], ...$v['material']] as $e) { $shapeOk = $shapeOk && array_keys($e) === ['key', 'label'] && is_string($e['label']) && $e['label'] !== ''; }
    foreach ($v['options'] as $g) {
        $shapeOk = $shapeOk && array_keys($g) === ['group', 'label', 'values'];
        foreach ($g['values'] as $e) { $shapeOk = $shapeOk && array_keys($e) === ['key', 'label'] && $e['label'] !== ''; }
    }
    $check($shapeOk && !str_contains(strtolower(json_encode($v)), 'price'), 'Vertragsform {key, label}, keine Preise');

    // 2. Englisch: Namen aus en-GB, sonst Systemsprache bzw. technischer Name (nie leer)
    $en = $catalog->vocabularyWithSource(false);
    $check($en['source'] === 'mensura' && count($groupOf($en['vocabulary'], 'laminat')['values'] ?? []) === count($dbLam), 'englisch: gleiche Schlüssel', $en['source']);

    // 3. conditions() über den Admin-Kontext
    $cond = $catalog->conditions($admin);
    $check($cond['source'] === 'mensura' && $groupOf($cond['vocabulary'], 'laminat') !== null, 'conditions(): source mensura mit laminat');

    // 4. Jobs ergänzen: neue Schlüssel kommen dazu, Mensura-Namen bleiben
    $item = $conn->fetchAssociative("SELECT oli.id, oli.version_id, oli.order_id, oli.order_version_id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if ($item === false) {
        throw new RuntimeException('keine Bestellposition ohne Job im Shop');
    }
    $config = ['calculation' => ['key' => 'zv-calc', 'label' => 'ZV Kalkulation'], 'material' => ['key' => 'zv-alt-material', 'label' => 'ZV altes Material'],
        'format' => ['widthMm' => 100, 'heightMm' => 100], 'motifs' => 1,
        'options' => [['group' => 'zv_alt', 'value' => 'x', 'groupLabel' => 'ZV Alt', 'valueLabel' => 'ZV X'], ['group' => 'laminat', 'value' => '3j-laminat-matt', 'groupLabel' => 'Laminat (Job)', 'valueLabel' => 'Name aus dem Job'],
            ['group' => 'laminat', 'value' => 'zv-altes-laminat', 'groupLabel' => 'Laminat (Job)', 'valueLabel' => 'ZV altes Laminat']]];
    $conn->insert('ld_opus_job', ['id' => hex2bin($jobId), 'order_id' => $item['order_id'], 'order_version_id' => $item['order_version_id'], 'order_line_item_id' => $item['id'],
        'order_line_item_version_id' => $item['version_id'], 'job_number' => 'ZV-1', 'status' => 'waiting', 'priority' => 0, 'express' => 0, 'revision' => 0,
        'configuration' => json_encode($config), 'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s.v')]);
    $v = $catalog->vocabularyWithSource(true)['vocabulary'];
    $lam = $groupOf($v, 'laminat');
    $lv = array_values(array_filter($lam['values'] ?? [], fn ($x) => $x['key'] === '3j-laminat-matt'))[0] ?? null;
    $check(in_array('zv-altes-laminat', $keys($lam['values'] ?? []), true) && $lv !== null && $lv['label'] !== 'Name aus dem Job' && $lam['label'] !== 'Laminat (Job)', 'Job ergänzt alten Wert, Mensura-Namen bleiben', [$lam['label'] ?? null, $lv]);
    $check($groupOf($v, 'zv_alt') !== null && in_array('zv-alt-material', $keys($v['material']), true) && in_array('zv-calc', $keys($v['calculation']), true), 'Job ergänzt Gruppe, Material, Kalkulation');

    // 0.12.2: Mensuras Dienst ist eingebunden; falsche Antwort oder Fehler → Rückfall auf die Jobs
    $check($realProvider !== null && method_exists($realProvider, 'forLocale'), 'Mensuras VocabularyProvider eingebunden', $realProvider === null ? null : $realProvider::class);
    foreach (['schema 0' => new class { public function forLocale(string $l): array { return ['schema' => 0, 'materials' => ['x' => 'X']]; } },
              'Fehler' => new class { public function forLocale(string $l): array { throw new \RuntimeException('kaputt'); } },
              'ohne forLocale' => new \stdClass()] as $case => $fake) {
        $setProvider($fake);
        $check($catalog->vocabularyWithSource(true)['source'] === 'jobs', 'Dienst ' . $case . ' → source jobs');
    }

    // 5. Rückfall: Mensura fehlt (kein Dienst) → nur Jobs (source jobs)
    $setProvider(null);
    $r = $catalog->vocabularyWithSource(true);
    $lam = $groupOf($r['vocabulary'], 'laminat');
    $check($r['source'] === 'jobs', 'Rückfall: kein Dienst → source jobs', $r['source']);
    $check($lam !== null && $lam['label'] === 'Laminat (Job)' && in_array('zv-altes-laminat', $keys($lam['values']), true) && $groupOf($r['vocabulary'], 'zv_alt') !== null, 'Rückfall: Werte und Namen aus den Jobs', $lam);
    if ($foreignJobs === 0) {
        $check(count($r['vocabulary']['material']) === 1 && $r['vocabulary']['material'][0]['key'] === 'zv-alt-material', 'Rückfall: nur Material aus dem ZV-Job (keine anderen Jobs im Shop)', $r['vocabulary']['material']);
    }
    $check($catalog->conditions($admin)['source'] === 'jobs', 'Rückfall: conditions() source jobs');
    $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = ?', [hex2bin($jobId)]);
    if ($jobCount() === 0) {
        $r = $catalog->vocabularyWithSource(true);
        $check($r['source'] === 'none' && $r['vocabulary'] === ['calculation' => [], 'material' => [], 'options' => []], 'ohne Dienst und ohne Jobs: source none, leer', $r['source']);
    }
    $setProvider($realProvider);
    $check($catalog->vocabularyWithSource(true)['source'] === 'mensura', 'nach dem Rückfall wieder mensura');
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $setProvider($realProvider);
    $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = ?', [hex2bin($jobId)]);
    $conn->executeStatement("DELETE FROM ld_opus_job WHERE job_number LIKE 'ZV-%'");
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_job WHERE job_number LIKE 'ZV-%'");
    $check($mensuraState() === $before, 'Mensura-Tabellen unverändert');
    $check($jobCount() === $foreignJobs, 'Anzahl Jobs wie vorher', [$foreignJobs, $jobCount()]);
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
