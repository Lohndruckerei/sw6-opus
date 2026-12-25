<?php
// Shop-Test „Warteschlange in der Datenbank“ (o26-2): JobReader::queue() filtert, sortiert und begrenzt jetzt in einer
// schlanken Abfrage und lädt nur die angezeigten Jobs (ohne Bestellung/Position als Entität). Vergleich mit der alten
// Umsetzung (unten wörtlich als Referenz): gleiche Antwort für ohne Filter, Suchbegriff, Material, kleine Begrenzung und
// doneSince. Dazu Abfragen und Zeit alt/neu.
// Legt Jobs für bis zu QUEUE_ITEMS Bestellpositionen an (eigener Dispatcher, keine opus.*-Ereignisse an andere Plugins),
// setzt nur die Schritte dieser Jobs in gemischte Zustände und räumt sie ab. Benennt nichts um, ändert keine Stationen.
//
// Aufruf auf LD-DEV, nur im Testfenster der Hauptsitzung mit dem Hauptordner auf diesem Stand:
//   docker cp tests/Backend/Produktion/QueueDbShopTest.php shopware:/tmp/opus-queue.php && docker exec shopware php /tmp/opus-queue.php
declare(strict_types=1);

use Doctrine\DBAL\ArrayParameterType;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Routing\RoutingEngine;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusTime;
use Lohndruckerei\Opus\Service\StepFlow;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\EventDispatcher\EventDispatcher;

const QUEUE_ITEMS = 24;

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

$engine = $c->get(RoutingEngine::class);
$reader = $c->get(JobReader::class);
$original = $c->get(JobService::class);
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);
$jobService = new JobService($c->get('ld_opus_job.repository'), $prop($original, 'actorResolver'), $conn, new EventDispatcher(), $engine);
$system = Context::createDefaultContext(); // ohne Stationszuordnung (wie PrintSpecShopTest)
// wie eine neue Anfrage: Zwischenspeicher der Dienste leeren (wie AdminSpeedMeasure)
$resettable = array_filter([$prop($reader, 'actorResolver'), $prop($reader, 'checklistResolver')], fn ($s) => $s instanceof Symfony\Contracts\Service\ResetInterface);
$fresh = function () use ($resettable): void { foreach ($resettable as $s) { $s->reset(); } };

