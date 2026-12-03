<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationAssignmentService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.5 (docs/contract/admin-api.yaml): feste Zuordnung Mitarbeiter ↔ Station, gepflegt vom Planer.
 *
 * Der Controller prüft das Recht und die Form des Bodys (JSON-Objekt mit zwei Listen). Fachliches – Benutzer mit
 * Opus-Recht, unbekannte Stationen (422), 409 bei fremder Änderung, Protokoll – liefert StationAssignmentService des
 * Kerns.
 *
 * Recht: ld_opus.planner für alle drei Routen.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusAssignmentController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(
        private readonly StationAssignmentService $assignmentService,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    #[Route(path: self::PREFIX . '/station-assignments', name: 'api.action.ld-opus.station-assignments', defaults: ['_acl' => ['ld_opus.planner']], methods: ['GET'])]
    public function list(Context $context): JsonResponse
    {
        return new JsonResponse($this->assignmentService->list($context));
    }

    #[Route(path: self::PREFIX . '/user/{userId}/stations', name: 'api.action.ld-opus.user.stations', defaults: ['_acl' => ['ld_opus.planner']], methods: ['PUT'])]
    public function set(string $userId, Request $request, Context $context): JsonResponse
    {
        $userId = $this->userId($userId, $context);
        $body = $request->getContent() === '' ? [] : $request->request->all();
        if (array_is_list($body) && $body !== []) {
            throw RoutingException::invalidRequestParameter('body');
        }

        return new JsonResponse($this->assignmentService->set(
            $userId,
            $this->requiredList($body, 'stationIds', $context),
            $this->requiredList($body, 'expectedStationIds', $context),
            $context,
        ));
    }

    #[Route(path: self::PREFIX . '/user/{userId}/stations/log', name: 'api.action.ld-opus.user.stations.log', defaults: ['_acl' => ['ld_opus.planner']], methods: ['GET'])]
    public function log(string $userId, Context $context): JsonResponse
    {
        return new JsonResponse($this->assignmentService->log($this->userId($userId, $context), $context));
    }

    /**
     * Pflichtfeld als Liste; fehlt es oder ist es keine Liste → 422 am Feld (wie die Dienste des Kerns).
     *
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private function requiredList(array $body, string $field, Context $context): array
    {
        $value = $body[$field] ?? null;
        if (!\is_array($value) || !array_is_list($value)) {
            $german = $this->actorResolver->resolve($context)->german;
            throw OpusException::validationFailed([[
                'path' => $field,
                'message' => $german ? 'Liste der Stationen fehlt.' : 'List of stations is missing.',
            ]], $german);
        }

        return $value;
    }

    private function userId(string $userId, Context $context): string
    {
        if (!Uuid::isValid($userId)) {
            throw OpusException::userNotFound($userId, $this->actorResolver->resolve($context)->german);
        }

        return strtolower($userId);
    }
}
