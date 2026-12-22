<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\BlockReason;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepEntity;
use Lohndruckerei\Opus\Core\Content\JobStep\RerouteReason;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Core\Content\Station\StationCode;
use Lohndruckerei\Opus\Event\OpusStepEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 0.18 (Ordo-Vertrag 1.22, admin-api.md 5.13): Opus im Auftragsweg von Ordo.
 *
 * - collect(): Schritte des normalen Jobs je Position an `ordo.position_path.collect` (Abschnitte production/shipping)
 * - execute(): `ordo.position_path.execute` – forward, back, move, skip über die bestehenden Dienste (StepService)
 * - hold()/released(): Anhalten durch Ordo (blockReasonCode ordo_hold) und Fortsetzen; Neustart ab RIP nach einer Anfrage
 *   an die Datenprüfung (`afterArtworkRequest`)
 * - goodsReceived(): Job zum Wareneingang (`ordo.position.goods_received`)
 *
 * Lose gekoppelt: Ordos Ereignisse nur über Methodennamen, Ordo-Stationen nur lesend über die DAL (`ld_ordo_station`).
 */
class OrdoPathService
{
    public const PLUGIN = 'opus';
    public const STEP_PREFIX = 'opus:step:';
    public const STATION_TYPE = 'opus.station';
    public const PROBLEM_HANDLER = 'opus.problem';
    public const OPEN_ACTION = 'specific:opus_open';
    public const OPEN_HANDLER = 'opus.open';
    /** Abschnitt Versand: Verpackung mit Sammelversand (Code shipping) und Versand (Code vers) */
    public const SHIPPING_CODES = [StationCode::SHIPPING, 'vers'];
    /** Ordo-Positionsstatus der Datenprüfung: der Ordo-Halt bleibt, bis Proba wieder freigibt (5.13.5) */
    public const ARTWORK_STATES = ['awaiting_artwork', 'artwork_check', 'artwork_rejected', 'awaiting_approval'];
    public const ACTOR_NAME = 'Ordo';

    public function __construct(
        private readonly Connection $connection,
        private readonly JobReader $jobReader,
        private readonly StepService $stepService,
        private readonly StepEventBuilder $eventBuilder,
        private readonly DefinitionInstanceRegistry $registry,
        private readonly JobService $jobService,
        private readonly ActorResolver $actorResolver,
        private readonly ?OutboxProbe $outbox = null,
        private readonly ?GangService $gangService = null,
        private readonly ?GangReader $gangReader = null,
    ) {
    }

    /**
     * Schritte je Position melden (5.13.2). $event: getPositions(), addSteps().
     */
    public function collect(object $event): void
    {
        if (!method_exists($event, 'getPositions') || !method_exists($event, 'addSteps')) {
            return;
        }
        $positions = [];
        foreach ((array) $event->getPositions() as $position) {
            $lineItemId = \is_array($position) ? strtolower((string) ($position['lineItemId'] ?? '')) : '';
            if (Uuid::isValid($lineItemId) && \is_string($position['positionId'] ?? null)) {
                $positions[$lineItemId] = $position['positionId'];
            }
        }
        $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
        foreach ($this->normalJobs(array_keys($positions), $context) as $lineItemId => $job) {
            foreach ($this->pathSteps($job) as $section => $steps) {
                $event->addSteps(self::PLUGIN, $section, $positions[$lineItemId], $steps);
            }
        }
    }

