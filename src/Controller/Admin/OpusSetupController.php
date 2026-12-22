<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Routing\RoutingConditionCatalog;
use Lohndruckerei\Opus\Routing\RoutingRuleService;
use Lohndruckerei\Opus\Routing\RoutingSimulator;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\ChangeLog;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationReader;
use Lohndruckerei\Opus\Service\StationService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.2 der Einrichtung (docs/contract/admin-api.yaml): Stationen pflegen, Routing-Regeln, Bedingungstypen,
 * Simulator, Änderungsprotokoll.
 *
 * Der Controller prüft Rechte und die Form des Bodys (JSON-Objekt, IDs). Fachliche Prüfung, Speichern, Protokoll und
 * Fehler mit den Codes OPUS__* liefern die Dienste der Produktion (StationService, RoutingRuleService, …); Shopware
 * gibt OpusException unverändert als {"errors": [...]} aus.
 *
 * Rechte: ld_opus.setup_view oder ld_opus.viewer lesen und simulieren, ld_opus.admin anlegen, ändern, sortieren, löschen.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusSetupController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(
        private readonly StationService $stationService,
        private readonly StationReader $stationReader,
        private readonly RoutingRuleService $ruleService,
        private readonly RoutingConditionCatalog $conditionCatalog,
        private readonly RoutingSimulator $simulator,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    // ---------------------------------------------------------------- Stationen

    #[Route(path: self::PREFIX . '/station', name: 'api.action.ld-opus.station.create', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function stationCreate(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->stationService->create($this->body($request), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/station/{stationId}', name: 'api.action.ld-opus.station.update', defaults: ['_acl' => ['ld_opus.admin']], methods: ['PATCH'])]
    public function stationUpdate(string $stationId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->stationService->update($this->stationId($stationId, $context), $this->body($request), $context));
    }

    #[Route(path: self::PREFIX . '/station/{stationId}', name: 'api.action.ld-opus.station.delete', defaults: ['_acl' => ['ld_opus.admin']], methods: ['DELETE'])]
    public function stationDelete(string $stationId, Context $context): Response
    {
        $this->stationService->delete($this->stationId($stationId, $context), $context);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/log', name: 'api.action.ld-opus.station.log', methods: ['GET'])]
    public function stationLog(string $stationId, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        $stationId = $this->stationId($stationId, $context);
        if ($this->stationReader->station($stationId, $context) === null) {
            throw OpusException::stationNotFound($stationId, $this->german($context));
        }

        return new JsonResponse($this->changeLog->entries(ChangeLog::STATION, $stationId));
    }

    #[Route(path: self::PREFIX . '/stations/order', name: 'api.action.ld-opus.stations.order', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function stationOrder(Request $request, Context $context): JsonResponse
    {
        $ids = $this->body($request)['stationIds'] ?? null;
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn ($id): bool => !\is_string($id)) !== []) {
            throw RoutingException::invalidRequestParameter('stationIds');
        }

        return new JsonResponse($this->stationService->order(array_map('strtolower', $ids), $context));
    }

    // ---------------------------------------------------------------- Routing-Regeln

    #[Route(path: self::PREFIX . '/routing-rules', name: 'api.action.ld-opus.routing-rules', methods: ['GET'])]
    public function rules(Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->ruleService->list($context));
    }

    #[Route(path: self::PREFIX . '/routing-rule', name: 'api.action.ld-opus.routing-rule.create', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function ruleCreate(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->ruleService->create($this->body($request), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/routing-rule/{ruleId}', name: 'api.action.ld-opus.routing-rule', methods: ['GET'])]
    public function rule(string $ruleId, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->ruleService->get($this->ruleId($ruleId, $context), $context));
    }

    #[Route(path: self::PREFIX . '/routing-rule/{ruleId}', name: 'api.action.ld-opus.routing-rule.update', defaults: ['_acl' => ['ld_opus.admin']], methods: ['PATCH'])]
    public function ruleUpdate(string $ruleId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->ruleService->update($this->ruleId($ruleId, $context), $this->body($request), $context));
    }

    #[Route(path: self::PREFIX . '/routing-rule/{ruleId}', name: 'api.action.ld-opus.routing-rule.delete', defaults: ['_acl' => ['ld_opus.admin']], methods: ['DELETE'])]
    public function ruleDelete(string $ruleId, Context $context): Response
    {
        $this->ruleService->delete($this->ruleId($ruleId, $context), $context);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Auch nach dem Löschen der Regel lesbar; unbekannte ID → leere Liste (Vertrag). */
    #[Route(path: self::PREFIX . '/routing-rule/{ruleId}/log', name: 'api.action.ld-opus.routing-rule.log', methods: ['GET'])]
    public function ruleLog(string $ruleId, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->changeLog->entries(ChangeLog::ROUTING_RULE, $this->ruleId($ruleId, $context)));
    }

    #[Route(path: self::PREFIX . '/routing/conditions', name: 'api.action.ld-opus.routing.conditions', methods: ['GET'])]
    public function conditions(Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->conditionCatalog->conditions($context));
    }

    #[Route(path: self::PREFIX . '/routing/simulate', name: 'api.action.ld-opus.routing.simulate', methods: ['POST'])]
    public function simulate(Request $request, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        $body = $this->body($request);
        if (isset($body['jobId']) && (!\is_string($body['jobId']) || !Uuid::isValid($body['jobId']))) {
            throw OpusException::jobNotFound((string) (\is_scalar($body['jobId']) ? $body['jobId'] : ''), $this->german($context));
        }

        // Konfiguration eines Arbeitsauftrags nur, wer Arbeitsaufträge sehen darf
        if (isset($body['jobId'])) {
            SetupReadAccess::assertViewer($context);
        }

        return new JsonResponse($this->simulator->simulate($body, $context));
    }

    // ---------------------------------------------------------------------------------------------------------------

    /**
     * JSON-Objekt aus dem Body; alles andere (Liste, Zahl, kaputtes JSON) ist ein Programmierfehler → 400.
     *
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

    private function stationId(string $stationId, Context $context): string
    {
        if (!Uuid::isValid($stationId)) {
            throw OpusException::stationNotFound($stationId, $this->german($context));
        }

        return strtolower($stationId);
    }

    private function ruleId(string $ruleId, Context $context): string
    {
        if (!Uuid::isValid($ruleId)) {
            throw OpusException::ruleNotFound($ruleId, $this->german($context));
        }

        return strtolower($ruleId);
    }

    private function german(Context $context): bool
    {
        return $this->actorResolver->resolve($context)->german;
    }
}
