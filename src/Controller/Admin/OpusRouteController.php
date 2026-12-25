<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\Route\RelocateService;
use Lohndruckerei\Opus\Service\Route\ReplacementMoveService;
use Lohndruckerei\Opus\Service\Route\RouteService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.31 (docs/contract/admin-api.yaml): Produktionsweg lesen, Vorschau, speichern; mehrere Arbeitsgänge verlegen.
 *
 * 0.31.2: „Verschieben“ für Ersatz-Aufträge (ld_opus.worker, eigene Station).
 *
 * Die übrigen Routen verlangen nur ld_opus.viewer; ob jemand ändern darf, entscheidet der Kern nach Recht und Stufe der Station
 * (RouteAccess, README 0.31 §3) und antwortet sonst mit 403.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusRouteController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';
    private const ACL = ['_acl' => ['ld_opus.viewer']];
    private const WORKER = ['_acl' => ['ld_opus.worker']];

    public function __construct(
        private readonly RouteService $routeService,
        private readonly RelocateService $relocateService,
        private readonly ReplacementMoveService $replacementMoveService,
    ) {
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/route', name: 'api.action.ld-opus.job.route', defaults: self::ACL, methods: ['GET'])]
    public function route(string $jobId, Context $context): JsonResponse
    {
        return new JsonResponse($this->routeService->read($jobId, $context));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/route', name: 'api.action.ld-opus.job.route.save', defaults: self::ACL, methods: ['PUT'])]
    public function save(string $jobId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->routeService->save($jobId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/route/preview', name: 'api.action.ld-opus.job.route.preview', defaults: self::ACL, methods: ['POST'])]
    public function preview(string $jobId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->routeService->preview($jobId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/relocate-preview', name: 'api.action.ld-opus.station.relocate-preview', defaults: self::ACL, methods: ['GET'])]
    public function relocatePreview(string $stationId, Context $context): JsonResponse
    {
        return new JsonResponse($this->relocateService->preview($stationId, $context));
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/relocate', name: 'api.action.ld-opus.station.relocate', defaults: self::ACL, methods: ['POST'])]
    public function relocate(string $stationId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->relocateService->relocate($stationId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/move-targets', name: 'api.action.ld-opus.job.move-targets', defaults: self::WORKER, methods: ['GET'])]
    public function moveTargets(string $jobId, Context $context): JsonResponse
    {
        return new JsonResponse($this->replacementMoveService->targets($jobId, $context));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/move', name: 'api.action.ld-opus.job.move', defaults: self::WORKER, methods: ['POST'])]
    public function move(string $jobId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->replacementMoveService->move($jobId, $request->request->all(), $context));
    }

    /** 0.33: „Zurückgeben“, das Ziel wählt der Server */
    #[Route(path: self::PREFIX . '/job/{jobId}/return', name: 'api.action.ld-opus.job.return', defaults: self::WORKER, methods: ['POST'])]
    public function giveBack(string $jobId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->replacementMoveService->giveBack($jobId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/move/{moveId}/undo', name: 'api.action.ld-opus.job.move.undo', defaults: self::WORKER, methods: ['POST'])]
    public function undoMove(string $jobId, string $moveId, Context $context): JsonResponse
    {
        $this->replacementMoveService->undo($jobId, $moveId, $context);

        return new JsonResponse(['undone' => true]);
    }
}
