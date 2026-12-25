<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API von Opus (docs/contract/admin-api.yaml, 0.1.1) für den Arbeitsplatz und später die Android-App.
 *
 * Der Controller prüft nur Rechte und Eingaben; Daten, Statuswechsel, Protokoll und Ereignisse liefert die Produktion
 * (Lesedienste in Vertragsform, Fehler als OpusException mit den Codes OPUS__*). Shopware gibt OpusException
 * unverändert als {"errors": [...]} aus.
 *
 * Rechte: ld_opus.viewer lesen, ld_opus.worker Schritte starten/fertig melden (ab 0.3 auch Problem melden/freigeben,
 * Laufzettel), ld_opus.planner Schritte überspringen/verschieben/hinzufügen (0.3). Die Produktion berechnet
 * allowedActions ohne Rechte; der Controller entfernt, was der Benutzer nicht darf – am Schritt und am Job.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusAdminController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';
    private const WORKER = AllowedActionsFilter::WORKER;
    private const MAX_NOTE = 1000;
    private const MAX_TERM = 100;

    public function __construct(
        private readonly StationReader $stationReader,
        private readonly JobReader $jobReader,
        private readonly StepService $stepService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    #[Route(
        path: self::PREFIX . '/stations',
        name: 'api.action.ld-opus.stations',
        methods: ['GET'],
    )]
    public function stations(Request $request, Context $context): JsonResponse
    {
        // mit inactive=1 die Liste der Einrichtung (alle Maschinen für ld_opus.setup_view), sonst die Leiste (ld_opus.viewer)
        $setup = $request->query->getBoolean('inactive');
        $setup ? SetupReadAccess::assertRead($context) : SetupReadAccess::assertViewer($context);

        return new JsonResponse($this->stationReader->withCounts($context, $setup, $setup && SetupReadAccess::has($context, SetupReadAccess::VIEW)));
    }

    /**
     * 0.8.1: Ziele für das Umleiten – alle aktiven Stationen ohne Zähler, unabhängig von der Zuordnung.
     * Recht worker oder planner (planner setzt worker voraus).
     */
    #[Route(
        path: self::PREFIX . '/stations/targets',
        name: 'api.action.ld-opus.stations.targets',
        defaults: ['_acl' => ['ld_opus.worker']],
        methods: ['GET'],
    )]
    public function stationTargets(Context $context): JsonResponse
    {
        return new JsonResponse($this->stationReader->rerouteTargets($context));
    }

    #[Route(
        path: self::PREFIX . '/station/{stationId}/queue',
        name: 'api.action.ld-opus.station.queue',
        defaults: ['_acl' => ['ld_opus.viewer']],
        methods: ['POST'],
    )]
    public function queue(string $stationId, Request $request, Context $context): JsonResponse
    {
        if (!Uuid::isValid($stationId)) {
            throw OpusException::stationNotFound($stationId, $this->german($context));
        }

        $queue = $this->jobReader->queue(strtolower($stationId), $this->queueRequest($request), $context);
        foreach (['waiting', 'inProgress', 'blocked', 'done'] as $column) {
            $queue[$column] = array_map(fn (array $item): array => $this->filterActions($item, $context), $queue[$column] ?? []);
        }

        return new JsonResponse($queue);
    }

    /** Vor job/{jobId} registriert (Priorität), damit „search“ nicht als ID gelesen wird. */
    #[Route(
        path: self::PREFIX . '/job/search',
        name: 'api.action.ld-opus.job.search',
        defaults: ['_acl' => ['ld_opus.viewer']],
        methods: ['GET'],
        priority: 10,
    )]
    public function search(Request $request, Context $context): JsonResponse
    {
        $term = $request->query->get('term');
        $term = \is_string($term) ? mb_substr(trim($term), 0, self::MAX_TERM) : '';

        return new JsonResponse($this->jobReader->search($term, $context));
    }

    #[Route(
        path: self::PREFIX . '/job/{jobId}',
        name: 'api.action.ld-opus.job',
        defaults: ['_acl' => ['ld_opus.viewer']],
        methods: ['GET'],
    )]
    public function job(string $jobId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($jobId)) {
            throw OpusException::jobNotFound($jobId, $this->german($context));
        }

        return new JsonResponse($this->filterJob($this->jobReader->job(strtolower($jobId), $context), $context));
    }

    /** 0.18: Akte zum Schritt (Opus-Dialog „Problem melden“ aus Ordos Seitenleiste, Schlüssel opus:step:<stepId>) */
    #[Route(
        path: self::PREFIX . '/step/{stepId}',
        name: 'api.action.ld-opus.step.job',
        defaults: ['_acl' => ['ld_opus.viewer']],
        methods: ['GET'],
    )]
    public function stepJob(string $stepId, Context $context): JsonResponse
    {
        $jobId = $this->jobReader->jobIdOfStep(strtolower($stepId));
        if ($jobId === null) {
            throw OpusException::stepNotFound($stepId, $this->german($context));
        }

        return new JsonResponse($this->filterJob($this->jobReader->job($jobId, $context), $context));
    }

    /** 0.16 (o26-3): ältere Protokolleinträge der Akte („Mehr laden“) */
    #[Route(
        path: self::PREFIX . '/job/{jobId}/log',
        name: 'api.action.ld-opus.job.log',
        defaults: ['_acl' => ['ld_opus.viewer']],
        methods: ['GET'],
    )]
    public function log(string $jobId, Request $request, Context $context): JsonResponse
    {
        $jobId = strtolower($jobId);
        if (!Uuid::isValid($jobId) || !$this->jobReader->exists($jobId)) {
            throw OpusException::jobNotFound($jobId, $this->german($context));
        }
        $cursor = $request->query->get('cursor');
        $limit = $request->query->get('limit');
        if ($limit !== null && (!is_numeric($limit) || (int) $limit < 1 || (int) $limit > JobReader::LOG_PAGE_MAX)) {
            throw RoutingException::invalidRequestParameter('limit');
        }

        return new JsonResponse($this->jobReader->logPage(
            $jobId,
            \is_string($cursor) && $cursor !== '' ? $cursor : null,
            $limit !== null ? (int) $limit : JobReader::LOG_PAGE,
        ));
    }

    #[Route(
        path: self::PREFIX . '/step/{stepId}/start',
        name: 'api.action.ld-opus.step.start',
        defaults: ['_acl' => [self::WORKER]],
        methods: ['POST'],
    )]
    public function start(string $stepId, Request $request, Context $context): JsonResponse
    {
        $stepId = $this->stepId($stepId, $context);
        $expected = $this->expectedStatus($request, ['waiting']);

        return new JsonResponse($this->stepService->start($stepId, $expected, $context, $this->expectedConfiguration($request)));
    }

    #[Route(
        path: self::PREFIX . '/step/{stepId}/finish',
        name: 'api.action.ld-opus.step.finish',
        defaults: ['_acl' => [self::WORKER]],
        methods: ['POST'],
    )]
    public function finish(string $stepId, Request $request, Context $context): JsonResponse
    {
        $stepId = $this->stepId($stepId, $context);
        $expected = $this->expectedStatus($request, ['waiting', 'in_progress']);

        $note = $request->request->all()['note'] ?? null;
        if ($note !== null && (!\is_string($note) || mb_strlen($note) > self::MAX_NOTE)) {
            throw RoutingException::invalidRequestParameter('note');
        }

        // 0.11: abgehakte Punkte der Prüfliste [{key, ok}] (Prüfung im Dienst; ohne Prüfliste ignoriert)
        $checklist = $request->request->all()['checklist'] ?? null;
        if ($checklist !== null && (!\is_array($checklist) || !array_is_list($checklist) || \count($checklist) > 1100)) {
            throw RoutingException::invalidRequestParameter('checklist');
        }

        return new JsonResponse($this->stepService->finish($stepId, $expected, $note, $context, $checklist, $this->expectedConfiguration($request)));
    }

    // ---------------------------------------------------------------------------------------------------------------

    /**
     * queueRequest (admin-queue.schema.json): nur bekannte Felder mit passendem Typ weitergeben.
     *
     * @return array<string, mixed>
     */
    private function queueRequest(Request $request): array
    {
        $body = $request->getContent() === '' ? [] : $request->request->all();
        $clean = [];
        if (\is_string($body['term'] ?? null) && trim($body['term']) !== '') {
            $clean['term'] = mb_substr(trim($body['term']), 0, self::MAX_TERM);
        }
        if (\is_array($body['materials'] ?? null)) {
            $clean['materials'] = array_values(array_filter($body['materials'], 'is_string'));
        }
        if (\is_string($body['doneSince'] ?? null) && $body['doneSince'] !== '') {
            $clean['doneSince'] = $body['doneSince'];
        }
        if (isset($body['limit']) && (\is_int($body['limit']) || ctype_digit((string) $body['limit']))) {
            $clean['limit'] = (int) $body['limit'];
        }

        return $clean;
    }

    /** 0.32: Kennwert der Karte (queueItem.configurationVersion), freiwillig */
    private function expectedConfiguration(Request $request): ?string
    {
        $value = $request->request->all()['expectedConfiguration'] ?? null;
        if ($value !== null && (!\is_string($value) || preg_match('/^[0-9a-f]{16}$/', $value) !== 1)) {
            throw RoutingException::invalidRequestParameter('expectedConfiguration');
        }

        return $value;
    }

    /**
     * @param list<string> $allowed
     */
    private function expectedStatus(Request $request, array $allowed): string
    {
        $expected = $request->request->all()['expectedStatus'] ?? null;
        if (!\is_string($expected) || !\in_array($expected, $allowed, true)) {
            throw RoutingException::invalidRequestParameter('expectedStatus');
        }

        return $expected;
    }

    private function stepId(string $stepId, Context $context): string
    {
        if (!Uuid::isValid($stepId)) {
            throw OpusException::stepNotFound($stepId, $this->german($context));
        }

        return strtolower($stepId);
    }

    private function german(Context $context): bool
    {
        return $this->actorResolver->resolve($context)->german;
    }

    /**
     * @param array<string, mixed> $item queueItem
     *
     * @return array<string, mixed>
     */
    private function filterActions(array $item, Context $context): array
    {
        return AllowedActionsFilter::item($item, $context);
    }

    /**
     * @param array<string, mixed> $job
     *
     * @return array<string, mixed>
     */
    private function filterJob(array $job, Context $context): array
    {
        return AllowedActionsFilter::job($job, $context);
    }
}
