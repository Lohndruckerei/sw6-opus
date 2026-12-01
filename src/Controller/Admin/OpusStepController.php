<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Document\JobTicketService;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StepService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.3 (docs/contract/admin-api.yaml): Problem melden und freigeben, Schritte von Hand (überspringen,
 * hinzufügen, verschieben), Laufzettel.
 *
 * Der Controller prüft Rechte und die Form des Bodys; Regeln (ready, feste Schritte, revision, Datentausch), Protokoll,
 * Ereignisse und die Fehler OPUS__* liefern StepService und JobTicketService der Produktion. Die Antworten (Akte)
 * filtert OpusAdminController nicht nach Rechten – die Aktionen hier setzen worker bzw. planner voraus, die Akte danach
 * holt die Oberfläche über GET job/{id}, wenn sie sie nach Rechten gefiltert braucht.
 *
 * Rechte: ld_opus.worker block, unblock, ticket · ld_opus.planner skip, add, move.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusStepController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';
    private const MAX_TEXT = 1000;
    private const REASONS = ['data_error', 'material_missing', 'misprint', 'machine_defect', 'other'];

    public function __construct(
        private readonly StepService $stepService,
        private readonly JobTicketService $jobTicketService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    #[Route(path: self::PREFIX . '/step/{stepId}/block', name: 'api.action.ld-opus.step.block', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function block(string $stepId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();
        $expected = $this->choice($body, 'expectedStatus', ['waiting', 'in_progress']);
        $reason = $this->choice($body, 'reasonCode', self::REASONS);

        return new JsonResponse($this->stepService->block($this->stepId($stepId, $context), $expected, $reason, $this->text($body, 'note'), $context));
    }

    #[Route(path: self::PREFIX . '/step/{stepId}/unblock', name: 'api.action.ld-opus.step.unblock', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function unblock(string $stepId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();
        $expected = $this->choice($body, 'expectedStatus', ['blocked']);

        return new JsonResponse($this->stepService->unblock($this->stepId($stepId, $context), $expected, $this->text($body, 'note'), $context));
    }

    #[Route(path: self::PREFIX . '/step/{stepId}/skip', name: 'api.action.ld-opus.step.skip', defaults: ['_acl' => ['ld_opus.planner']], methods: ['POST'])]
    public function skip(string $stepId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();
        $expected = $this->choice($body, 'expectedStatus', ['waiting']);
        $reason = $this->text($body, 'reason');
        if ($reason === null || trim($reason) === '') {
            throw RoutingException::invalidRequestParameter('reason');
        }

        return new JsonResponse($this->stepService->skip($this->stepId($stepId, $context), $expected, $reason, $context));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/steps', name: 'api.action.ld-opus.job.add-step', defaults: ['_acl' => ['ld_opus.planner']], methods: ['POST'])]
    public function addStep(string $jobId, Request $request, Context $context): JsonResponse
    {
        if (!Uuid::isValid($jobId)) {
            throw OpusException::jobNotFound($jobId, $this->german($context));
        }
        $body = $request->request->all();
        $stationId = $body['stationId'] ?? null;
        if (!\is_string($stationId) || !Uuid::isValid($stationId)) {
            throw RoutingException::invalidRequestParameter('stationId');
        }

        return new JsonResponse($this->stepService->add(
            strtolower($jobId),
            strtolower($stationId),
            $this->int($body, 'position', 1),
            $this->text($body, 'note'),
            $this->int($body, 'expectedRevision', 0),
            $context,
        ));
    }

    #[Route(path: self::PREFIX . '/step/{stepId}/move', name: 'api.action.ld-opus.step.move', defaults: ['_acl' => ['ld_opus.planner']], methods: ['POST'])]
    public function move(string $stepId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();

        return new JsonResponse($this->stepService->move(
            $this->stepId($stepId, $context),
            $this->int($body, 'position', 1),
            $this->int($body, 'expectedRevision', 0),
            $context,
        ));
    }

    #[Route(path: self::PREFIX . '/job/{jobId}/ticket', name: 'api.action.ld-opus.job.ticket', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function ticket(string $jobId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($jobId)) {
            throw OpusException::jobNotFound($jobId, $this->german($context));
        }

        return new JsonResponse($this->jobTicketService->generate(strtolower($jobId), $context), Response::HTTP_CREATED);
    }

    // ---------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $allowed
     */
    private function choice(array $body, string $field, array $allowed): string
    {
        $value = $body[$field] ?? null;
        if (!\is_string($value) || !\in_array($value, $allowed, true)) {
            throw RoutingException::invalidRequestParameter($field);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function text(array $body, string $field): ?string
    {
        $value = $body[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!\is_string($value) || mb_strlen($value) > self::MAX_TEXT) {
            throw RoutingException::invalidRequestParameter($field);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function int(array $body, string $field, int $min): int
    {
        $value = $body[$field] ?? null;
        if (!\is_int($value) || $value < $min) {
            throw RoutingException::invalidRequestParameter($field);
        }

        return $value;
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
}
