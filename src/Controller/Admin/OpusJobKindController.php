<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\JobKindService;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\ReplacementService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.14 (docs/contract/admin-api.yaml, README 0.14): Einstellung „Job-Arten“ und „Ersatz produzieren“.
 *
 * Der Controller prüft Rechte und die Form des Bodys (JSON-Objekt, IDs). Fachliche Prüfung, Speichern, Protokoll und
 * Fehler mit den Codes OPUS__* (VALIDATION_FAILED, JOB_KIND_NOT_FOUND, JOB_KIND_IN_USE, JOB_NOT_FOUND,
 * REPLACEMENT_NOT_ALLOWED, JOB_CHANGED) liefern JobKindService und ReplacementService des Kerns; Shopware gibt
 * OpusException unverändert als {"errors": [...]} aus.
 *
 * Rechte: ld_opus.viewer lesen, ld_opus.admin Job-Arten pflegen, ld_opus.planner „Ersatz produzieren“.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusJobKindController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(
        private readonly JobKindService $jobKindService,
        private readonly ReplacementService $replacementService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    // ---------------------------------------------------------------- Job-Arten

    #[Route(path: self::PREFIX . '/job-kinds', name: 'api.action.ld-opus.job-kinds', defaults: ['_acl' => ['ld_opus.viewer']], methods: ['GET'])]
    public function list(Context $context): JsonResponse
    {
        return new JsonResponse($this->jobKindService->list($context));
    }

    #[Route(path: self::PREFIX . '/job-kind', name: 'api.action.ld-opus.job-kind.create', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function create(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobKindService->create($this->body($request), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/job-kind/{code}', name: 'api.action.ld-opus.job-kind.update', defaults: ['_acl' => ['ld_opus.admin']], methods: ['PATCH'])]
    public function update(string $code, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobKindService->update($code, $this->body($request), $context));
    }

    #[Route(path: self::PREFIX . '/job-kind/{code}', name: 'api.action.ld-opus.job-kind.delete', defaults: ['_acl' => ['ld_opus.admin']], methods: ['DELETE'])]
    public function delete(string $code, Context $context): Response
    {
        $this->jobKindService->delete($code, $context);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    // ---------------------------------------------------------------- Ersatz produzieren

    #[Route(path: self::PREFIX . '/job/{jobId}/replacement', name: 'api.action.ld-opus.job.replacement', defaults: ['_acl' => ['ld_opus.planner']], methods: ['POST'])]
    public function replacement(string $jobId, Request $request, Context $context): JsonResponse
    {
        if (!Uuid::isValid($jobId)) {
            throw OpusException::jobNotFound($jobId, $this->german($context));
        }
        $job = $this->replacementService->manual(strtolower($jobId), $this->body($request), $context);

        return new JsonResponse(AllowedActionsFilter::job($job, $context), Response::HTTP_CREATED);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        if ($request->getContent() === '') {
            return [];
        }
        $body = $request->request->all();
        if (array_is_list($body) && $body !== []) {
            throw RoutingException::invalidRequestParameter('body');
        }

        return $body;
    }

    private function german(Context $context): bool
    {
        return $this->actorResolver->resolve($context)->german;
    }
}
