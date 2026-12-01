<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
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
    private const WORKER = 'ld_opus.worker';
    private const PLANNER = 'ld_opus.planner';
    /** Aktionen je Recht (Vertrag 0.3): am Schritt und, für addStep/ticket, am Job */
    private const WORKER_ACTIONS = ['start', 'finish', 'block', 'unblock', 'ticket'];
    private const PLANNER_ACTIONS = ['skip', 'move', 'addStep'];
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
        defaults: ['_acl' => ['ld_opus.viewer']],
        methods: ['GET'],
    )]
    public function stations(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->stationReader->withCounts($context, $request->query->getBoolean('inactive')));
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

        return new JsonResponse($this->stepService->start($stepId, $expected, $context));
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

        return new JsonResponse($this->stepService->finish($stepId, $expected, $note, $context));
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

    private function allowed(string $privilege, Context $context): bool
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && $source->isAllowed($privilege);
    }

    /**
     * Aktionen, die der Benutzer nach seinen Rechten nicht ausführen darf (Vertrag 0.1/0.3).
     *
     * @return list<string>
     */
    private function forbiddenActions(Context $context): array
    {
        $forbidden = [];
        if (!$this->allowed(self::WORKER, $context)) {
            $forbidden = array_merge($forbidden, self::WORKER_ACTIONS);
        }
        if (!$this->allowed(self::PLANNER, $context)) {
            $forbidden = array_merge($forbidden, self::PLANNER_ACTIONS);
        }

        return $forbidden;
    }

    /**
     * @param array<string, mixed> $item queueItem, step oder job (allowedActions am Job seit 0.3)
     *
     * @return array<string, mixed>
     */
    private function filterActions(array $item, Context $context): array
    {
        $forbidden = $this->forbiddenActions($context);
        if ($forbidden === [] || !isset($item['allowedActions']) || !\is_array($item['allowedActions'])) {
            return $item;
        }
        $item['allowedActions'] = array_values(array_diff($item['allowedActions'], $forbidden));

        return $item;
    }

    /**
     * @param array<string, mixed> $job
     *
     * @return array<string, mixed>
     */
    private function filterJob(array $job, Context $context): array
    {
        if (isset($job['steps']) && \is_array($job['steps'])) {
            $job['steps'] = array_map(fn (array $step): array => $this->filterActions($step, $context), $job['steps']);
        }

        return $this->filterActions($job, $context);
    }
}
