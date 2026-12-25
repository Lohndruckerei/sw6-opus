<?php
// Shop-Test „Druckangaben“ (Vertrag 0.15): Mensura payload.ldMensura.print → PrintSpec (Werte, Text, Vokabular),
// Regelbedingung print (Auswertung, Prüfung, Zusammenfassung), Bedingungstypen, Simulator-Eingabe, lineItem.print/printLabel
// in Akte, Liste und Suche, Laufzettel-Zeile „Druck“; ohne print alles wie bisher. Dazu repeatOf: position aus Mensura,
// reference „<Best.-Nr.> - <Pos.>“, lineItemId in Großbuchstaben.
// Setzt print/repeatOf nur vorübergehend in den Payload von zwei Bestellpositionen (danach wie vorher), legt keine Regeln,
// Stationen oder Prozesse an (die Regel läuft nur im Speicher), löst keine opus.*-Ereignisse aus (eigener Dispatcher) und
// räumt die eigenen Jobs ab. Fasst die Versandstation nicht an.
//
// Aufruf auf LD-DEV, nur im Testfenster der Hauptsitzung mit dem Hauptordner auf diesem Stand (neue Klassen):
//   docker cp tests/Backend/Produktion/PrintSpecShopTest.php shopware:/tmp/opus-print.php && docker exec shopware php /tmp/opus-print.php
declare(strict_types=1);

use Lohndruckerei\Opus\Document\JobTicketData;
use Lohndruckerei\Opus\Routing\RoutingConditionCatalog;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Routing\RoutingInput;
use Lohndruckerei\Opus\Routing\RoutingRuleSummary;
use Lohndruckerei\Opus\Routing\RoutingRuleValidator;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\PrintSpec;
use Shopware\Core\Defaults;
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
$conn = $c->get(Doctrine\DBAL\Connection::class);