// Alte Umsetzung bis main aa2234b, wörtlich (nur $this → JobReader, private Teile über call())
$legacy = function (string $stationId, array $request, Context $context) {
    $station = $this->stationReader->station($stationId, $context);
    $stationId = $station['id'];
    $term = \is_string($request['term'] ?? null) ? mb_strtolower(trim(mb_substr($request['term'], 0, 100))) : '';
    $materials = array_values(array_filter(\is_array($request['materials'] ?? null) ? $request['materials'] : [], 'is_string'));
    $limit = max(1, min(self::QUEUE_LIMIT_MAX, (int) ($request['limit'] ?? self::QUEUE_LIMIT)));
    $doneSince = (isset($request['doneSince']) ? new \DateTimeImmutable($request['doneSince']) : null) ?? new \DateTimeImmutable('today', OpusTime::zone());
    $jobIds = $this->connection->fetchFirstColumn(
        'SELECT DISTINCT LOWER(HEX(s.job_id))
         FROM ld_opus_job_step s JOIN ld_opus_job j ON j.id = s.job_id
         WHERE s.station_id = :station AND j.status <> :cancelled
           AND (s.status IN (:open) OR (s.status = :done AND s.finished_at >= :doneSince))',
        [
            'station' => Uuid::fromHexToBytes($stationId),
            'cancelled' => JobStatus::CANCELLED,
            'open' => [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED],
            'done' => StepStatus::DONE,
            'doneSince' => $doneSince->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v'),
        ],
        ['open' => ArrayParameterType::STRING],
    );
    $columns = ['waiting' => [], 'inProgress' => [], 'blocked' => [], 'done' => []];
    $upcoming = 0;
    foreach ($this->loadMany($jobIds, $context) as $job) {
        $brief = $this->brief($job, $context);
        if (!self::matches($brief, $term, $materials)) {
            continue;
        }
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $ready = StepFlow::readiness($sorted);
        foreach ($sorted as $index => $step) {
            if ($step->getStationId() !== $stationId) {
                continue;
            }
            $isReady = $ready[$step->getId()];
            $column = match ($step->getStatus()) {
                StepStatus::WAITING => $isReady ? 'waiting' : null,
                StepStatus::IN_PROGRESS => 'inProgress',
                StepStatus::BLOCKED => 'blocked',
                StepStatus::DONE => $step->getFinishedAt() !== null && $step->getFinishedAt() >= $doneSince ? 'done' : null,
                default => null,
            };
            if ($step->getStatus() === StepStatus::WAITING && !$isReady) {
                ++$upcoming;
            }
            if ($column !== null) {
                $item = $this->queueItem($step, $sorted, $index, $isReady, $brief, $job->getStatus(), $job->getOffRoute() !== null, self::repeatMark($job->getRepeatOf()), $this->checklistResolver->mark($job, $step, $sorted));
                // 0.28 settings, 0.21 gang (die Testjobs sind in keiner Sammelform)
                $columns[$column][] = $item + ['settings' => $this->stepSettings($step->getSettings(), $this->actorResolver->resolve($context)->german),
                    // 0.31: Anweisungen, Abweichung, „hierher verschoben“ (Testjobs haben nichts davon)
                    'instructions' => ['job' => null, 'step' => null], 'orderDeviation' => false, 'material' => $this->current->material($job, $step), 'configurationVersion' => $this->current->version($job, $step), 'moveIn' => null, 'ordoPositionId' => null, 'moveButton' => null, 'returnButton' => null, 'moveOut' => null, 'ticketOutdated' => false, 'gang' => null];
            }
        }
    }
    $rank = static fn (array $item) => ['overdue' => 0, 'today' => 1][$item['job']['urgency']] ?? 2;
    usort($columns['waiting'], static fn (array $a, array $b) => [$rank($a), -$a['job']['priority'], $a['job']['dueDate'] ?? '9999', $a['waitingSince'] ?? '9999']
        <=> [$rank($b), -$b['job']['priority'], $b['job']['dueDate'] ?? '9999', $b['waitingSince'] ?? '9999']);
    usort($columns['inProgress'], static fn (array $a, array $b) => [$a['startedAt'] ?? '', $a['stepId']] <=> [$b['startedAt'] ?? '', $b['stepId']]);
    usort($columns['blocked'], static fn (array $a, array $b) => [$a['waitingSince'] ?? '', $a['stepId']] <=> [$b['waitingSince'] ?? '', $b['stepId']]);
    usort($columns['done'], static fn (array $a, array $b) => [$b['finishedAt'] ?? '', $b['stepId']] <=> [$a['finishedAt'] ?? '', $a['stepId']]);

    return [
        'station' => $station,
        'waiting' => \array_slice($columns['waiting'], 0, $limit),
        'inProgress' => \array_slice($columns['inProgress'], 0, $limit),
        'blocked' => \array_slice($columns['blocked'], 0, $limit),
        'done' => \array_slice($columns['done'], 0, $limit),
        'upcoming' => $upcoming,
    ];
};
$old = fn (string $station, array $request) => $legacy->call($reader, $station, $request, $system);
$new = function (string $station, array $request) use ($reader, $system) {
    $r = $reader->queue($station, $request, $system);
    unset($r['generatedAt']);

    return $r;
};
$questions = fn () => (int) $conn->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
$measure = function (callable $run) use ($questions, $fresh) {
    $run(); // Aufwärmen
    $times = [];
    $n = 0;
    for ($i = 0; $i < 3; ++$i) {
        $fresh();
        $q = $questions();
        $t = hrtime(true);
        $run();
        $times[] = (hrtime(true) - $t) / 1e6;
        $n = $questions() - $q - 1;
    }
    sort($times);

    return [$n, round($times[1])];
};

