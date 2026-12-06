<?php
// Shop-Test „Einstellung aus der Bestellung“ (Vertrag 0.10, N11): Regelaktion setSettingFromOrder (Optionsgruppe oder
// Material → Einstellung, optional map), Herkunft rule mit orderSource, Ablauf mit orderValue und den Gründen unmapped,
// order_value_ignored, order_value_missing; Vorrang wie setSetting; Prüfung beim Speichern (422); Simulator mit Entwurf;
// Kurzform der Regel; Job-Anlage mit gespeicherter Regel (Akte, Laufzettel „aus Bestellung“).
// Legt eigene Einstellungsarten, Prozesse, Stationen, eine Regel und Jobs an (Präfix ZN), setzt die Mensura-Konfiguration
// nur vorübergehend in den Payload einer Bestellposition (danach wie vorher), löst keine opus.*-Ereignisse aus (eigener
// Dispatcher) und räumt alles wieder ab.
//
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/OrderSettingShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=OrderSettingShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Document\JobTicketData;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Routing\RoutingRuleSummary;
use Lohndruckerei\Opus\Routing\RoutingRuleValidator;
use Lohndruckerei\Opus\Routing\RoutingSimulator;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\SettingTypeService;
use Lohndruckerei\Opus\Service\StationService;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\EventDispatcher\EventDispatcher;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create('prod', false, $classLoader);
$kernel->boot();
$c = $kernel->getContainer();
$lamName = $c->get(Lohndruckerei\Opus\Routing\MensuraVocabulary::class)->read(true)[2]['laminat']['label'] ?? 'laminat';
$conn = $c->get(Doctrine\DBAL\Connection::class);

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$fails = function (callable $fn): ?array {
    try { $fn(); } catch (\Shopware\Core\Framework\HttpException $e) { return ['code' => $e->getErrorCode(), 'status' => $e->getStatusCode(), 'params' => $e->getParameters()]; }
    return null;
};

