<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\ChangeLog;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\ProcessService;
use Lohndruckerei\Opus\Service\SettingTypeService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.7 des Stations-Editors (docs/contract/admin-api.yaml): Prozesse und Einstellungsarten pflegen, sortieren,
 * Änderungsprotokoll.
 *
 * Der Controller prüft Rechte und die Form des Bodys (JSON-Objekt, IDs). Fachliche Prüfung (422 mit Pfad), „wird
 * benutzt“ (409), Speichern und Protokoll liefern ProcessService und SettingTypeService des Kerns.
 *
 * Rechte (Vertrag 0.7, entschieden 03.12.2026): ld_opus.setup_view oder ld_opus.viewer lesen, ld_opus.admin anlegen, ändern, sortieren, löschen.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusEditorController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(
        private readonly ProcessService $processService,
        private readonly SettingTypeService $settingTypeService,
        private readonly ChangeLog $changeLog,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    // ---------------------------------------------------------------- Prozesse

    #[Route(path: self::PREFIX . '/processes', name: 'api.action.ld-opus.processes', methods: ['GET'])]
    public function processes(Request $request, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->processService->list($context, $this->inactive($request)));
    }

    #[Route(path: self::PREFIX . '/process', name: 'api.action.ld-opus.process.create', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function processCreate(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->processService->create($this->body($request), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/process/{processId}', name: 'api.action.ld-opus.process.update', defaults: ['_acl' => ['ld_opus.admin']], methods: ['PATCH'])]
    public function processUpdate(string $processId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->processService->update($this->processId($processId, $context), $this->body($request), $context));
    }

    #[Route(path: self::PREFIX . '/process/{processId}', name: 'api.action.ld-opus.process.delete', defaults: ['_acl' => ['ld_opus.admin']], methods: ['DELETE'])]
    public function processDelete(string $processId, Context $context): Response
    {
        $this->processService->delete($this->processId($processId, $context), $context);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: self::PREFIX . '/process/{processId}/log', name: 'api.action.ld-opus.process.log', methods: ['GET'])]
    public function processLog(string $processId, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        $processId = $this->processId($processId, $context);
        if ($this->processService->process($processId, $context) === null) {
            throw OpusException::processNotFound($processId, $this->german($context));
        }

        return new JsonResponse($this->changeLog->entries(ChangeLog::PROCESS, $processId));
    }

    #[Route(path: self::PREFIX . '/processes/order', name: 'api.action.ld-opus.processes.order', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function processOrder(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->processService->order($this->idList($this->body($request), 'processIds'), $context));
    }

    // ---------------------------------------------------------------- Einstellungsarten

    #[Route(path: self::PREFIX . '/setting-types', name: 'api.action.ld-opus.setting-types', methods: ['GET'])]
    public function settingTypes(Request $request, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        return new JsonResponse($this->settingTypeService->list($context, $this->inactive($request)));
    }

    #[Route(path: self::PREFIX . '/setting-type', name: 'api.action.ld-opus.setting-type.create', defaults: ['_acl' => ['ld_opus.admin']], methods: ['POST'])]
    public function settingTypeCreate(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->settingTypeService->create($this->body($request), $context), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/setting-type/{settingTypeId}', name: 'api.action.ld-opus.setting-type.update', defaults: ['_acl' => ['ld_opus.admin']], methods: ['PATCH'])]
    public function settingTypeUpdate(string $settingTypeId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->settingTypeService->update($this->settingTypeId($settingTypeId, $context), $this->body($request), $context));
    }

    #[Route(path: self::PREFIX . '/setting-type/{settingTypeId}', name: 'api.action.ld-opus.setting-type.delete', defaults: ['_acl' => ['ld_opus.admin']], methods: ['DELETE'])]
    public function settingTypeDelete(string $settingTypeId, Context $context): Response
    {
        $this->settingTypeService->delete($this->settingTypeId($settingTypeId, $context), $context);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: self::PREFIX . '/setting-type/{settingTypeId}/log', name: 'api.action.ld-opus.setting-type.log', methods: ['GET'])]
    public function settingTypeLog(string $settingTypeId, Context $context): JsonResponse
    {
        SetupReadAccess::assertRead($context);
        $settingTypeId = $this->settingTypeId($settingTypeId, $context);
        if ($this->settingTypeService->settingType($settingTypeId, $context) === null) {
            throw OpusException::settingTypeNotFound($settingTypeId, $this->german($context));
        }

        return new JsonResponse($this->changeLog->entries(ChangeLog::SETTING_TYPE, $settingTypeId));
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

    /**
     * Liste von Zeichenketten; ob es die IDs gibt und ob alle dabei sind, prüft der Dienst (422).
     *
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function idList(array $body, string $field): array
    {
        $ids = $body[$field] ?? null;
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn ($id): bool => !\is_string($id)) !== []) {
            throw RoutingException::invalidRequestParameter($field);
        }

        return array_map('strtolower', $ids);
    }

    private function inactive(Request $request): bool
    {
        return (string) $request->query->get('inactive', '0') === '1';
    }

    private function processId(string $processId, Context $context): string
    {
        if (!Uuid::isValid($processId)) {
            throw OpusException::processNotFound($processId, $this->german($context));
        }

        return strtolower($processId);
    }

    private function settingTypeId(string $settingTypeId, Context $context): string
    {
        if (!Uuid::isValid($settingTypeId)) {
            throw OpusException::settingTypeNotFound($settingTypeId, $this->german($context));
        }

        return strtolower($settingTypeId);
    }

    private function german(Context $context): bool
    {
        return $this->actorResolver->resolve($context)->german;
    }
}
