<?php
// Shop-Test „Versand fertig“ mit echter Meldung an Vectura (Vertrag 0.12 „Meldung an Vectura“, Vectura registerExternal):
// source internal, externalId opus:<Gruppe>, Sendung an der Gruppe, Wiederholung mit gleicher externalId liefert dieselbe
// Sendung. Läuft auf einer eigenen Testbestellung (Klon einer vorhandenen Bestellung, Nummer ZW-…), meldet ohne
// Sendungsnummern und ohne Kundenmail (notifyCustomer false) und räumt alles wieder ab – abgestimmt mit Vectura (Sendung
// per Repository löschen) und Ordo (Akte hängt kaskadierend an der Bestellung; state_machine_history der Ordo-Positionen
// und eventuelle Archivdateien löscht der Test). opus.*-Ereignisse gehen an einen eigenen Dispatcher; nur Vecturas
// ld_vectura.shipment.shipped läuft im Shop (Ordo). Ohne Vectura mit registerExternal: übersprungen.
//
// Vor dem ersten Lauf DB-Dump nach docker/backups/; Ordo und Vectura vorher Bescheid geben (Opus-Entwicklung).
// Aufruf über .github/scripts/ldtest.sh, auf LD-DEV und nur im Testfenster der Hauptsitzung (schreibt in die Shop-DB):
//   mkdir -p /tmp/kern-tests && cp tests/Backend/Produktion/ShipmentVecturaShopTest.php /tmp/kern-tests/
//   REF=<gepushter Commit> TESTS=ShipmentVecturaShopTest bash ~/projekte/sw6-entwicklung-lohndruckerei/sw6-opus/.github/scripts/ldtest.sh
declare(strict_types=1);

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\ShipmentActionService;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\ShipmentGroupReader;
use Lohndruckerei\Opus\Service\StationService;
use Lohndruckerei\Opus\Service\StepEventBuilder;
use Lohndruckerei\Opus\Service\StepService;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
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

if (!$c->has(ShipmentActionService::VECTURA_SERVICE) || !defined(ShipmentActionService::VECTURA_SERVICE . '::SOURCE_INTERNAL')) {
    echo 'hinweis Vectura ohne registerExternal (source internal) – Test übersprungen' . PHP_EOL;
    echo "--- 0 ok, 0 Fehler" . PHP_EOL;
    exit(0);
}

$stations = $c->get(StationService::class);
$processes = $c->get(ProcessService::class);
$reader = $c->get(JobReader::class);
$ruleService = $c->get(RoutingRuleService::class);
$groupReader = $c->get(ShipmentGroupReader::class);
$vectura = $c->get(ShipmentActionService::VECTURA_SERVICE);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$system = Context::createDefaultContext();

// eigener Dispatcher für opus.* (nichts an Ordo oder Flows); Vectura nimmt den Shop-Dispatcher
$events = [];
$dispatcher = new EventDispatcher();
foreach (array_keys(OpusStepEvent::CLASSES) as $name) {
    $dispatcher->addListener($name, function ($e) use (&$events) { $events[] = $e; });
}
$builder = new StepEventBuilder($groupReader);
$keeper = new ShipmentGroupKeeper($conn, $groupReader, $reader, $builder);
$o = $c->get(StepService::class);
$steps = new StepService($c->get('ld_opus_job_step.repository'), $c->get('ld_opus_job.repository'), $c->get('ld_opus_log.repository'), $reader,
    $prop($o, 'actorResolver'), $conn, $dispatcher, $prop($o, 'stationAccess'), $prop($o, 'routingEngine'), $prop($o, 'machineChooser'), $prop($o, 'checklistResolver'),
    $keeper, $groupReader, $builder);