    /**
     * Weg eines Jobs als Ordo-Schritte, nach Abschnitt (ohne Datenprüfung).
     *
     * @return array<string, list<array<string, mixed>>> section => Schritte
     */
    public function pathSteps(OpusJobEntity $job): array
    {
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $ready = StepFlow::readiness($sorted);
        $current = $job->getStatus() === JobStatus::DONE ? null : StepFlow::current($sorted);
        $result = [];
        // 0.21: Hinweis „Sammelform SF_… mit …“ am aktuellen Schritt eines Mitglieds
        $gang = $current !== null ? ($this->gangReader?->activeForJobs([$job->getId()])[$job->getId()] ?? null) : null;
        $gangHint = $gang !== null ? 'Sammelform ' . $gang['number'] . (($others = $this->gangReader->otherJobNumbers($gang['gangId'], $job->getId())) !== [] ? ' mit ' . implode(', ', $others) : '') : null;
        foreach ($sorted as $step) {
            $code = $step->getStation()?->getCode();
            if ($code === StationCode::DATA_CHECK) {
                continue;
            }
            $section = self::section($code);
            $isCurrent = $current !== null && $current->getId() === $step->getId();
            $state = match (true) {
                $step->getStatus() === StepStatus::DONE => 'done',
                $step->getStatus() === StepStatus::SKIPPED => 'skipped',
                $step->getStatus() === StepStatus::BLOCKED => 'blocked',
                $step->getStatus() === StepStatus::IN_PROGRESS => 'current',
                $step->getStatus() === StepStatus::WAITING && ($ready[$step->getId()] ?? false) => 'current',
                default => 'planned',
            };
            $name = $step->getStation()?->getName();
            $label = $name !== null && $name !== ''
                ? ['de-DE' => $name, 'en-GB' => $name]
                : ['de-DE' => $step->getProcess()?->label(true) ?? 'Opus', 'en-GB' => $step->getProcess()?->label(false) ?? 'Opus'];
            [$at, $by] = match ($step->getStatus()) {
                StepStatus::DONE => [$step->getFinishedAt(), $step->getFinishedByName()],
                StepStatus::BLOCKED => [$step->getBlockedAt(), $step->getBlockedByName()],
                default => [null, null],
            };
            $hint = match ($step->getStatus()) {
                StepStatus::SKIPPED => $step->getSkipReason(),
                StepStatus::BLOCKED => $step->getBlockReason(),
                StepStatus::WAITING => $step->getNote(),
                default => null,
            };
            if ($gangHint !== null && $isCurrent) {
                $hint = \is_string($hint) && trim($hint) !== '' ? $gangHint . ' · ' . trim($hint) : $gangHint;
            }
            $skippable = self::skippable($step, $section);
            $open = \in_array($step->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS, StepStatus::BLOCKED], true);
            $entry = [
                'key' => self::STEP_PREFIX . $step->getId(),
                'label' => $label,
                'state' => $state,
                'stationTypeKey' => self::STATION_TYPE,
                'skippable' => $skippable,
                'actions' => $isCurrent ? self::actions($step, $section, $skippable, $this->viaGroup($job->getId(), $step)) : [],
            ];
            if ($step->getStationId() !== null) {
                $entry['stationRef'] = self::STATION_TYPE . ':' . $step->getStationId();
            }
            if ($at !== null) {
                $entry['at'] = OpusTime::dateTime($at);
            }
            if (\is_string($by) && $by !== '') {
                $entry['by'] = $by;
            }
            if (\is_string($hint) && trim($hint) !== '') {
                $entry['hint'] = mb_substr(trim($hint), 0, 200);
            }
            if ($open) {
                $entry['problemHandler'] = self::PROBLEM_HANDLER;
            }
            $result[$section][] = $entry;
        }

