<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\Gang\GangService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.21 (README „Sammelformen“, admin-gang.schema.json): Vorschläge an einer Maschine, Sammelform bilden,
 * lesen, erweitern, lösen, auflösen, gemeinsam starten und fertig melden. Rechte: lesen ld_opus.viewer, alles andere
 * ld_opus.worker; die Zuordnung zur Maschine (0.5) prüft der Dienst.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusGangController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(private readonly GangService $gangService)
    {
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/gang-candidates', name: 'api.action.ld-opus.station.gang-candidates', defaults: ['_acl' => ['ld_opus.viewer']], methods: ['GET'])]
    public function candidates(string $stationId, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->candidates(strtolower($stationId), $context));
    }

    #[Route(path: self::PREFIX . '/gang', name: 'api.action.ld-opus.gang.create', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function create(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->create($request->request->all(), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/gang/{gangId}', name: 'api.action.ld-opus.gang', defaults: ['_acl' => ['ld_opus.viewer']], methods: ['GET'])]
    public function read(string $gangId, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->read(strtolower($gangId), $context));
    }

    #[Route(path: self::PREFIX . '/gang/{gangId}/jobs', name: 'api.action.ld-opus.gang.add', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function add(string $gangId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->add(strtolower($gangId), $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/gang/{gangId}/leave', name: 'api.action.ld-opus.gang.leave', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function leave(string $gangId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->leave(strtolower($gangId), $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/gang/{gangId}/dissolve', name: 'api.action.ld-opus.gang.dissolve', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function dissolve(string $gangId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->dissolve(strtolower($gangId), $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/gang/{gangId}/start', name: 'api.action.ld-opus.gang.start', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function start(string $gangId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->start(strtolower($gangId), $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/gang/{gangId}/finish', name: 'api.action.ld-opus.gang.finish', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function finish(string $gangId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->gangService->finish(strtolower($gangId), $request->request->all(), $context));
    }
}
