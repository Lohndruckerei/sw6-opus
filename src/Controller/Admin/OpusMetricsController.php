<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Controller\Admin;

use Lohndruckerei\Opus\Service\MetricsService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\RoutingException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API 0.4 (docs/contract/admin-api.yaml): Kennzahlen – Durchlaufzeit je Station, Termintreue, Halte, Tageswerte.
 *
 * Nur lesend. Der Controller prüft das Recht und die Form der Daten (YYYY-MM-DD, sonst 400); Zeitraum-Regeln
 * (from nach to, mehr als 366 Tage, nicht existierendes Datum → 422 OPUS__VALIDATION_FAILED) und die Werte liefert
 * MetricsService des Kerns.
 *
 * Recht: ld_opus.metrics (Vertrag 0.5, Entscheidung des Benutzers vom 03.12.2026); setzt ld_opus.viewer voraus.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OpusMetricsController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-opus';

    public function __construct(private readonly MetricsService $metricsService)
    {
    }

    #[Route(path: self::PREFIX . '/metrics', name: 'api.action.ld-opus.metrics', defaults: ['_acl' => ['ld_opus.metrics']], methods: ['GET'])]
    public function metrics(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->metricsService->summary(
            $this->date($request, 'from'),
            $this->date($request, 'to'),
            $context,
        ));
    }

    private function date(Request $request, string $field): ?string
    {
        $value = $request->query->all()[$field] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw RoutingException::invalidRequestParameter($field);
        }

        return $value;
    }
}