$ok = 0; $bad = 0;
$check = function (bool $cond, string $msg, mixed $detail = null) use (&$ok, &$bad) {
    echo ($cond ? 'ok     ' : 'FEHLER ') . $msg . ($cond || $detail === null ? '' : ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $cond ? $ok++ : $bad++;
};
$fixture = fn (string $file) => json_decode((string) file_get_contents('/var/www/html/custom/plugins/LdOpus/docs/contract/fixtures/admin/v015/' . $file), true);

$engine = $c->get(RoutingEngine::class);
$reader = $c->get(JobReader::class);
$original = $c->get(JobService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($original, 'actorResolver'), $conn, new EventDispatcher(), $engine);
$adminId = (string) $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 AND active = 1 ORDER BY created_at LIMIT 1');
$admin = new Context(new AdminApiSource($adminId));

$payloads = [];
$jobs = [];
$vecturaBefore = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment');

try {
    // 1. PrintSpec: Werte wörtlich, Unbekanntes → null
    $check(PrintSpec::normalize(['sides' => 2, 'white' => 'partial', 'whiteOrder' => 'under']) === ['sides' => 2, 'white' => 'partial', 'whiteOrder' => 'under'], 'normalize: gültige Werte unverändert');
    $check(PrintSpec::normalize(['sides' => 3, 'white' => 'gold', 'whiteOrder' => 'over']) === ['sides' => null, 'white' => null, 'whiteOrder' => 'over'], 'normalize: unbekannte Werte → null');
    $check(PrintSpec::normalize(['sides' => '2', 'white' => null]) === null && PrintSpec::normalize(null) === null && PrintSpec::normalize('x') === null, 'normalize: kein Feld bestimmt / kein Array → null');
    $check(PrintSpec::fromConfiguration(['mensura' => ['print' => ['sides' => 1]]]) === ['sides' => 1, 'white' => null, 'whiteOrder' => null], 'Schnappschuss vor 0.15: print aus dem gespeicherten Mensura-Payload');
    $check(PrintSpec::fromConfiguration(['print' => null, 'mensura' => ['print' => ['sides' => 1]]]) === null && PrintSpec::fromConfiguration(null) === null, 'Schnappschuss ab 0.15: configuration.print gilt (auch null)');

    // 2. Wortlaut (README 0.15, Antwort Arbeitsplatz F1)
    $l = fn (?int $s, ?string $w, ?string $o, bool $de = true) => PrintSpec::label(['sides' => $s, 'white' => $w, 'whiteOrder' => $o], $de);
    foreach ([
        [[2, 'partial', 'under'], 'beidseitig · Weiß partiell unter den Farben', 'double-sided · partial white under the colours'],
        [[1, 'none', null], 'einseitig · ohne Weiß', 'single-sided · no white'],
        [[null, 'full', 'over'], 'Weiß vollflächig über den Farben (Konterdruck, Day & Night)', 'full white over the colours (reverse print, day & night)'],
        [[null, 'full', 'only'], 'nur Weiß', 'white only'],
        [[1, null, 'only'], 'einseitig · nur Weiß', 'single-sided · white only'],
        [[null, 'partial', null], 'Weiß partiell', 'partial white'],
        [[2, 'none', 'under'], 'beidseitig · ohne Weiß', 'double-sided · no white'],
        [[2, null, null], 'beidseitig', 'double-sided'],
    ] as [$v, $de, $en]) {
        $check($l(...$v) === $de && $l(...[...$v, false]) === $en, 'Text ' . json_encode($v) . ': „' . $de . '“ / „' . $en . '“', [$l(...$v), $l(...[...$v, false])]);
    }
    $check(PrintSpec::label(null) === null, 'Text ohne Angabe: null');

    // 3. Bedingungstypen und vocabulary.print (wie Beispiel conditions-print.json)
    $cond = $c->get(RoutingConditionCatalog::class)->conditions($admin);
    $type = array_values(array_filter($cond['types'], fn ($t) => $t['type'] === 'print'))[0] ?? null;
    $fx = $fixture('conditions-print.json');
    $fxType = array_values(array_filter($fx['types'], fn ($t) => $t['type'] === 'print'))[0];
    $check($type === $fxType, 'Typ print wie im Beispiel (kind printKeys, Hilfetext)', $type);
    $check(($cond['vocabulary']['print'] ?? null) === $fx['vocabulary']['print'], 'vocabulary.print wie im Beispiel (de-DE)', $cond['vocabulary']['print'] ?? null);
    $en = PrintSpec::vocabulary(false);
    $check($en[0]['label'] === 'Printed sides' && $en[1]['values'][2]['label'] === 'full' && $en[2]['values'][2]['label'] === 'white only, no CMYK', 'vocabulary.print en-GB (F4)', $en);

    // 4. Bedingung auswerten: null/unbekannt → falsch, auch bei notIn
    $input = fn (?array $print) => RoutingInput::fromConfiguration($print === null ? [] : ['print' => $print], 1, false);
    $prio = function (array $condition, ?array $print) use ($engine, $input): int {
        $rule = ['id' => null, 'name' => 'ZP Druck', 'priority' => 0, 'conditions' => ['type' => 'all', 'conditions' => [$condition]], 'actions' => [['type' => 'setPriority', 'value' => 77]], 'draft' => false];

        return $engine->run($input($print), [$rule])['priority'];
    };
    $white = ['type' => 'print', 'field' => 'white', 'operator' => 'in', 'values' => ['partial', 'full']];
    $notWhite = ['type' => 'print', 'field' => 'white', 'operator' => 'notIn', 'values' => ['partial', 'full']];
    $check($prio($white, ['sides' => 1, 'white' => 'partial', 'whiteOrder' => 'under']) === 77, 'white in [partial, full]: partial trifft zu');
    $check($prio($white, ['sides' => 1, 'white' => 'none', 'whiteOrder' => null]) !== 77, 'white in [partial, full]: none trifft nicht zu');
    $check($prio($notWhite, ['sides' => 1, 'white' => 'none', 'whiteOrder' => null]) === 77, 'white notIn [partial, full]: none trifft zu („kein Weiß“ ist eine Angabe)');
    $check($prio($notWhite, null) !== 77 && $prio($white, null) !== 77, 'ohne print: weder in noch notIn (wie vor 0.15)');
    $check($prio($notWhite, ['sides' => 2, 'white' => null, 'whiteOrder' => null]) !== 77, 'Feld null: notIn trifft nicht zu');
    $check($prio(['type' => 'print', 'field' => 'sides', 'operator' => 'in', 'values' => [2]], ['sides' => 2, 'white' => null, 'whiteOrder' => null]) === 77, 'sides in [2] (Zahl)');
    $check($prio(['type' => 'print', 'field' => 'sides', 'operator' => 'in', 'values' => ['2']], ['sides' => 2, 'white' => null, 'whiteOrder' => null]) !== 77, 'sides in ["2"] (Text) trifft nicht zu');
    $check($prio(['type' => 'print', 'field' => 'whiteOrder', 'operator' => 'notIn', 'values' => ['only']], ['sides' => null, 'white' => 'full', 'whiteOrder' => 'over']) === 77, 'whiteOrder notIn [only]: over trifft zu');
    $check(RoutingInput::fromConfiguration($fixture('simulate-request-print.json')['configuration'], 1, false)->print === ['sides' => 1, 'white' => 'partial', 'whiteOrder' => 'under'], 'Simulator-Eingabe configuration.print (Beispiel)');

    // 5. Prüfung beim Speichern (Beispiel rule-print-invalid.json) und Beispielregeln gültig
    $validator = $c->get(RoutingRuleValidator::class);
    $errors = $validator->validateConditions(['type' => 'all', 'conditions' => [['type' => 'print', 'field' => 'white', 'operator' => 'in', 'values' => ['partial', 'gold']]]], true);
    $fxError = $fixture('rule-print-invalid.json')['errors'][0]['meta']['errors'][0];
    $check(count($errors) === 1 && ($errors[0]['path'] ?? null) === $fxError['path'] && ($errors[0]['message'] ?? null) === $fxError['message'], 'unbekannter Wert „gold“: Pfad und Satz wie im Beispiel', $errors);
    $fieldErrors = $validator->validateConditions(['type' => 'all', 'conditions' => [['type' => 'print', 'field' => 'farbe', 'operator' => 'in', 'values' => ['x']]]], true);
    $check(($fieldErrors[0]['path'] ?? null) === 'conditions/conditions/0/field', 'unbekanntes Feld', $fieldErrors);
    $check($validator->validateConditions(['type' => 'all', 'conditions' => [['type' => 'print', 'field' => 'sides', 'operator' => 'in', 'values' => []]]], true) !== [], 'leere Werte abgelehnt');
    foreach (['rule-white-request.json', 'rule-sides-request.json'] as $file) {
        $check($validator->validateConditions($fixture($file)['conditions'], true) === [], 'Bedingungen gültig: ' . $file, $validator->validateConditions($fixture($file)['conditions'], true));
    }

    // 6. Zusammenfassung der Regel
    $summary = RoutingRuleSummary::build($fixture('rule-white-request.json')['conditions'], [], ['calculation' => [], 'material' => [], 'options' => []], [], true);
    $check($summary['conditions'] === 'Druck: Weißdruck ist „partiell“ oder „vollflächig“ und Druck: Lage des Weiß ist nicht „nur Weiß ohne 4C“', 'Zusammenfassung de', $summary['conditions']);
    $summary = RoutingRuleSummary::build($fixture('rule-sides-request.json')['conditions'], [], ['calculation' => [], 'material' => [], 'options' => []], [], false);
    $check($summary['conditions'] === 'Print: Printed sides is “double-sided”', 'Zusammenfassung en', $summary['conditions']);

    // 7. Job mit und ohne print: Akte, Liste, Suche, Laufzettel
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) AS id, oli.position, oli.payload, o.order_number
        FROM order_line_item oli JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id) LIMIT 2", [Defaults::LIVE_VERSION]);
    if (count($items) < 2) {
        throw new RuntimeException('keine zwei Bestellpositionen ohne Job im Shop');
    }
    $setMensura = function (array $item, array $fields) use ($conn, &$payloads) {
        $payloads[$item['id']] ??= $item['payload'];
        $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
        $payload['ldMensura'] = (is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : []);
        unset($payload['ldMensura']['print'], $payload['ldMensura']['repeatOf']);
        $payload['ldMensura'] = $fields + $payload['ldMensura'];
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $item['id'], Defaults::LIVE_VERSION]);
    };
    $ghost = '0196000000007000900000000000f15b';
    // Position 1: print + repeatOf auf eine Position, die es nicht gibt (Bestellnummer und Position nur aus Mensura), ID groß
    $setMensura($items[0], ['print' => ['sides' => 2, 'white' => 'partial', 'whiteOrder' => 'under', 'kuenftig' => 'x'],
        'repeatOf' => ['lineItemId' => strtoupper($ghost), 'orderNumber' => 'ZP-10042', 'position' => 3, 'source' => 'configurator', 'filesReused' => false]]);
    // Position 2: ohne print, ohne repeatOf
    $setMensura($items[1], []);
    $jobs[] = $withPrint = $jobService->createForLineItem($items[0]['id'], Context::createDefaultContext(), 'ZP Test');
    $jobs[] = $without = $jobService->createForLineItem($items[1]['id'], Context::createDefaultContext(), 'ZP Test');

    $job = $reader->job($withPrint, $admin);
    $check($job['lineItem']['print'] === ['sides' => 2, 'white' => 'partial', 'whiteOrder' => 'under'] && $job['lineItem']['printLabel'] === 'beidseitig · Weiß partiell unter den Farben', 'Akte: lineItem.print und printLabel', [$job['lineItem']['print'], $job['lineItem']['printLabel']]);
    $snapshot = json_decode((string) $conn->fetchOne('SELECT configuration FROM ld_opus_job WHERE id = UNHEX(?)', [$withPrint]), true);
    $check(($snapshot['print'] ?? null) === ['sides' => 2, 'white' => 'partial', 'whiteOrder' => 'under'], 'Schnappschuss configuration.print (ohne unbekannte Felder)', $snapshot['print'] ?? null);
    $ro = $job['repeatOf'];
    $check($ro !== null && $ro['lineItemId'] === $ghost && $ro['found'] === false, 'repeatOf: lineItemId in Großbuchstaben erkannt (klein geschrieben)', $ro);
    $check($ro['orderNumber'] === 'ZP-10042' && $ro['position'] === 3 && $ro['reference'] === 'ZP-10042 - 3', 'repeatOf: Position aus Mensura, reference „ZP-10042 - 3“', [$ro['orderNumber'], $ro['position'], $ro['reference']]);
    $check($ro['info'] === 'Vorauftrag ZP-10042 - 3 nicht intern gefertigt – normales Routing.', 'repeatOf.info in neuer Schreibweise', $ro['info']);
    $log = array_values(array_filter($job['log'], fn ($l) => $l['action'] === 'job.repeat_of'))[0] ?? [];
    $check(($log['reason'] ?? null) === 'Vorauftrag ZP-10042 - 3 nicht intern gefertigt – normales Routing' && ($log['newValue']['position'] ?? null) === 3, 'Protokoll job.repeat_of in neuer Schreibweise', $log);
    $ticket = fn (array $job, string $locale) => array_column(JobTicketData::build($job, null, null, $locale, new \DateTimeImmutable())['configuration'] ?? [], 'value', 'label');
    // Zeilen als Liste: Die Bestellung kann daneben eine eigene Mensura-Option „Druck“ haben, der Laufzettel zeigt beide
    $lines = JobTicketData::build($job, null, null, 'de-DE', new \DateTimeImmutable())['configuration'] ?? [];
    $check(in_array(['label' => 'Druck laut Bestellung', 'value' => 'beidseitig · Weiß partiell unter den Farben', 'changed' => false], $lines, true) && ($ticket($job, 'de-DE')['Vorauftrag'] ?? null) === 'ZP-10042 - 3 nicht intern gefertigt', 'Laufzettel de: Zeilen Druck und Vorauftrag', $ticket($job, 'de-DE'));
    $jobEn = $reader->job($withPrint, $admin);
    $check(($ticket($jobEn, 'en-GB')['Print as ordered'] ?? null) === $jobEn['lineItem']['printLabel'], 'Laufzettel en: Zeile Print (Text aus der Akte)', $ticket($jobEn, 'en-GB'));

    $plain = $reader->job($without, $admin);
    $check($plain['lineItem']['print'] === null && $plain['lineItem']['printLabel'] === null && $plain['repeatOf'] === null, 'ohne print: print und printLabel null, kein Bezug', [$plain['lineItem']['print'], $plain['lineItem']['printLabel']]);
    // Die Bestellung kann eine eigene Mensura-Option „Druck“ haben; nur deren Wert darf dort stehen
    $ownPrint = array_column(array_filter(json_decode((string) $items[1]['payload'], true)['ldMensura']['options'] ?? [], fn ($o) => ($o['groupName'] ?? null) === 'Druck'), 'valueName');
    $line = $ticket($plain, 'de-DE')['Druck laut Bestellung'] ?? null;
    $check($line === null || in_array($line, $ownPrint, true), 'ohne print: keine Laufzettel-Zeile aus den Druckangaben', $ticket($plain, 'de-DE'));

    $search = $reader->search((string) $items[0]['order_number'], $admin)['items'];
    $hit = array_values(array_filter($search, fn ($i) => $i['id'] === $withPrint))[0] ?? null;
    $check(($hit['lineItem']['printLabel'] ?? null) === 'beidseitig · Weiß partiell unter den Farben', 'Suche: jobBrief mit printLabel', $hit['lineItem'] ?? null);
    $station = $conn->fetchOne("SELECT LOWER(HEX(station_id)) FROM ld_opus_job_step WHERE job_id = UNHEX(?) AND station_id IS NOT NULL AND status = 'waiting' ORDER BY position LIMIT 1", [$withPrint]);
    if ($station) {
        $queue = $reader->queue((string) $station, [], Context::createDefaultContext()); // System: ohne Stationszuordnung des Admins
        $entry = array_values(array_filter([...($queue['waiting'] ?? []), ...($queue['inProgress'] ?? [])], fn ($x) => $x['job']['id'] === $withPrint))[0] ?? null;
        $check($entry === null || (($entry['job']['lineItem']['print']['white'] ?? null) === 'partial' && ($entry['repeatOf']['reference'] ?? null) === 'ZP-10042 - 3'), 'Warteschlange: print und repeatOf.reference', $entry['repeatOf'] ?? null);
    }
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment') === $vecturaBefore, 'keine Sendung bei Vectura angelegt');
} catch (\Throwable $e) {
    $check(false, 'Ausnahme: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($payloads as $id => $payload) {
        $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$payload, $id, Defaults::LIVE_VERSION]);
    }
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = 0;
    foreach ($jobs as $id) {
        $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    foreach ($payloads as $id => $payload) {
        $left += $conn->fetchOne('SELECT payload FROM order_line_item WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [$id, Defaults::LIVE_VERSION]) === $payload ? 0 : 1;
    }
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
