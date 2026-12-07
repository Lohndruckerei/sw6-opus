<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\ShipmentActionService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.12 (README „Sammelversand“, admin-shipping.schema.json): Versand-Ansicht einer Bestellung und Aktionen je
 * Sendungsgruppe. Rechte: ansehen ld_opus.viewer; verschieben ld_opus.worker an der Schnittstelle (0.16, o26-4; Planer haben
 * es über die Abhängigkeit), Zuordnung zur Sammelstation bzw. Planer prüft der Dienst; trotzdem freigeben ld_opus.planner; Versand fertig und Abholbereit ld_opus.worker an „Versand“.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusShippingController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(private readonly ShipmentActionService $shipmentActionService)
    {
    }

    #[Route(path: self::PREFIX . '/shipping/order/{orderId}', name: 'api.action.ld-opus.shipping.order', defaults: ['_acl' => ['ld_opus.viewer']], methods: ['GET'])]
    public function view(string $orderId, Context $context): JsonResponse
    {
        return new JsonResponse($this->shipmentActionService->view($orderId, $context));
    }

    #[Route(path: self::PREFIX . '/shipment-group/{groupId}/move', name: 'api.action.ld-opus.shipment-group.move', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function move(string $groupId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->shipmentActionService->move($groupId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/shipment-group/{groupId}/release', name: 'api.action.ld-opus.shipment-group.release', defaults: ['_acl' => ['ld_opus.planner']], methods: ['POST'])]
    public function release(string $groupId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->shipmentActionService->release($groupId, $request->request->all(), $context));
    }

    /** 0.13: „Verpacken beginnen“ */
    #[Route(path: self::PREFIX . '/shipment-group/{groupId}/start', name: 'api.action.ld-opus.shipment-group.start', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function start(string $groupId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->shipmentActionService->start($groupId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/shipment-group/{groupId}/finish', name: 'api.action.ld-opus.shipment-group.finish', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function finish(string $groupId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->shipmentActionService->finish($groupId, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/shipment-group/{groupId}/pickup-ready', name: 'api.action.ld-opus.shipment-group.pickup-ready', defaults: ['_acl' => ['ld_opus.worker']], methods: ['POST'])]
    public function pickupReady(string $groupId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->shipmentActionService->pickupReady($groupId, $request->request->all(), $context));
    }
}