$types = $c->get(SettingTypeService::class);
$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$engine = $c->get(RoutingEngine::class);
$validator = $c->get(RoutingRuleValidator::class);
$simulator = $c->get(RoutingSimulator::class);
$ruleService = $c->get(RoutingRuleService::class);
$original = $c->get(JobService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($original, 'actorResolver'), $conn, new EventDispatcher(), $engine, $prop($original, 'shipmentGroupKeeper'));

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$foreign = fn () => [
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, mode, LOWER(HEX(default_station_id)) def, active, position FROM ld_opus_process WHERE name NOT LIKE 'ZN %' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, LOWER(HEX(process_id)) pid, active, position FROM ld_opus_station WHERE short_name NOT LIKE 'ZN%' ORDER BY id"),
    $conn->fetchAllAssociative("SELECT `key`, `repeat`, active FROM ld_opus_setting_type WHERE `key` NOT LIKE 'zn\\_%' ORDER BY `key`"),
    $conn->fetchAllAssociative("SELECT LOWER(HEX(id)) id, name, actions, active FROM ld_opus_routing_rule WHERE name NOT LIKE 'ZN %' ORDER BY id"),
    (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_change_log'),
];
$before = $foreign();

$ty = []; $st = []; $pr = []; $jobs = []; $payloads = []; $ruleIds = [];
// Hilfen: Schritt eines Prozesses, Einstellung am Schritt, Aktion im Ablauf
$stepOf = fn (array $r, string $pid) => array_values(array_filter($r['steps'], fn ($s) => $s['processId'] === $pid))[0] ?? null;
$setting = fn (?array $step, string $key) => $step === null ? null : (array_values(array_filter($step['settings'], fn ($s) => $s['key'] === $key))[0] ?? null);
$act = fn (array $r, string $rule, int $i) => (array_values(array_filter($r['trace'], fn ($t) => $t['name'] === $rule))[0]['actions'][$i] ?? null);
$rule = fn (string $name, int $prio, array $actions, mixed $cond = null) => ['id' => null, 'name' => $name, 'priority' => $prio, 'conditions' => $cond, 'actions' => $actions, 'draft' => false];
$cfg = fn (array $options, ?array $material = ['zn-folie', 'ZN Folie 7J weiß']) => [
    'calculation' => ['key' => 'zn-calc', 'label' => 'ZN'],
    'material' => $material !== null ? ['key' => $material[0], 'label' => $material[1]] : null,
    'format' => ['widthMm' => 500, 'heightMm' => 300], 'motifs' => 1,
    'options' => array_map(fn ($g, $v) => ['group' => $g, 'value' => $v[0], 'groupLabel' => 'ZN ' . ucfirst($g), 'valueLabel' => $v[1]], array_keys($options), $options),
];
$run = function (array $configuration, array $rules) use ($engine) {
    usort($rules, static fn (array $a, array $b) => [-$a['priority'], $a['name']] <=> [-$b['priority'], $b['name']]);

    return $engine->run(RoutingInput::fromConfiguration($configuration, 1, false), $rules, true);
};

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
    // --- Aufbau: Einstellungsarten, Prozesse, Stationen
    $ty['lam'] = $types->create(['key' => 'zn_lam', 'name' => ['de-DE' => 'ZN Laminat', 'en-GB' => 'ZN laminate'], 'kind' => 'select',
        'options' => [['key' => 'a-matt', 'name' => ['de-DE' => 'A matt']], ['key' => 'b-glanz', 'name' => ['de-DE' => 'B glänzend']]]], $admin)['id'];
    $ty['mat'] = $types->create(['key' => 'zn_mat', 'name' => ['de-DE' => 'ZN Material'], 'kind' => 'text'], $admin)['id'];
    $ty['num'] = $types->create(['key' => 'zn_num', 'name' => ['de-DE' => 'ZN Lagen'], 'kind' => 'number'], $admin)['id'];
    foreach (['lam' => 'ZN Laminieren', 'druck' => 'ZN Druck', 'aus' => 'ZN Aus'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name], 'position' => 9300 + count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['lam'] = $stations->create(['name' => 'ZN Laminieren', 'shortName' => 'ZNLAM', 'position' => 9310, 'processId' => $pr['lam']], $admin)['id'];
    $st['druck'] = $stations->create(['name' => 'ZN Druck', 'shortName' => 'ZNDR', 'position' => 9311, 'processId' => $pr['druck']], $admin)['id'];
    $st['aus'] = $stations->create(['name' => 'ZN Aus', 'shortName' => 'ZNAUS', 'position' => 9312, 'processId' => $pr['aus']], $admin)['id'];
    $addLam = ['type' => 'addProcess', 'processId' => $pr['lam']];
    $addDruck = ['type' => 'addProcess', 'processId' => $pr['druck']];
    $fromLam = fn (array $extra = []) => ['type' => 'setSettingFromOrder', 'processId' => $pr['lam'], 'settingKey' => 'zn_lam', 'source' => ['type' => 'option', 'group' => 'laminat']] + $extra;
    $fromMat = fn (string $pid) => ['type' => 'setSettingFromOrder', 'processId' => $pid, 'settingKey' => 'zn_mat', 'source' => ['type' => 'material']];
    $base = [$rule('ZN Laminat', 20, [$addLam, $addDruck, $fromLam(['map' => ['kein' => null, 'alt-matt' => 'a-matt']])]), $rule('ZN Material', 5, [$fromMat($pr['druck']), $fromMat($pr['lam'])])];

    // 1. Laminat-Schlüssel = Option, Material als Name
    $r = $run($cfg(['laminat' => ['a-matt', 'A matt laut Mensura']]), $base);
    $s = $setting($stepOf($r, $pr['lam']), 'zn_lam');
    $check($s !== null && $s['value'] === 'a-matt' && $s['origin']['type'] === 'rule' && $s['origin']['ruleName'] === 'ZN Laminat', 'Laminat a-matt aus der Option übernommen (Herkunft rule)', $s);
    $check(($s['origin']['orderSource'] ?? null) == ['type' => 'option', 'group' => 'laminat', 'groupLabel' => 'ZN Laminat', 'key' => 'a-matt', 'label' => 'A matt laut Mensura'], 'orderSource mit Gruppe, Name und Schlüssel', $s['origin']['orderSource'] ?? null);
    $m = $setting($stepOf($r, $pr['druck']), 'zn_mat');
    $check($m !== null && $m['value'] === 'ZN Folie 7J weiß' && ($m['origin']['orderSource']['type'] ?? null) === 'material' && $m['origin']['orderSource']['key'] === 'zn-folie' && $m['origin']['orderSource']['group'] === null, 'Material (text) = Name aus der Bestellung, an Druck', $m);
    $check(($setting($stepOf($r, $pr['lam']), 'zn_mat')['value'] ?? null) === 'ZN Folie 7J weiß', 'Material auch an Laminieren');
    $a = $act($r, 'ZN Laminat', 2);
    $check($a['type'] === 'setSettingFromOrder' && $a['applied'] === true && $a['reason'] === null && ($a['orderValue']['key'] ?? null) === 'a-matt' && $a['setting']['value'] === 'a-matt', 'Ablauf: angewendet mit orderValue', $a);

    // 2. map: abweichender Schlüssel → Option, null → ignoriert
    $r = $run($cfg(['laminat' => ['alt-matt', 'Alt matt']]), $base);
    $s = $setting($stepOf($r, $pr['lam']), 'zn_lam');
    $check(($s['value'] ?? null) === 'a-matt' && $s['origin']['orderSource']['key'] === 'alt-matt', 'map: alt-matt → a-matt', $s);
    $r = $run($cfg(['laminat' => ['kein', 'kein Laminat']]), $base);
    $a = $act($r, 'ZN Laminat', 2);
    $check($a['applied'] === false && $a['reason'] === 'order_value_ignored' && $a['orderValue']['key'] === 'kein' && $setting($stepOf($r, $pr['lam']), 'zn_lam') === null, 'map null: order_value_ignored, nicht gesetzt', $a);
    $check(str_contains((string) $a['info'], 'ignoriert'), 'info ignoriert', $a['info']);

    // 3. nicht abbildbar → unmapped, Job/Route trotzdem vollständig
    $r = $run($cfg(['laminat' => ['anti', 'Anti-Graffiti']]), $base);
    $a = $act($r, 'ZN Laminat', 2);
    $check($a['applied'] === false && $a['reason'] === 'unmapped' && $a['orderValue']['label'] === 'Anti-Graffiti' && $a['setting'] === null, 'unmapped bei unbekanntem Wert', $a);
    $check(str_contains((string) $a['info'], '„Anti-Graffiti“ (anti)') && str_contains((string) $a['info'], 'ZN Laminat'), 'info nennt Wert und Einstellung', $a['info']);
    $check($stepOf($r, $pr['lam']) !== null && $setting($stepOf($r, $pr['lam']), 'zn_lam') === null, 'Laminieren bleibt in der Route, ohne Laminat');

    // 4. fehlt in der Bestellung → order_value_missing
    $r = $run($cfg([], null), $base);
    $a = $act($r, 'ZN Laminat', 2);
    $check($a['reason'] === 'order_value_missing' && $a['orderValue'] === null && str_contains((string) $a['info'], 'Option „' . $lamName . '“'), 'Option nicht gewählt: order_value_missing, Gruppe mit Namen aus dem Vokabular', $a);
    $a = $act($r, 'ZN Material', 0);
    $check($a['reason'] === 'order_value_missing' && str_contains((string) $a['info'], 'Kein Material'), 'kein Material: order_value_missing', $a);
    // 0.12.1: Bestellung ohne Namen → Namen aus dem Vokabular (Mensura), sonst Schlüssel
    $noLabels = $cfg([]); $noLabels['options'] = [['group' => 'laminat', 'value' => 'anti']];
    $r = $run($noLabels, $base);
    $a = $act($r, 'ZN Laminat', 2);
    $check($a['reason'] === 'unmapped' && str_contains((string) $a['info'], 'Option „' . $lamName . '“ = „anti“') && $a['orderValue']['label'] === null, 'unmapped ohne Namen: Gruppe aus dem Vokabular, Wert als Schlüssel', $a['info'] ?? $a);

    // 5. Vorrang: setSetting mit höherer Priorität gewinnt; Übernahme meldet setting_already_set
    $fixed = $rule('ZN Fest', 30, [['type' => 'setSetting', 'processId' => $pr['lam'], 'settingKey' => 'zn_lam', 'value' => 'b-glanz']]);
    $r = $run($cfg(['laminat' => ['a-matt', 'A matt']]), [...$base, $fixed]);
    $a = $act($r, 'ZN Laminat', 2);
    $check(($setting($stepOf($r, $pr['lam']), 'zn_lam')['value'] ?? null) === 'b-glanz' && $a['reason'] === 'setting_already_set' && $a['setting']['value'] === 'a-matt' && $a['orderValue']['key'] === 'a-matt', 'höhere Regel gewinnt, Übernahme setting_already_set', $a);
    // umgekehrt: Übernahme mit höherer Priorität gewinnt gegen setSetting
    $r = $run($cfg(['laminat' => ['a-matt', 'A matt']]), [$rule('ZN Laminat', 20, [$addLam, $fromLam()]), $rule('ZN Fest', 10, $fixed['actions'])]);
    $check(($setting($stepOf($r, $pr['lam']), 'zn_lam')['value'] ?? null) === 'a-matt' && $act($r, 'ZN Fest', 0)['reason'] === 'setting_already_set', 'Übernahme vor niedrigerer Regel');
    // zwei Quellen für denselben Schlüssel: erste fehlt, zweite greift (S6 laminat/veredelung)
    $two = [$rule('ZN Laminat', 20, [$addLam, $fromLam(), ['type' => 'setSettingFromOrder', 'processId' => $pr['lam'], 'settingKey' => 'zn_lam', 'source' => ['type' => 'option', 'group' => 'veredelung'], 'map' => ['lam-b' => 'b-glanz']]])];
    $r = $run($cfg(['veredelung' => ['lam-b', 'Laminat B']]), $two);
    $check(($setting($stepOf($r, $pr['lam']), 'zn_lam')['value'] ?? null) === 'b-glanz' && $act($r, 'ZN Laminat', 1)['reason'] === 'order_value_missing' && $act($r, 'ZN Laminat', 2)['applied'] === true, 'zweite Quelle greift, wenn die erste fehlt');

    // 6. Prozess nicht in der Route
    $r = $run($cfg(['laminat' => ['a-matt', 'A matt']]), [$rule('ZN Aus', 5, [['type' => 'setSettingFromOrder', 'processId' => $pr['aus'], 'settingKey' => 'zn_lam', 'source' => ['type' => 'option', 'group' => 'laminat']]])]);
    $a = $act($r, 'ZN Aus', 0);
    $check($a['applied'] === false && $a['reason'] === 'process_not_in_route' && $a['orderValue']['key'] === 'a-matt', 'Prozess nicht in der Route: process_not_in_route (mit orderValue)', $a);

    // 7. Zahl nur über map
    $num = fn (array $extra) => [$rule('ZN Zahl', 5, [$addDruck, ['type' => 'setSettingFromOrder', 'processId' => $pr['druck'], 'settingKey' => 'zn_num', 'source' => ['type' => 'option', 'group' => 'lagen']] + $extra])];
    $r = $run($cfg(['lagen' => ['3', 'drei']]), $num([]));
    $check($act($r, 'ZN Zahl', 1)['reason'] === 'unmapped', 'number ohne map: unmapped');
    $r = $run($cfg(['lagen' => ['3', 'drei']]), $num(['map' => ['3' => 3]]));
    $check(($setting($stepOf($r, $pr['druck']), 'zn_num')['value'] ?? null) === 3, 'number mit map 3 → 3', $act($r, 'ZN Zahl', 1));

    // 8. Prüfung beim Speichern (422-Fehlerliste)
    $paths = fn (array $actions) => array_column($validator->validateActions($actions, true), 'path');
    $check($paths([$fromLam(['map' => ['kein' => null, 'x' => 'a-matt']]), $fromMat($pr['druck'])]) === [], 'gültige Aktionen ohne Fehler');
    $check($paths([$fromLam(['map' => ['x' => 'gibt-es-nicht']])]) === ['actions/0/map/x'], 'map-Wert passt nicht → actions/0/map/x', $paths([$fromLam(['map' => ['x' => 'gibt-es-nicht']])]));
    $check($paths([['type' => 'setSettingFromOrder', 'processId' => $pr['lam'], 'settingKey' => 'zn_lam', 'source' => ['type' => 'option']]]) === ['actions/0/source'], 'Quelle ohne Gruppe → actions/0/source');
    $check($paths([['type' => 'setSettingFromOrder', 'processId' => $pr['lam'], 'settingKey' => 'zn_lam', 'source' => ['type' => 'material', 'group' => 'x']]]) === ['actions/0/source'], 'material mit Gruppe → actions/0/source');
    $check($paths([['type' => 'setSettingFromOrder', 'processId' => $pr['lam'], 'settingKey' => 'gibt_es_nicht', 'source' => ['type' => 'material']]]) === ['actions/0/settingKey'], 'unbekannte Einstellungsart → actions/0/settingKey');
    $check($paths([$fromLam(['value' => 'a-matt'])]) === ['actions/0/value'], 'fremdes Feld value → actions/0/value');
    $check($paths([$fromLam(['map' => ['a', 'b']])]) === ['actions/0/map'], 'map als Liste → actions/0/map');
    $check($paths([['type' => 'setSettingFromOrder', 'settingKey' => 'zn_lam', 'source' => ['type' => 'material']]]) === ['actions/0/processId'], 'ohne Prozess → actions/0/processId');

    // 9. Simulator mit Entwurf (Vertragsform)
    $sim = $simulator->simulate(['configuration' => $cfg(['laminat' => ['a-matt', 'A matt']]), 'quantity' => 1,
        'draftRule' => ['name' => 'ZN Entwurf', 'priority' => 99, 'active' => true, 'conditions' => null, 'actions' => [$addLam, $fromLam()]]], $admin);
    $t = array_values(array_filter($sim['trace'], fn ($x) => $x['name'] === 'ZN Entwurf'))[0] ?? null;
    $sa = $t['actions'][1] ?? null;
    $check($sa !== null && $sa['type'] === 'setSettingFromOrder' && $sa['applied'] === true && $sa['orderValue']['key'] === 'a-matt' && $sa['process']['id'] === $pr['lam'] && $sa['setting']['valueLabel'] === 'A matt', 'Simulator: Ablauf mit orderValue, process, setting', $sa);
    $check(!array_key_exists('orderValue', $t['actions'][0]), 'Simulator: orderValue nur bei setSettingFromOrder');
    $simStep = array_values(array_filter($sim['steps'], fn ($x) => ($x['process']['id'] ?? null) === $pr['lam']))[0] ?? null;
    $ss = array_values(array_filter($simStep['settings'] ?? [], fn ($x) => $x['key'] === 'zn_lam'))[0] ?? null;
    $check($ss !== null && $ss['origin']['type'] === 'rule' && ($ss['origin']['draft'] ?? false) === true && ($ss['origin']['orderSource']['key'] ?? null) === 'a-matt', 'Simulator: Schritt-Einstellung mit orderSource', $ss);
    // ohne Namen (Simulator ohne label): text-Wert = Schlüssel, label null
    $sim = $simulator->simulate(['configuration' => ['material' => ['key' => 'zn-ohne-name'], 'options' => []], 'quantity' => 1,
        'draftRule' => ['name' => 'ZN Entwurf', 'priority' => 99, 'active' => true, 'conditions' => null, 'actions' => [$addDruck, $fromMat($pr['druck'])]]], $admin);
    $t = array_values(array_filter($sim['trace'], fn ($x) => $x['name'] === 'ZN Entwurf'))[0] ?? null;
    $check(($t['actions'][1]['setting']['value'] ?? null) === 'zn-ohne-name' && array_key_exists('label', $t['actions'][1]['orderValue']) && $t['actions'][1]['orderValue']['label'] === null, 'ohne Namen: Schlüssel als Text, label null', $t['actions'][1] ?? null);
    // 0.12.1: Material ohne Namen in der Bestellung, aber in Mensura → Name aus dem Vokabular als Text, label bleibt null
    $vocabMat = $c->get(Lohndruckerei\Opus\Routing\MensuraVocabulary::class)->read(true)[1] ?? [];
    $matKey = array_key_first(array_filter($vocabMat, fn ($label, $key) => $label !== $key, ARRAY_FILTER_USE_BOTH));
    if ($matKey !== null) {
        $sim = $simulator->simulate(['configuration' => ['material' => ['key' => $matKey], 'options' => []], 'quantity' => 1,
            'draftRule' => ['name' => 'ZN Entwurf', 'priority' => 99, 'active' => true, 'conditions' => null, 'actions' => [$addDruck, $fromMat($pr['druck'])]]], $admin);
        $t = array_values(array_filter($sim['trace'], fn ($x) => $x['name'] === 'ZN Entwurf'))[0] ?? null;
        $check(($t['actions'][1]['setting']['value'] ?? null) === mb_substr($vocabMat[$matKey], 0, 255) && $t['actions'][1]['orderValue']['label'] === null, 'Material ohne Namen: Name aus dem Vokabular als Text (' . $matKey . ')', $t['actions'][1] ?? null);
    } else {
        echo 'hinweis Mensura ohne Materialien – Vokabular-Fall übersprungen' . PHP_EOL;
    }
    $err = $fails(fn () => $simulator->simulate(['configuration' => $cfg([]), 'draftRule' => ['name' => 'ZN Entwurf', 'priority' => 1, 'actions' => [$fromLam(['map' => ['x' => 'falsch']])]]], $admin));
    $check(($err['status'] ?? null) === 422, 'Simulator: ungültiger Entwurf → 422', $err);

    // 10. Kurzform der Regel
    $sum = RoutingRuleSummary::build(null, [$fromLam(), $fromMat($pr['druck'])], ['options' => [['group' => 'laminat', 'label' => 'Laminat', 'values' => []]]], [], true,
        [$pr['lam'] => 'ZN Laminieren', $pr['druck'] => 'ZN Druck'], $c->get(\Lohndruckerei\Opus\Routing\SettingCatalog::class)->types());
    $check($sum['actions'] === 'ZN Laminieren: ZN Laminat = Option Laminat; ZN Druck: ZN Material = Material der Bestellung', 'Kurzform der Aktionen', $sum['actions']);

    // --- Job-Anlage mit gespeicherter Regel (Bedingung nur auf ZN-Option, trifft keine fremde Position)
    $created = $ruleService->create(['name' => 'ZN Bestellwerte', 'description' => 'Test N11', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zn_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [$addLam, $fromLam(), $fromMat($pr['lam'])]], $admin);
    $ruleIds[] = $created['id'];
    $check(str_contains($created['summary']['actions'], 'ZN Laminat = Option'), 'gespeicherte Regel mit Kurzform', $created['summary']);
    $usage = $types->usage(['zn_lam']);
    $check(in_array('ZN Bestellwerte', array_column($usage['zn_lam']['rules'], 'name'), true), 'Einstellungsart zn_lam: Regel zählt als Verwendung', $usage['zn_lam']['rules']);

    $item = $conn->fetchAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.version_id, oli.payload FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 1", [\Shopware\Core\Defaults::LIVE_VERSION]);
    if ($item === false) {
        throw new RuntimeException('keine Bestellposition ohne Job im Shop');
    }
    $payloads[$item['id']] = $item['payload'];
    $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
    $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zn-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zn-folie', 'name' => 'ZN Folie 7J weiß'],
        'format' => ['width' => 500, 'height' => 300, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1, 'perMotif' => 1,
        'options' => [['group' => 'zn_test', 'groupName' => 'ZN Test', 'value' => 'ja', 'valueName' => 'ja'], ['group' => 'laminat', 'groupName' => 'Laminat', 'value' => 'b-glanz', 'valueName' => 'B glänzend (Mensura)']]];
    $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = ?', [json_encode($payload), $item['id'], $item['version_id']]);
    $jobs[] = $jobId = $jobService->createForLineItem($item['id'], Context::createDefaultContext(), 'ZN Test', 'Test Bestellwerte');
    $job = $reader->job($jobId, $admin);
    $lamStep = array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === 'ZNLAM'))[0] ?? null;
    $ls = array_values(array_filter($lamStep['settings'] ?? [], fn ($x) => $x['key'] === 'zn_lam'))[0] ?? null;
    $lm = array_values(array_filter($lamStep['settings'] ?? [], fn ($x) => $x['key'] === 'zn_mat'))[0] ?? null;
    $check($ls !== null && $ls['value'] === 'b-glanz' && $ls['valueLabel'] === 'B glänzend' && $ls['origin']['ruleName'] === 'ZN Bestellwerte'
        && $ls['origin']['orderSource'] == ['type' => 'option', 'group' => 'laminat', 'groupLabel' => 'Laminat', 'key' => 'b-glanz', 'label' => 'B glänzend (Mensura)'], 'Akte: Laminat mit orderSource gespeichert', $ls);
    $check($lm !== null && $lm['value'] === 'ZN Folie 7J weiß' && $lm['origin']['orderSource']['type'] === 'material', 'Akte: Material gespeichert', $lm);
    $ticket = JobTicketData::build($job, null, null, 'de-DE', new \DateTimeImmutable());
    $line = array_values(array_filter($ticket['route'], fn ($x) => $x['shortName'] === 'ZNLAM'))[0]['settings'] ?? [];
    $check(in_array('ZN Laminat: B glänzend (aus Bestellung)', $line, true) && in_array('ZN Material: ZN Folie 7J weiß (aus Bestellung)', $line, true), 'Laufzettel: „aus Bestellung“', $line);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, \Shopware\Core\Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) { $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZN %'");
    foreach ($st as $id) { $conn->executeStatement('DELETE FROM ld_opus_station WHERE id = UNHEX(?)', [$id]); }
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZN %'");
    $conn->executeStatement("DELETE FROM ld_opus_setting_type WHERE `key` LIKE 'zn\\_%'");
    foreach ([...array_values($st), ...array_values($pr), ...array_values($ty), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    $left = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZN%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZN %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_setting_type WHERE `key` LIKE 'zn\\_%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZN %'");
    foreach ($jobs as $id) { $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $after = $foreign();
    $check($after[0] === $before[0] && $after[1] === $before[1] && $after[2] === $before[2] && $after[3] === $before[3], 'fremde Prozesse, Stationen, Einstellungsarten und Regeln unverändert');
    $check($after[4] === $before[4], 'Änderungsprotokoll wie vorher', [$before[4], $after[4]]);
    $restored = true;
    foreach ($payloads as $id => $payload) {
        $restored = $restored && $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, \Shopware\Core\Defaults::LIVE_VERSION]) === $payload;
    }
    $check($restored, 'Payload der Bestellposition wie vorher', array_keys($payloads));
    $left += $cleanGroups();
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
