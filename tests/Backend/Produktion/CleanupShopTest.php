<?php
// Shop-Test „Aufräumen 2026-12-07“: geändertes Verhalten ohne eigene Daten im Shop.
// - Begründung mit Regeln: kein führendes „; “ bei leerem Grund, Sprache des Handelnden.
// - Akteur je Anfrage zwischengespeichert, reset() leert.
// Schreibt nichts in die Datenbank.
//
// Aufruf auf LD-DEV:
//   docker cp tests/Backend/Produktion/CleanupShopTest.php shopware:/tmp/opus-cleanup.php && docker exec shopware php /tmp/opus-cleanup.php
declare(strict_types=1);

use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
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
$prop = fn (object $o, string $p) => (fn () => $this->$p)->call($o);

// 1. withRules
$withRules = (new ReflectionMethod(JobService::class, 'withRules'))->getClosure(null);
$route = ['rules' => [['name' => 'Laminat']]];
$check($withRules('', $route) === 'Regeln „Laminat“', 'leerer Grund + Regel: ohne „; “', $withRules('', $route));
$check($withRules(null, $route) === 'Regeln „Laminat“', 'kein Grund + Regel');
$check($withRules('Ordo', $route) === 'Ordo; Regeln „Laminat“', 'Grund + Regel');
$check($withRules('Ordo', $route, false) === 'Ordo; Rules “Laminat”', 'Grund + Regel englisch', $withRules('Ordo', $route, false));
$check($withRules('', ['rules' => []]) === null && $withRules(null, ['rules' => []]) === null, 'ohne Grund und Regel: null');

// 2. Akteur zwischengespeichert
$resolver = $prop($c->get(JobReader::class), 'actorResolver');
$adminId = (string) $conn->fetchOne('SELECT LOWER(HEX(id)) FROM `user` WHERE admin = 1 AND active = 1 ORDER BY created_at LIMIT 1');
$ctx = new Context(new AdminApiSource($adminId));
$questions = fn (): int => (int) $conn->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
$resolver->reset();
$a1 = $resolver->resolve($ctx);
$q = $questions();
$a2 = $resolver->resolve($ctx);
$check($questions() - $q === 1 && $a1 === $a2 && $a1->userId === $adminId, 'zweiter Aufruf ohne Abfrage, gleicher Akteur');
$resolver->reset();
$a3 = $resolver->resolve($ctx);
$check($a3 !== $a1 && $a3->name === $a1->name && $a3->german === $a1->german, 'reset(): neu gelesen, gleicher Inhalt');

echo "--- $ok ok, $bad Fehler" . PHP_EOL;
exit($bad > 0 ? 1 : 0);