$originalJobs = $c->get(JobService::class);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($originalJobs, 'actorResolver'), $conn, $dispatcher, $c->get(\Lohndruckerei\Opus\Routing\RoutingEngine::class), $keeper);
$a = $c->get(ShipmentActionService::class);
$actions = new ShipmentActionService($conn, $groupReader, $keeper, $steps, $prop($a, 'actorResolver'), $builder, $reader, $dispatcher, $prop($a, 'container'), $prop($a, 'checklistResolver'));

$adminId = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 ORDER BY created_at LIMIT 1');
$adminSource = new AdminApiSource($adminId);
$adminSource->setIsAdmin(true);
$admin = new Context($adminSource);

$st = []; $pr = []; $jobs = []; $parkedShipping = null; $cloneId = null; $groupId = null; $ordoPositions = []; $shopRefs = [];
$stepAt = fn (array $job, string $short) => array_values(array_filter($job['steps'], fn ($s) => ($s['station']['shortName'] ?? null) === $short))[0] ?? null;
$live = Defaults::LIVE_VERSION;

try {
    // --- Aufbau wie ShipmentGroupShopTest, Präfix ZW
    $parked = $conn->fetchOne("SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE code = 'shipping'");
    if (is_string($parked)) {
        $parkedShipping = $parked;
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'zw_parked_shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach (['druck' => 'ZW Druck', 'vers' => 'ZW Versand'] as $k => $name) {
        $pr[$k] = $processes->create(['name' => ['de-DE' => $name, 'en-GB' => $name . ' EN'], 'position' => 9600 + 10 * count($pr), 'mode' => 'rule'], $admin)['id'];
    }
    $st['druck'] = $stations->create(['name' => 'ZW Druck', 'shortName' => 'ZWDR', 'position' => 9610, 'processId' => $pr['druck']], $admin)['id'];
    $st['vers'] = $stations->create(['name' => 'ZW Versand', 'shortName' => 'ZWVS', 'position' => 9620, 'processId' => $pr['vers'], 'shipping' => true], $admin)['id'];
    $ruleService->create(['name' => 'ZW Vectura-Meldung', 'description' => 'Test Meldung an Vectura', 'priority' => 1, 'active' => true,
        'conditions' => ['type' => 'all', 'conditions' => [['type' => 'option', 'group' => 'zw_test', 'operator' => 'in', 'values' => ['ja']]]],
        'actions' => [['type' => 'addProcess', 'processId' => $pr['druck']], ['type' => 'addProcess', 'processId' => $pr['vers']]]], $admin);

    // --- eigene Testbestellung: Klon einer Bestellung mit Lieferung und Warenposition, ohne Abholung
    $source = $conn->fetchOne("SELECT LOWER(HEX(o.id)) FROM `order` o
        WHERE o.version_id = UNHEX(?) AND o.order_number NOT LIKE 'ZW-%'
          AND EXISTS (SELECT 1 FROM order_delivery d WHERE d.order_id = o.id AND d.version_id = o.version_id)
          AND EXISTS (SELECT 1 FROM order_line_item oli WHERE oli.order_id = o.id AND oli.version_id = o.version_id AND oli.type = 'product' AND oli.parent_id IS NULL)
          AND (o.custom_fields IS NULL OR JSON_EXTRACT(o.custom_fields, '$.ld_vectura_pickup') IS NULL)
        ORDER BY o.order_date_time DESC LIMIT 1", [$live]);
    if (!is_string($source)) {
        throw new RuntimeException('keine Bestellung mit Lieferung und Warenposition zum Klonen');
    }
    $cloneId = Uuid::randomHex();
    $number = 'ZW-' . substr($cloneId, 0, 8);
    // deepLinkCode ist eindeutig; Nummer ZW-… kennzeichnet die Testbestellung
    $c->get('order.repository')->clone($source, $system, $cloneId, new \Shopware\Core\Framework\DataAbstractionLayer\Write\CloneBehavior([
        'deepLinkCode' => \Shopware\Core\Framework\Util\Random::getBase64UrlString(32), 'orderNumber' => $number,
    ]));
    $item = $conn->fetchAssociative("SELECT LOWER(HEX(id)) id, payload FROM order_line_item WHERE order_id = UNHEX(?) AND version_id = UNHEX(?) AND type = 'product' AND parent_id IS NULL ORDER BY position LIMIT 1", [$cloneId, $live]);
    $check($item !== false && $conn->fetchOne('SELECT 1 FROM order_delivery WHERE order_id = UNHEX(?) AND version_id = UNHEX(?)', [$cloneId, $live]) !== false, 'Testbestellung ' . $number . ' geklont (Position, Lieferung)');
    $payload = is_string($item['payload']) ? (json_decode($item['payload'], true) ?: []) : [];
    $payload['ldMensura'] = ['schema' => 1, 'calculation' => 'zw-calc', 'material' => ['id' => str_repeat('0', 32), 'key' => 'zw-folie', 'name' => 'ZW Folie'],
        'format' => ['width' => 300, 'height' => 200, 'rotated' => false, 'unit' => 'mm'], 'motifs' => 1,
        'options' => [['group' => 'zw_test', 'groupName' => 'ZW Test', 'value' => 'ja', 'valueName' => 'ja']]];
    $payload['ldDeliveryDate'] = '2026-12-20';
    $conn->executeStatement('UPDATE order_line_item SET payload = ? WHERE id = UNHEX(?) AND version_id = UNHEX(?)', [json_encode($payload), $item['id'], $live]);

    // --- Job anlegen, Standard-Route erledigt, ZW Druck fertig → Gruppe ready
    $jobs[] = $jobId = $jobService->createForLineItem($item['id'], $system, 'ZW Test', 'Test Vectura-Meldung');
    $conn->executeStatement("UPDATE ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id SET s.status = 'done', s.finished_at = NOW(3)
        WHERE s.job_id = UNHEX(?) AND st.short_name NOT LIKE 'ZW%'", [$jobId]);
    $conn->executeStatement("UPDATE ld_opus_job_step SET status = 'done', finished_at = NOW(3) WHERE job_id = UNHEX(?) AND station_id IS NULL", [$jobId]);
    $steps->finish($stepAt($reader->job($jobId, $admin), 'ZWDR')['id'], 'waiting', null, $admin);
    $v = $actions->view($cloneId, $admin);
    $g = $v['groups'][0] ?? null;
    $groupId = $g['id'] ?? null;
    $check($v['vectura'] === true && $g !== null && $g['status'] === 'ready' && in_array('finish', $g['allowedActions'], true), 'Gruppe ready, Vectura da, finish erlaubt', [$v['vectura'], $g['status'] ?? null, $g['allowedActions'] ?? null]);

    // --- Versand fertig: echte Meldung an Vectura
    $v = $actions->finish($groupId, ['trackingCodes' => [], 'notifyCustomer' => false, 'expectedRevision' => $g['revision']], $admin);
    $done = array_values(array_filter($v['groups'], fn ($x) => $x['id'] === $groupId))[0] ?? null;
    $shipmentId = $done['vecturaShipmentId'] ?? null;
    $check(($done['status'] ?? null) === 'done' && is_string($shipmentId) && Uuid::isValid($shipmentId), 'Versand fertig: Gruppe done mit vecturaShipmentId', $done);
    $row = $conn->fetchAssociative('SELECT LOWER(HEX(order_id)) order_id, origin, external_id, group_key, status, tracking_codes, line_items FROM ld_vectura_shipment WHERE id = UNHEX(?)', [(string) $shipmentId]);
    $lines = is_array($row) ? (json_decode((string) $row['line_items'], true) ?: []) : [];
    $check(is_array($row) && $row['order_id'] === $cloneId && $row['origin'] === 'internal' && $row['external_id'] === 'opus:' . $groupId && $row['group_key'] === $done['groupKey'],
        'Vectura-Sendung: Testbestellung, origin internal, externalId opus:<Gruppe>, groupKey', $row);
    $check(json_encode($lines) !== '[]' && str_contains(json_encode($lines), $item['id']), 'Vectura-Sendung mit der Position', $lines);
    $check(in_array(json_decode((string) ($row['tracking_codes'] ?? '[]'), true), [[], null], true), 'ohne Sendungsnummern', $row['tracking_codes'] ?? null);
    $check($reader->job($jobId, $admin)['status'] === 'done', 'Job fertig');
    $deliveryState = $conn->fetchOne("SELECT sms.technical_name FROM order_delivery d JOIN state_machine_state sms ON sms.id = d.state_id WHERE d.order_id = UNHEX(?) AND d.version_id = UNHEX(?) LIMIT 1", [$cloneId, $live]);
    echo 'hinweis Lieferstatus des Klons nach Versand fertig: ' . var_export($deliveryState, true) . PHP_EOL;

    // --- Wiederholung mit gleicher externalId → dieselbe Sendung, keine zweite
    $again = $vectura->registerExternal(['source' => 'internal', 'externalId' => 'opus:' . $groupId, 'groupKey' => $done['groupKey'], 'orderId' => $cloneId,
        'lineItems' => [['orderLineItemId' => $item['id'], 'quantity' => 1]], 'trackingCodes' => [], 'notifyCustomer' => false,
        'actor' => ['type' => 'user', 'userId' => null, 'name' => 'ZW Test'], 'occurredAt' => (new DateTimeImmutable())->format(DATE_ATOM)], $system);
    $check(strtolower((string) ($again['shipmentId'] ?? '')) === $shipmentId && (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment WHERE external_id = ?', ['opus:' . $groupId]) === 1,
        'Wiederholung mit gleicher externalId: dieselbe Sendung', $again);
} catch (\Throwable $e) {
    $check(false, 'Abbruch: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $left = [];
    // Vectura: Sendungen der Testbestellung löschen (abgestimmt: Repository delete, kein cancel)
    if ($cloneId !== null) {
        $shipments = $conn->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_vectura_shipment WHERE order_id = UNHEX(?)', [$cloneId]);
        if ($shipments !== []) {
            $c->get('ld_vectura_shipment.repository')->delete(array_map(fn ($id) => ['id' => $id], $shipments), $system);
        }
    }
    // Opus
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    if ($cloneId !== null) {
        $conn->executeStatement('DELETE FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$cloneId]);
    }
    $ruleIds = $conn->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM ld_opus_routing_rule WHERE name LIKE 'ZW %'");
    $conn->executeStatement("DELETE FROM ld_opus_routing_rule WHERE name LIKE 'ZW %'");
    $conn->executeStatement("UPDATE ld_opus_process SET default_station_id = NULL WHERE name LIKE 'ZW %'");
    $conn->executeStatement("DELETE FROM ld_opus_station WHERE short_name LIKE 'ZW%'");
    $conn->executeStatement("DELETE FROM ld_opus_process WHERE name LIKE 'ZW %'");
    if ($parkedShipping !== null) {
        $conn->executeStatement("UPDATE ld_opus_station SET code = 'shipping' WHERE id = UNHEX(?)", [$parkedShipping]);
    }
    foreach ([...array_values($st), ...array_values($pr), ...$ruleIds] as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_change_log WHERE subject_id = UNHEX(?)', [$id]);
    }
    // Ordo (abgestimmt): Positionen merken, Archivdateien prüfen; die Akte hängt kaskadierend an der Bestellung
    if ($cloneId !== null) {
        $ordoPositions = $conn->fetchFirstColumn('SELECT id FROM ld_ordo_position WHERE ordo_order_id IN (SELECT id FROM ld_ordo_order WHERE order_id = UNHEX(?))', [$cloneId]);
        $archive = $conn->fetchAllAssociative('SELECT id, path FROM ld_ordo_archive_file WHERE order_id = UNHEX(?)', [$cloneId]);
        foreach ($archive as $file) {
            // Ordos Archiv-Dateisystem (ld_ordo.archive.filesystem, Pfad wie in der Spalte path); nicht erwartet bei Opus + Vectura
            try { $c->get('ld_ordo.archive.filesystem')->delete((string) $file['path']); } catch (\Throwable $fe) { echo 'hinweis Archivdatei nicht gelöscht: ' . $file['path'] . ' (' . $fe->getMessage() . ')' . PHP_EOL; }
            $conn->executeStatement('DELETE FROM ld_ordo_archive_file WHERE id = ?', [$file['id']]);
        }
        // Vectura 0.13 setzt den Lieferstatus (state_machine_history order_delivery); Bestellung und Zahlung vorsorglich mit
        $shopRefs = [
            'order' => [hex2bin($cloneId)],
            'order_delivery' => $conn->fetchFirstColumn('SELECT id FROM order_delivery WHERE order_id = UNHEX(?)', [$cloneId]),
            'order_transaction' => $conn->fetchFirstColumn('SELECT id FROM order_transaction WHERE order_id = UNHEX(?)', [$cloneId]),
        ];
        $c->get('order.repository')->delete([['id' => $cloneId]], $system);
        foreach ($shopRefs as $entity => $ids) {
            if ($ids !== []) {
                $conn->executeStatement('DELETE FROM state_machine_history WHERE entity_name = ? AND referenced_id IN (?)', [$entity, $ids], [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::BINARY]);
            }
        }
        foreach ($ordoPositions as $positionId) {
            $conn->executeStatement("DELETE FROM state_machine_history WHERE entity_name = 'ld_ordo_position' AND referenced_id = ?", [$positionId]);
        }
        $left = [
            'order' => (int) $conn->fetchOne('SELECT COUNT(*) FROM `order` WHERE id = UNHEX(?)', [$cloneId]),
            'vectura' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment WHERE order_id = UNHEX(?)', [$cloneId]),
            'ordo' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_ordo_order WHERE order_id = UNHEX(?)', [$cloneId]),
            'ordoArchive' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_ordo_archive_file WHERE order_id = UNHEX(?)', [$cloneId]),
            'history' => $ordoPositions === [] ? 0 : (int) $conn->fetchOne("SELECT COUNT(*) FROM state_machine_history WHERE entity_name = 'ld_ordo_position' AND referenced_id IN (?)", [$ordoPositions], [\Doctrine\DBAL\ArrayParameterType::BINARY]),
            'shopHistory' => array_sum(array_map(fn ($entity) => $shopRefs[$entity] === [] ? 0 : (int) $conn->fetchOne('SELECT COUNT(*) FROM state_machine_history WHERE entity_name = ? AND referenced_id IN (?)',
                [$entity, $shopRefs[$entity]], [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::BINARY]), array_keys($shopRefs))),
            'opusGroups' => (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_shipment_group WHERE order_id = UNHEX(?)', [$cloneId]),
        ];
    }
    $left['opus'] = (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_station WHERE short_name LIKE 'ZW%'") + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_process WHERE name LIKE 'ZW %'")
        + (int) $conn->fetchOne("SELECT COUNT(*) FROM ld_opus_routing_rule WHERE name LIKE 'ZW %'");
    foreach ($jobs as $id) { $left['opus'] += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]); }
    $check(array_sum($left) === 0, 'aufgeräumt: Bestellung, Vectura, Ordo, Opus, Status-Historie', $left);
    $check($parkedShipping === null || $conn->fetchOne('SELECT code FROM ld_opus_station WHERE id = UNHEX(?)', [$parkedShipping]) === 'shipping', 'Versand-Station wiederhergestellt');
    echo 'Aufgeräumt, Reste: ' . array_sum($left) . ' (Ordo-Positionen: ' . count($ordoPositions) . ')' . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
