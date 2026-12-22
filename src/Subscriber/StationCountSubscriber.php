<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Service\Home\HomeTileRules;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\StationReader;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zählvertrag (Ordo-Vertrag 1.44, 5.27; Opus-Vertrag 0.30): liefert je Ordo-Station von Opus „zu tun“, „Info“ und Warnung.
 *
 * - todo: an der Maschine dran (wartet und ist an der Reihe, in Arbeit, angehalten)
 * - info: kommt noch (ein früherer Schritt ist offen; an der Maschine als „n kommen noch“)
 * - warn: überfällig (dran oder in Arbeit) plus angehalten; nur aus todo, ohne Doppelzählung
 * - `opus.metrics`: keine Zahl (todo null)
 *
 * Dieselbe Abfrage wie die Zähler der Stationsliste (StationReader::activeCounts), eine für alle Stationen. Hört nur auf den Namen.
 */
class StationCountSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'ordo.station_counts.collect';
    private const LIST_PREFIX = 'list:ld.opus.workspace/';

    public function __construct(
        private readonly StationReader $stationReader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'onCounts'];
    }

    public function onCounts(object $event): void
    {
        if (!method_exists($event, 'getStations') || !method_exists($event, 'getContext') || !method_exists($event, 'setCount')) {
            return;
        }
        $context = $event->getContext();
        if (!$context instanceof Context) {
            return;
        }
        try {
            $machines = [];
            foreach ((array) $event->getStations() as $station) {
                if (!\is_array($station) || ($station['plugin'] ?? null) !== OrdoPathService::PLUGIN || !\is_string($station['id'] ?? null)) {
                    continue;
                }
                $type = (string) ($station['typeKey'] ?? '');
                if ($type === OrdoPathSubscriber::METRICS_TYPE) {
                    if ($context->isAllowed('ld_opus.metrics')) {
                        $event->setCount($station['id'], null);
                    }
                } elseif ($type === HomeTileRules::STATION_TYPE) {
                    $machines[$station['id']] = HomeTileRules::machineIds($station);
                } elseif (str_starts_with($type, self::LIST_PREFIX)) {
                    $id = strtolower(substr($type, \strlen(self::LIST_PREFIX)));
                    $machines[$station['id']] = Uuid::isValid($id) ? [$id] : [];
                }
            }
            if ($machines === [] || !$context->isAllowed(HomeTileRules::PRIVILEGE)) {
                return;
            }
            $counts = $this->stationReader->activeCounts(array_values(array_unique(array_merge(...array_values($machines)))));
            foreach ($machines as $stationId => $ids) {
                $event->setCount((string) $stationId, ...self::sum(array_intersect_key($counts, array_flip($ids))));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Zahlen der Stationen nicht geliefert', ['exception' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $counts Zeilen aus StationReader::activeCounts()
     *
     * @return array{0: int, 1: int, 2: int} todo, info, warn
     */
    public static function sum(array $counts): array
    {
        $of = static fn (string $key): int => (int) array_sum(array_map(static fn (array $row): int => (int) ($row[$key] ?? 0), $counts));

        return [$of('waiting') + $of('in_progress') + $of('blocked'), $of('upcoming'), $of('overdue') + $of('blocked')];
    }
}