        return $result;
    }

    /**
     * Aktion ausführen (5.13.4). Antwortet nur für eigene Schritte (`getPlugin()` opus), sonst nichts.
     */
    public function execute(object $event): void
    {
        if (!method_exists($event, 'getStepKey') || !method_exists($event, 'handled') || !method_exists($event, 'fail')) {
            return;
        }
        $plugin = method_exists($event, 'getPlugin') ? (string) $event->getPlugin() : self::PLUGIN;
        $stepKey = (string) $event->getStepKey();
        if ($plugin !== self::PLUGIN || !str_starts_with($stepKey, self::STEP_PREFIX)) {
            return;
        }
        $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
        $german = $this->german($context);
        $action = (string) $event->getAction();
        $reason = self::text(method_exists($event, 'getReason') ? $event->getReason() : null);
        $target = method_exists($event, 'getTargetKey') ? $event->getTargetKey() : null;
        $position = method_exists($event, 'getPosition') ? (array) $event->getPosition() : [];
        $eventId = method_exists($event, 'getEventId') ? (string) $event->getEventId() : null;

        try {
            $job = $this->jobOfStep(substr($stepKey, \strlen(self::STEP_PREFIX)), $context);
            $lineItemId = strtolower((string) ($position['lineItemId'] ?? ''));
            if ($job === null || $job->getKind() !== null || $job->getStatus() === JobStatus::CANCELLED
                || ($lineItemId !== '' && $job->getOrderLineItemId() !== $lineItemId)) {
                $event->fail($german ? 'Dieser Opus-Schritt gehört nicht (mehr) zu dieser Position. Bitte die Seite neu laden.' : 'This Opus step no longer belongs to this position. Please reload.');

                return;
            }
            $step = $job->getSteps()?->get(substr($stepKey, \strlen(self::STEP_PREFIX)));
            $sorted = StepFlow::sorted($job->getSteps() ?? []);
            if ($step === null || StepFlow::current($sorted)?->getId() !== $step->getId()) {
                $event->fail($german ? 'Der Arbeitsauftrag steht nicht mehr an diesem Schritt. Bitte die Seite neu laden.' : 'The work order is no longer at this step. Please reload.');

                return;
            }
            $this->run($action, $job, $step, $sorted, $target, $reason, $eventId, $german, $context);
            $event->handled(['jobId' => $job->getId(), 'stepId' => $step->getId()]);
        } catch (OpusException $e) {
            $event->fail(self::message($e, $german));
        } catch (\DomainException $e) {
            $event->fail($e->getMessage());
        } finally {
            $this->eventBuilder->claimEventId(null);
        }
    }

    /**
     * @param list<OpusJobStepEntity> $sorted
     */
    private function run(string $action, OpusJobEntity $job, OpusJobStepEntity $step, array $sorted, ?string $target, ?string $reason, ?string $eventId, bool $german, Context $context): void
    {
        $section = self::section($step->getStation()?->getCode());
        $why = $reason ?? ($german ? 'über die Seitenleiste „Auftrag“' : 'via the “Order” side panel');
        switch ($action) {
            case 'forward':
                if ($step->getStatus() === StepStatus::BLOCKED) {
                    throw new \DomainException($german ? 'Der Schritt ist angehalten. Zuerst das Problem lösen bzw. fortsetzen.' : 'The step is on hold. Resolve the problem first.');
                }
                if ($this->inOpenGroup($job->getId(), $step)) {
                    throw new \DomainException(self::viaGroupText($german));
                }
                // 0.21: in einer Sammelform meldet forward die ganze Sammelform an dieser Maschine fertig
                if ($this->gangService?->forwardFromOrdo($job, $step, $reason, $eventId, $context)) {
                    return;
                }
                // 0.20: ohne Gruppe bei ausgeschaltetem Korb ordnet finish zuerst zu und lehnt dann mit SHIPPING_VIA_GROUP ab
                $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::STEP_FINISHED]);
                $this->stepService->finish($step->getId(), $step->getStatus(), $reason, $context);

                return;
            case 'skip':
                if (!self::skippable($step, $section)) {
                    throw new \DomainException($german ? 'Diesen Schritt lässt Opus nicht überspringen (Verpackung, Versand und laufende Schritte nie).' : 'Opus does not allow skipping this step.');
                }
                $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::STEP_SKIPPED]);
                $this->stepService->skip($step->getId(), $step->getStatus(), $why, $context);

                return;
            case 'back':
            case 'move':
                [$toStationId, $forward] = $this->target($target, $step, $sorted, $german, $context);
                $this->eventBuilder->claimEventId($eventId, [OpusStepEvent::STEP_REROUTED]);
                $this->stepService->reroute($step->getId(), $step->getStatus(), $job->getRevision(), $toStationId, RerouteReason::OTHER, $why,
                    $action === 'move' && $forward ? 'none' : 'recommended', $context);

                return;
        }

        throw new \DomainException($german ? 'Diese Aktion ist gerade nicht möglich.' : 'This action is not possible right now.');
    }

    /**
     * Ziel `opus:step:<id>` (Schritt desselben Jobs) bzw. `station:<ordoStationId>` (erste Opus-Maschine der Ordo-Station).
     *
     * @param list<OpusJobStepEntity> $sorted
     *
     * @return array{0: string, 1: bool} Opus-Station, vorwärts?
     */
    private function target(?string $target, OpusJobStepEntity $from, array $sorted, bool $german, Context $context): array
    {
        $unknown = new \DomainException($german ? 'Ziel unbekannt. Bitte die Seite neu laden.' : 'Unknown target. Please reload.');
        if ($target !== null && str_starts_with($target, self::STEP_PREFIX)) {
            $id = substr($target, \strlen(self::STEP_PREFIX));
            $index = null;
            $fromIndex = null;
            foreach ($sorted as $i => $step) {
                if ($step->getId() === $id) {
                    $index = $i;
                }
                if ($step->getId() === $from->getId()) {
                    $fromIndex = $i;
                }
            }
            $stationId = $index !== null ? $sorted[$index]->getStationId() : null;
            if ($stationId === null || $fromIndex === null) {
                throw $unknown;
            }

            return [$stationId, $index > $fromIndex];
        }
        if ($target !== null && str_starts_with($target, 'station:')) {
            $ids = $this->ordoStationOpusIds(substr($target, 8), $context);
            if ($ids === []) {
                throw $unknown;
            }

            return [$ids[0], true];
        }

        throw $unknown;
    }

    /**
     * Ordo hat die Position angehalten (to on_hold): aktueller Schritt des normalen Jobs → blocked ordo_hold.
     */
    public function hold(string $lineItemId, ?string $reason, Context $context): void
    {
        $job = $this->normalJobs([$lineItemId], $context)[strtolower($lineItemId)] ?? null;
        if ($job === null || $job->getStatus() === JobStatus::DONE) {
            return;
        }
        $current = StepFlow::current(StepFlow::sorted($job->getSteps() ?? []));
        if ($current === null || !\in_array($current->getStatus(), [StepStatus::WAITING, StepStatus::IN_PROGRESS], true)) {
            return; // schon angehalten (Problem, Datentausch) oder nichts dran
        }
        $this->stepService->blockByIntegration($current->getId(), self::actor(), self::holdText($reason), $context, BlockReason::ORDO_HOLD);
    }

    /**
     * Ordo-Status nach dem Anhalten: in der Datenprüfung bleibt der Halt (Grund „Wartet auf die Datenprüfung“), sonst werden
     * nur die ordo_hold-Schritte frei. Mit $afterArtworkRequest beginnt derselbe Job danach beim ersten Schritt neu (RIP).
     */
    public function stateChanged(string $lineItemId, ?string $from, ?string $to, ?string $reason, ?string $afterArtworkRequest, Context $context): void
    {
        if ($to === null || \in_array($to, ['on_hold', 'cancelled'], true)) {
            return;
        }
        $job = $this->normalJobs([$lineItemId], $context)[strtolower($lineItemId)] ?? null;
        if ($job === null) {
            return;
        }
        $held = array_values(array_filter(StepFlow::sorted($job->getSteps() ?? []),
            static fn (OpusJobStepEntity $s) => $s->getStatus() === StepStatus::BLOCKED && $s->getBlockReasonCode() === BlockReason::ORDO_HOLD));
        if (\in_array($to, self::ARTWORK_STATES, true)) {
            $text = self::holdText('Wartet auf die Datenprüfung');
            foreach ($held as $step) {
                if ($step->getBlockReason() !== $text) {
                    $this->stepService->changeBlockReason($step->getId(), self::actor(), $text, $context);
                }
            }

            return;
        }
        foreach ($held as $step) {
            $this->stepService->unblockByIntegration($step->getId(), $step->getBlockPreviousStatus() === StepStatus::IN_PROGRESS ? StepStatus::IN_PROGRESS : StepStatus::WAITING,
                self::actor(), $from === 'on_hold' ? 'In Ordo fortgesetzt' : 'In Ordo freigegeben', $context);
        }
        if ($to === 'released' && $afterArtworkRequest !== null && $afterArtworkRequest !== '') {
            $this->restart($job->getId(), $context);
        }
    }

    /**
     * Neustart ab dem ersten Schritt nach der Datenprüfung (5.13.5): Umleiten vom aktuellen Schritt auf dessen Maschine.
     */
    private function restart(string $jobId, Context $context): void
    {
        $job = $this->jobReader->load($jobId, $context);
        if ($job === null || \in_array($job->getStatus(), [JobStatus::DONE, JobStatus::CANCELLED], true)) {
            return;
        }
        $sorted = StepFlow::sorted($job->getSteps() ?? []);
        $first = null;
        foreach ($sorted as $step) {
            if ($step->getStation()?->getCode() !== StationCode::DATA_CHECK) {
                $first = $step;
                break;
            }
        }
        $current = StepFlow::current($sorted);
        if ($first === null || $current === null || $first->getStationId() === null || $current->getStationId() === $first->getStationId()) {
            return; // steht schon dort (auch bei doppeltem Ereignis)
        }
        $this->stepService->reroute($current->getId(), $current->getStatus(), $job->getRevision(), $first->getStationId(), RerouteReason::DATA_ERROR,
            'Neue Druckdaten nach Anfrage an die Datenprüfung', 'recommended', $context, self::actor());
    }

    /**
     * Wareneingang quittiert (5.13.8): Job mit den gewählten Arbeitsschritten plus Verpackung bzw. nur Verpackung.
     *
     * @param array<string, mixed> $values getValues()['path']
     */
    public function goodsReceived(array $values, Context $context): ?string
    {
        $lineItemId = strtolower((string) ($values['lineItemId'] ?? ''));
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $next = ($values['next'] ?? null) === 'production' ? 'production' : 'shipping';
        $processes = $next === 'production'
            ? array_values(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : null, (array) ($values['processes'] ?? [])), static fn ($id) => $id !== null && Uuid::isValid($id)))
            : [];
        $reason = 'Wareneingang in Ordo' . ($next === 'production'
            ? ($processes === [] ? ': Weiterverarbeitung ohne Auswahl – Schritte in Opus hinzufügen' : ': Weiterverarbeitung')
            : ': nur Verpackung');
        $why = self::text($values['reason'] ?? null);

        return $this->jobService->createForGoodsIn($lineItemId, $processes, $context, self::ACTOR_NAME, $reason . ($why !== null ? ' (' . $why . ')' : ''));
    }

    /**
     * Normaler Job (kind null, nicht abgebrochen) je Position.
     *
     * @param list<string> $lineItemIds
     *
     * @return array<string, OpusJobEntity> lineItemId → Job
     */
    public function normalJobs(array $lineItemIds, Context $context): array
    {
        $ids = array_values(array_filter(array_map('strtolower', $lineItemIds), [Uuid::class, 'isValid']));
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(order_line_item_id)) AS line_item_id FROM ld_opus_job
             WHERE order_line_item_id IN (:ids) AND kind IS NULL AND status <> :cancelled ORDER BY created_at',
            ['ids' => Uuid::fromHexToBytesList($ids), 'cancelled' => JobStatus::CANCELLED],
            ['ids' => ArrayParameterType::BINARY],
        );
        $map = [];
        foreach ($rows as $row) {
            $map[$row['line_item_id']] ??= $row['id'];
        }
        $jobs = $this->jobReader->loadMany(array_values($map), $context);
        $result = [];
        foreach ($map as $lineItemId => $jobId) {
            $job = $jobs->get($jobId);
            if ($job !== null) {
                $result[$lineItemId] = $job;
            }
        }

        return $result;
    }

    private function jobOfStep(string $stepId, Context $context): ?OpusJobEntity
    {
        if (!Uuid::isValid($stepId)) {
            return null;
        }
        $jobId = $this->connection->fetchOne('SELECT LOWER(HEX(job_id)) FROM ld_opus_job_step WHERE id = :id', ['id' => Uuid::fromHexToBytes($stepId)]);

        return \is_string($jobId) ? $this->jobReader->load($jobId, $context) : null;
    }

    /**
     * Opus-Stationen einer Ordo-Station (`config.opusStationIds`), nur aktive.
     *
     * @return list<string>
     */
    private function ordoStationOpusIds(string $ordoStationId, Context $context): array
    {
        if (!Uuid::isValid($ordoStationId) || !$this->registry->has('ld_ordo_station')) {
            return [];
        }
        try {
            $station = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->registry->getRepository('ld_ordo_station')->search(new Criteria([$ordoStationId]), $c)->first());
            $config = $station?->get('config');
        } catch (\Throwable) {
            return [];
        }
        $ids = array_values(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : null, (array) ($config['opusStationIds'] ?? [])), static fn ($id) => $id !== null && Uuid::isValid($id)));
        if ($ids === []) {
            return [];
        }
        $active = $this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE id IN (:ids) AND active = 1', ['ids' => Uuid::fromHexToBytesList($ids)], ['ids' => ArrayParameterType::BINARY]);

        return array_values(array_filter($ids, static fn ($id) => \in_array($id, $active, true)));
    }

    public static function section(?string $code): string
    {
        return \in_array($code, self::SHIPPING_CODES, true) ? 'shipping' : 'production';
    }

    /**
     * Opus' Regel (0.18): nur wartende Schritte im Abschnitt production; Verpackung, Versand, Datenprüfung nie.
     */
    public static function skippable(OpusJobStepEntity $step, string $section): bool
    {
        return $section === 'production' && $step->getStatus() === StepStatus::WAITING && $step->getStation()?->getCode() !== StationCode::DATA_CHECK;
    }

    /**
     * 0.12/0.19/0.20: Läuft der Verpackungs-Schritt über die Sendungsgruppe („Versand fertig“ nur je Sendung in Opus, kein
     * forward)? Ja in einer offenen Gruppe; ohne Gruppe, wenn Vecturas Ausgangskorb aus ist (0.20: Zuordnung spätestens beim
     * Fertigmelden). Ohne Gruppe bei aktivem Korb (0.19 §2) ist er ein gewöhnlicher Schritt mit forward.
     */
    private function viaGroup(string $jobId, OpusJobStepEntity $step): bool
    {
        if ($step->getStation()?->getCode() !== StationCode::SHIPPING) {
            return false;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(j.order_id)) AS order_id, g.status FROM ld_opus_job j LEFT JOIN ld_opus_shipment_group g ON g.id = j.shipment_group_id WHERE j.id = :id',
            ['id' => Uuid::fromHexToBytes($jobId)],
        );
        if ($row === false) {
            return false;
        }
        if ($row['status'] !== null) {
            return $row['status'] !== ShipmentGroupReader::DONE;
        }

        return $this->outbox !== null && !$this->outbox->activeForOrder($row['order_id']);
    }

    /** 0.12: Verpackungs-Schritt eines Jobs in einer offenen Sendungsgruppe */
    private function inOpenGroup(string $jobId, OpusJobStepEntity $step): bool
    {
        return $step->getStation()?->getCode() === StationCode::SHIPPING && $this->connection->fetchOne(
            'SELECT 1 FROM ld_opus_job j JOIN ld_opus_shipment_group g ON g.id = j.shipment_group_id WHERE j.id = :id AND g.status <> :done',
            ['id' => Uuid::fromHexToBytes($jobId), 'done' => ShipmentGroupReader::DONE],
        ) !== false;
    }

    private static function viaGroupText(bool $german): string
    {
        return $german ? '„Versand fertig“ gibt es je Sendung in der Versand-Ansicht von Opus.' : '“Shipping done” is per shipment in Opus’ shipping view.';
    }

    /**
     * @return list<string|array<string, mixed>>
     */
    private static function actions(OpusJobStepEntity $step, string $section, bool $skippable, bool $viaGroup): array
    {
        $actions = [];
        if ($step->getStatus() !== StepStatus::BLOCKED && $step->getStationId() !== null && !$viaGroup) {
            $actions[] = 'forward';
        }
        $actions[] = 'back';
        $actions[] = 'move';
        if ($skippable) {
            $actions[] = 'skip';
        }
        $actions[] = ['key' => self::OPEN_ACTION, 'label' => ['de-DE' => 'In Opus öffnen', 'en-GB' => 'Open in Opus'], 'icon' => 'regular-external-link',
            'handler' => self::OPEN_HANDLER, 'primary' => $section === 'shipping' && $step->getStation()?->getCode() === StationCode::SHIPPING];

        return $actions;
    }

    private static function message(OpusException $e, bool $german): string
    {
        if ($e->getErrorCode() === OpusException::SHIPPING_VIA_GROUP) {
            return self::viaGroupText($german);
        }
        if ($e->getErrorCode() === OpusException::CHECKLIST_INCOMPLETE) {
            return $german ? 'Dieser Schritt hat eine Prüfliste: bitte in Opus abhaken und quittieren („In Opus öffnen“).' : 'This step has a checklist: please tick and confirm it in Opus.';
        }

        return $e->getMessage();
    }

    private static function holdText(?string $reason): string
    {
        $reason = self::text($reason);

        return mb_substr('In Ordo angehalten' . ($reason !== null ? ': ' . $reason : ''), 0, 1000);
    }

    private static function actor(): Actor
    {
        return new Actor(LogActor::INTEGRATION, self::ACTOR_NAME);
    }

    private function german(Context $context): bool
    {
        try {
            return $this->actorResolver->resolve($context)->german;
        } catch (\Throwable) {
            return true;
        }
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
