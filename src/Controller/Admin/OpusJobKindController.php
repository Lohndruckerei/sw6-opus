<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\JobKindService;
use Lohndruckerei\Opus\Service\ReplacementService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.14 (docs/contract/admin-api.yaml): Einstellung „Job-Arten“ und „Ersatz produzieren“.
 *
 * Rechte: ld_opus.setup_view oder ld_opus.viewer lesen, ld_opus.admin Job-Arten pflegen, ld_opus.planner Ersatz produzieren.
 * Fachliche Prüfung, Protokoll und Fehler (OPUS__*) liefern JobKindService und ReplacementService.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusJobKindController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(
        private readonly JobKindService $jobKinds,
        private readonly ReplacementService $replacements,
    ) {
    }

    #[Route(path: self::PREFIX . '/job-kinds', name: 'api.action.ld-opus.job-kinds', methods: ['GET'])]
    public function list(Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->jobKinds->list($context));
    }

    #[Route(path: self::PREFIX . '/job-kind', name: 'api.action.ld-opus.job-kind.create', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function create(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobKinds->create($this->body($request), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/job-kind/{code}', name: 'api.action.ld-opus.job-kind.update', defaults: ['_acl' => ['ld_opus.admin']], methods: ['PATCH'])]
    public function update(string $code, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->jobKinds->update($code, $this->body($request), $context));
    }

    #[Route(path: self::PREFIX . '/job-kind/{code}', name: 'api.action.ld-opus.job-kind.delete', defaults: ['_acl' => ['ld_opus.admin']], methods: ['DELETE'])]
    public function delete(string $code, Context $context): Response
    {
        $this->jobKinds->delete($code, $context);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/replacement', name: 'api.action.ld-opus.job.replacement', defaults: ['_acl' => ['ld_opus.planner']], methods: ['POST'])]
    public function replacement(string $jobId, Request $request, Context $context): JsonResponse
    {
        $job = $this->replacements->manual($jobId, $this->body($request), $context);

        return new JsonResponse(AllowedActionsFilter::job($job, $context), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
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
}
