<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Vertrag 0.18 (Ordo-Vertrag 1.22, admin-api.md 5.12.2, 5.13): Opus im Auftragsweg und als Stationstyp. Hört nur auf die
 * Namen (keine Ordo-Klassen); ohne Ordo passiert nichts.
 *
 * - ordo.position_path.collect (Priorität 10, vor Vectura): Schritte des Opus-Jobs
 * - ordo.position_path.execute: forward, back, move, skip an Opus-Schritten
 * - ordo.position.goods_received: Job zum Wareneingang
 * - ordo.station_types.collect (Priorität 0, vor Ordos Übergang −100): Typen `opus.station` und `opus.metrics` (Kennzahlen)
 *
 * Fehler beim Sammeln und beim Wareneingang dürfen Ordo nie abbrechen (Shopware-Log); execute meldet sie über fail().
 */
class OrdoPathSubscriber implements EventSubscriberInterface
{
    public const COLLECT = 'ordo.position_path.collect';
    public const EXECUTE = 'ordo.position_path.execute';
    public const GOODS_RECEIVED = 'ordo.position.goods_received';
    public const METRICS_TYPE = 'opus.metrics';
    public const STATION_TYPES = 'ordo.station_types.collect';
    /** 0.31 (Ordo 1.52, 5.34.11): Arbeit einer Ordo-Station verlegen, z. B. vor dem Abschalten */
    public const STATION_RELOCATE = 'ordo.station.relocate';
    /** 0.31 (Ordo 1.52, 5.34.4): bedeuten, dass an der Position gearbeitet wird; danach gibt es kein Rückgängig mehr */
    public const START_EVENTS = [OpusStepEvent::STEP_STARTED, OpusStepEvent::STEP_FINISHED, OpusStepEvent::STEP_BLOCKED, OpusStepEvent::STEP_SKIPPED, OpusStepEvent::STEP_PROBLEM_REPORTED];

    public function __construct(
        private readonly OrdoPathService $path,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::COLLECT => ['onCollect', 10],
            self::EXECUTE => ['onExecute', 0],
            self::GOODS_RECEIVED => ['onGoodsReceived', 0],
            self::STATION_TYPES => ['onStationTypes', 0],
            self::STATION_RELOCATE => ['onStationRelocate', 0],
        ];
    }

    public function onCollect(object $event): void
    {
        try {
            $this->path->collect($event);
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Auftragsweg für Ordo nicht gemeldet.', ['exception' => $e]);
        }
    }

    public function onExecute(object $event): void
    {
        try {
            $this->path->execute($event);
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Aktion aus Ordo fehlgeschlagen.', ['exception' => $e]);
            if (method_exists($event, 'fail') && method_exists($event, 'getPlugin') && $event->getPlugin() === OrdoPathService::PLUGIN) {
                $event->fail('Opus konnte die Aktion nicht ausführen. Bitte in Opus prüfen.');
            }
        }
    }

    public function onGoodsReceived(object $event): void
    {
        try {
            $values = method_exists($event, 'getValues') ? $event->getValues() : [];
            $path = \is_array($values['path'] ?? null) ? $values['path'] : null;
            if ($path !== null) {
                $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
                $this->path->goodsReceived($path, $context);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Job zum Wareneingang nicht angelegt.', ['exception' => $e]);
        }
    }

    public function onStationRelocate(object $event): void
    {
        try {
            $this->path->relocateStation($event);
        } catch (\Throwable $e) {
            // nicht beantwortet: Ordo lässt die Station aktiv
            $this->logger->error('Opus: Arbeit einer Station nicht verlegt.', ['exception' => $e]);
        }
    }

    /**
     * Typ `opus.station` (5.12.2): eine oder mehrere Opus-Maschinen als eine Ordo-Station.
     */
    public function onStationTypes(object $event): void
    {
        if (!method_exists($event, 'addType')) {
            return;
        }
        $event->addType([
            'key' => OrdoPathService::STATION_TYPE,
            'plugin' => OrdoPathService::PLUGIN,
            'kind' => 'flow',
            'label' => ['de-DE' => 'Opus-Maschine oder Arbeitsschritt', 'en-GB' => 'Opus machine or work step'],
            'icon' => 'regular-cog',
            'configSchema' => [['name' => 'opusStationIds', 'type' => 'ids', 'required' => true]],
            'privileges' => ['view' => ['ld_opus.viewer'], 'edit' => ['ld_opus.worker']],
            'orderStates' => ['released', 'in_production', 'ready_to_ship'],
            'section' => 'production', // 0.31 (Ordo 1.52): Vorgabe, Verpackung und Versand meldet collect() als shipping
            'acceptsMove' => true,
        ]);
        if (method_exists($event, 'addRelocator')) {
            $event->addRelocator(['typeKey' => OrdoPathService::STATION_TYPE]);
        }
        if (method_exists($event, 'addStartEvents')) {
            $event->addStartEvents(['plugin' => OrdoPathService::PLUGIN, 'events' => self::START_EVENTS]);
        }
        // F10 (Benutzer 22.12.2026): Kennzahlen als Station im Chef-Arbeitsplatz, neben Ordos „Statistik“
        $event->addType([
            'key' => self::METRICS_TYPE,
            'plugin' => OrdoPathService::PLUGIN,
            'kind' => 'overview',
            'label' => ['de-DE' => 'Produktionskennzahlen', 'en-GB' => 'Production figures'],
            'icon' => 'regular-chart-line',
            'configSchema' => [],
            'privileges' => ['view' => ['ld_opus.metrics'], 'edit' => ['ld_opus.metrics']],
        ]);
        if (method_exists($event, 'addOffer')) {
            $event->addOffer(['key' => self::METRICS_TYPE, 'typeKey' => self::METRICS_TYPE, 'name' => 'Produktionskennzahlen', 'config' => []]);
        }
    }
}