$jobs = [];
$vecturaBefore = (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment');

try {
    $items = $conn->fetchAllAssociative("SELECT LOWER(HEX(oli.id)) AS id FROM order_line_item oli
        WHERE oli.version_id = UNHEX(?) AND oli.type = 'product' AND oli.parent_id IS NULL
          AND NOT EXISTS (SELECT 1 FROM ld_opus_job j WHERE j.order_line_item_id = oli.id)
        ORDER BY oli.created_at DESC LIMIT " . QUEUE_ITEMS, [Defaults::LIVE_VERSION]);
    if (count($items) < 6) {
        throw new RuntimeException('zu wenige Bestellpositionen ohne Job im Shop (' . count($items) . ')');
    }
    foreach ($items as $item) {
        $jobs[] = $jobService->createForLineItem($item['id'], Context::createDefaultContext(), 'ZQ Test');
    }
    // Station mit den meisten Schritten der Testjobs
    // nicht der erste Schritt, damit „kommt noch“ (Schritt davor offen) möglich ist
    $station = (string) $conn->fetchOne('SELECT LOWER(HEX(s.station_id)) FROM ld_opus_job_step s WHERE s.job_id IN (:ids) AND s.station_id IS NOT NULL
          AND s.position > (SELECT MIN(p.position) FROM ld_opus_job_step p WHERE p.job_id = s.job_id)
        GROUP BY s.station_id ORDER BY COUNT(*) DESC, s.station_id LIMIT 1', ['ids' => Uuid::fromHexToBytesList($jobs)], ['ids' => ArrayParameterType::BINARY]);
    $check($station !== '', 'Station mit Testschritten gefunden');

    // Gemischte Zustände: Schritt an der Station wartend (dran / noch nicht dran), in Arbeit, angehalten, heute bzw. gestern fertig;
    // Priorität und Termin verschieden, damit die Sortierung greift
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $ts = fn (string $mod) => $now->modify($mod)->format('Y-m-d H:i:s.v');
    $states = ['ready', 'upcoming', 'in_progress', 'blocked', 'done_today', 'done_yesterday'];
    foreach ($jobs as $i => $jobId) {
        $steps = $conn->fetchAllAssociative('SELECT LOWER(HEX(id)) AS id, LOWER(HEX(station_id)) AS station, position FROM ld_opus_job_step WHERE job_id = UNHEX(?) ORDER BY position, id', [$jobId]);
        $at = array_search($station, array_column($steps, 'station'), true);
        if ($at === false) {
            continue;
        }
        $state = $states[$i % count($states)];
        foreach ($steps as $k => $step) {
            if ($k < $at) {
                $before = $state === 'upcoming' && $k === $at - 1 ? 'waiting' : 'done';
                $conn->executeStatement('UPDATE ld_opus_job_step SET status = ?, finished_at = ? WHERE id = UNHEX(?)', [$before, $before === 'done' ? $ts('-3 hours') : null, $step['id']]);
            }
        }
        $self = $steps[$at]['id'];
        match ($state) {
            'ready', 'upcoming' => $conn->executeStatement('UPDATE ld_opus_job_step SET status = ?, ready_at = ? WHERE id = UNHEX(?)', ['waiting', $ts('-' . (10 + $i) . ' minutes'), $self]),
            'in_progress' => $conn->executeStatement('UPDATE ld_opus_job_step SET status = ?, ready_at = ?, started_at = ? WHERE id = UNHEX(?)', ['in_progress', $ts('-2 hours'), $ts('-' . (5 + $i) . ' minutes'), $self]),
            'blocked' => $conn->executeStatement('UPDATE ld_opus_job_step SET status = ?, ready_at = ?, blocked_at = ?, block_reason = ? WHERE id = UNHEX(?)', ['blocked', $ts('-2 hours'), $ts('-' . $i . ' minutes'), 'ZQ Test', $self]),
            'done_today' => $conn->executeStatement('UPDATE ld_opus_job_step SET status = ?, started_at = ?, finished_at = ? WHERE id = UNHEX(?)', ['done', $ts('-1 hour'), $ts('-' . $i . ' minutes'), $self]),
            'done_yesterday' => $conn->executeStatement('UPDATE ld_opus_job_step SET status = ?, started_at = ?, finished_at = ? WHERE id = UNHEX(?)', ['done', $ts('-2 days'), $ts('-2 days'), $self]),
        };
        $conn->executeStatement('UPDATE ld_opus_job SET status = ?, priority = ?, due_at = ? WHERE id = UNHEX(?)', [
            $state === 'in_progress' ? 'in_progress' : 'waiting', $i % 3, $i % 4 === 0 ? null : $ts(($i % 4 - 2) . ' days'), $jobId,
        ]);
    }

    // Vergleich alt ↔ neu
    $first = $conn->fetchAssociative("SELECT j.job_number, o.order_number, oc.last_name, JSON_UNQUOTE(JSON_EXTRACT(j.configuration, '$.material.key')) AS material
        FROM ld_opus_job j JOIN `order` o ON o.id = j.order_id AND o.version_id = j.order_version_id
        LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id WHERE j.id = UNHEX(?)", [$jobs[0]]);
    $requests = [
        'ohne Filter' => [],
        'Begrenzung 2' => ['limit' => 2],
        'Begrenzung 1' => ['limit' => 1],
        'fertig seit vorgestern' => ['doneSince' => $now->modify('-3 days')->format(DATE_ATOM)],
        'Suche Bestellnummer' => ['term' => (string) $first['order_number']],
        'Suche Jobnummer' => ['term' => (string) $first['job_number']],
        'Suche Nachname (groß)' => ['term' => mb_strtoupper((string) $first['last_name'])],
        'Suche ohne Treffer' => ['term' => 'zq-gibt-es-nicht'],
    ];
    if (is_string($first['material']) && $first['material'] !== 'null') {
        $requests['Material'] = ['materials' => [$first['material']]];
        $requests['Material + Begrenzung 1'] = ['materials' => [$first['material']], 'limit' => 1];
    }
    $requests['Material unbekannt'] = ['materials' => ['zq-unbekannt']];
    foreach ($requests as $name => $request) {
        $fresh();
        $a = $old($station, $request);
        $fresh();
        $b = $new($station, $request);
        // 0.31.1: Ordo-Position gegen Ordos Tabelle prüfen; der alte Weg kennt sie nicht, danach zählt der Rest der Antwort
        foreach (['waiting', 'inProgress', 'blocked', 'done'] as $k) {
            foreach ($b[$k] as $n => $entry) {
                $expected = $k === 'done' ? null : ($conn->fetchOne('SELECT LOWER(HEX(id)) FROM ld_ordo_position WHERE order_line_item_id = UNHEX(?)', [$entry['job']['lineItem']['id']]) ?: null);
                if ($entry['ordoPositionId'] !== $expected) {
                    $check(false, 'Ordo-Position an der Karte: ' . $name . ' ' . $k, [$entry['ordoPositionId'], $expected]);
                }
                // 0.33: Werkzeugkasten genau dort, wo auch die Ordo-Position steht
                if (is_array($entry['moveButton']) !== ($expected !== null) || is_array($entry['returnButton']) !== ($expected !== null)) {
                    $check(false, 'Werkzeugkasten an der Karte: ' . $name . ' ' . $k, [$entry['moveButton'], $entry['returnButton'], $expected]);
                }
                $b[$k][$n]['moveButton'] = $b[$k][$n]['returnButton'] = null;
                $b[$k][$n]['ordoPositionId'] = null;
            }
        }
        $sizes = fn (array $r) => array_map(fn ($k) => count($r[$k]), ['waiting', 'inProgress', 'blocked', 'done']) + [4 => $r['upcoming']];
        // Vergleich in JSON-Form (so liefert die Route aus): leere Objekte wie defaults {} sind Objekte, === vergleicht sie nach Identität
        $same = json_encode($a) === json_encode($b);
        $check($same, 'gleiche Antwort wie bisher: ' . $name . ' ' . json_encode($sizes($b)), $same ? null : ['alt' => $sizes($a), 'neu' => $sizes($b),
            'diff' => array_values(array_filter(['waiting', 'inProgress', 'blocked', 'done', 'upcoming', 'station'], fn ($k) => json_encode($a[$k]) !== json_encode($b[$k])))]);
    }
    $full = $new($station, []);
    $check(count($full['waiting']) > 0 && count($full['inProgress']) > 0 && count($full['blocked']) > 0 && count($full['done']) > 0 && $full['upcoming'] > 0, 'alle Spalten und „kommt noch“ belegt', [count($full['waiting']), count($full['inProgress']), count($full['blocked']), count($full['done']), $full['upcoming']]);
    $mine = array_filter([...$full['waiting'], ...$full['inProgress'], ...$full['blocked'], ...$full['done']], fn ($x) => in_array($x['job']['id'], $jobs, true));
    $check($mine !== [] && array_filter($mine, fn ($x) => $x['job']['order']['orderNumber'] === '' || $x['job']['lineItem']['position'] === null) === [], 'Bestellnummer und Position aus der Abfrage gesetzt');

    // Abfragen und Zeit
    [$qOld, $tOld] = $measure(fn () => $old($station, []));
    [$qNew, $tNew] = $measure(fn () => $new($station, []));
    echo "       Warteschlange ohne Filter: alt $qOld Abfragen / $tOld ms, neu $qNew Abfragen / $tNew ms" . PHP_EOL;
    [$qOld1, $tOld1] = $measure(fn () => $old($station, ['limit' => 1]));
    [$qNew1, $tNew1] = $measure(fn () => $new($station, ['limit' => 1]));
    echo "       Begrenzung 1: alt $qOld1 Abfragen / $tOld1 ms, neu $qNew1 Abfragen / $tNew1 ms" . PHP_EOL;
    $check($tNew <= $tOld && $tNew1 < $tOld1, 'neu nicht langsamer, mit Begrenzung schneller', [$tOld, $tNew, $tOld1, $tNew1]);
    $check((int) $conn->fetchOne('SELECT COUNT(*) FROM ld_vectura_shipment') === $vecturaBefore, 'keine Sendung bei Vectura angelegt');
} catch (\Throwable $e) {
    $check(false, 'Ausnahme: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($jobs as $id) {
        $conn->executeStatement('DELETE FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    $left = 0;
    foreach ($jobs as $id) {
        $left += (int) $conn->fetchOne('SELECT COUNT(*) FROM ld_opus_job WHERE id = UNHEX(?)', [$id]);
    }
    echo 'Aufgeräumt, Reste: ' . $left . PHP_EOL;
}
echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
