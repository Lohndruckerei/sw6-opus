<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Routing;

use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\JobReader;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\StationReader;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Simulator „Diese Konfiguration durchläuft …“ (Admin-API 0.2: simulateRequest → simulateResponse).
 *
 * - configuration (+ quantity, express) oder jobId (Konfiguration, Menge, Express des Jobs; dazu job und actualRoute)
 * - draftRule: noch nicht gespeicherte Regel; ersetzt die Regel gleicher id bzw. kommt neu dazu (draft: true).
 *   Ungültiger Entwurf → 422 OPUS__VALIDATION_FAILED (Pfade mit draftRule/…)
 * - Ablauf je Regel mit Stationsdaten, reason-Code und info in der Sprache des Benutzers
 * - 0.7: je Schritt Prozess, Maschine (darf null sein), Einstellungen mit Herkunft und Maschinenwahl; bei jobId actualSteps
 */
class RoutingSimulator
{
    public function __construct(
        private readonly RoutingEngine $engine,
        private readonly RoutingRuleValidator $validator,
        private readonly JobReader $jobReader,
        private readonly ActorResolver $actorResolver,
    ) {
    }

    /**
     * @param array<string, mixed> $request simulateRequest
     *
     * @return array<string, mixed> simulateResponse
     */
    public function simulate(array $request, Context $context): array
    {
        $german = $this->actorResolver->resolve($context)->german;
        $job = null;
        $actualRoute = null;
        $actualSteps = null;

        if (isset($request['jobId'])) {
            $entity = \is_string($request['jobId']) ? $this->jobReader->load($request['jobId'], $context) : null;
            if ($entity === null) {
                throw OpusException::jobNotFound((string) $request['jobId'], $german);
            }
            $configuration = $entity->getConfiguration();
            $quantity = max(1, (int) $entity->getQuantity());
            $express = $entity->isExpress();
            $job = $this->jobReader->brief($entity, $context);
            $actualRoute = array_values(array_map(
                fn ($step) => $step->getStation() !== null ? $this->jobReader->stationBrief($step->getStation()) : null,
                \Lohndruckerei\Opus\Service\StepFlow::sorted($entity->getSteps() ?? []),
            ));
            $actualRoute = array_values(array_filter($actualRoute));
            // 0.7: alle Schritte mit Prozess, Maschine (auch ohne) und Einstellungen
            $actualSteps = array_values(array_map(fn ($step) => [
                'process' => $step->getProcess() !== null ? ['id' => $step->getProcess()->getId(), 'label' => $step->getProcess()->label($german)] : null,
                'station' => $step->getStationId() !== null && $step->getStation() !== null ? $this->jobReader->stationBrief($step->getStation()) : null,
                'settings' => $this->jobReader->stepSettings($step->getSettings(), $german),
            ], \Lohndruckerei\Opus\Service\StepFlow::sorted($entity->getSteps() ?? [])));
        } else {
            $configuration = \is_array($request['configuration'] ?? null) ? $request['configuration'] : [];
            $quantity = max(1, (int) ($request['quantity'] ?? 1));
            $express = \is_bool($request['express'] ?? null)
                ? $request['express']
                : JobService::isExpress(['options' => $configuration['options'] ?? [], 'delivery' => $configuration['delivery'] ?? null]);
        }

        $rules = $this->engine->storedRules();
        if (isset($request['draftRule'])) {
            $draft = \is_array($request['draftRule']) ? $request['draftRule'] : [];
            $errors = $this->validator->validateRule(array_diff_key($draft, ['id' => 1]), false, $german, 'draftRule/');
            if (\array_key_exists('id', $draft) && $draft['id'] !== null && (!\is_string($draft['id']) || !Uuid::isValid($draft['id']))) {
                $errors[] = ['path' => 'draftRule/id', 'message' => $german ? 'Ungültige Regel-ID.' : 'Invalid rule ID.'];
            }
            if ($errors !== []) {
                throw OpusException::validationFailed($errors, $german);
            }
            $draftId = \is_string($draft['id'] ?? null) ? strtolower($draft['id']) : null;
            $rules = array_values(array_filter($rules, static fn (array $r) => $draftId === null || $r['id'] !== $draftId));
            if (($draft['active'] ?? true) === true) {
                $rules[] = [
                    'id' => $draftId,
                    'name' => trim($draft['name']),
                    'priority' => (int) ($draft['priority'] ?? 0),
                    'conditions' => $draft['conditions'] ?? null,
                    'actions' => $draft['actions'],
                    'draft' => true,
                ];
            }
            usort($rules, static fn (array $a, array $b) => [-$a['priority'], $a['name']] <=> [-$b['priority'], $b['name']]);
        }

        $result = $this->engine->run(RoutingInput::fromConfiguration($configuration, $quantity, $express), $rules, $german);
        $stations = $result['stations'];
        $processes = $result['processes'];
        $process = static fn (?string $id) => $id !== null && isset($processes[$id]) ? ['id' => $id, 'label' => RoutingEngine::processLabel($processes[$id], $german)] : null;
        $brief = static fn (?string $id) => $id !== null && isset($stations[$id]) ? [
            'id' => $id,
            'name' => (string) $stations[$id]['name'],
            'shortName' => (string) $stations[$id]['short_name'],
            'color' => StationReader::color($stations[$id]['color']),
            'icon' => StationReader::icon($stations[$id]['icon']),
        ] : null;

        return [
            'steps' => array_map(fn (array $s) => [
                'station' => $brief($s['stationId']),
                'process' => $process($s['processId']),
                'settings' => $this->jobReader->stepSettings($s['settings'], $german),
                'machine' => $this->jobReader->machine($s['machine'], $german),
                'origin' => $s['origin'],
                'note' => $s['note'],
            ], $result['steps']),
            'priority' => $result['priority'],
            'express' => $express,
            'rules' => array_map(static fn (array $r) => ['id' => $r['id'], 'name' => $r['name']] + ($r['draft'] ? ['draft' => true] : []), $result['rules']),
            'trace' => array_map(fn (array $t) => [
                'ruleId' => $t['ruleId'],
                'name' => $t['name'],
                'priority' => $t['priority'],
            ] + ($t['draft'] ? ['draft' => true] : []) + [
                'matched' => $t['matched'],
                'actions' => array_map(fn (array $a) => [
                    'type' => $a['type'],
                    'applied' => $a['applied'],
                    'station' => $brief($a['stationId']),
                    'withStation' => $brief($a['withStationId']),
                ] + (\in_array($a['type'], [...RoutingEngine::PROCESS_ACTIONS, 'preferStation', 'excludeStation'], true) ? [
                    'process' => $process($a['processId'] ?? null),
                    'setting' => \is_array($a['setting'] ?? null) ? ($this->jobReader->stepSettings([$a['setting']], $german)[0] ?? null) : null,
                ] : []) + ($a['type'] === 'setSettingFromOrder' ? ['orderValue' => $a['orderValue'] ?? null] : []) + [
                    'reason' => $a['reason'],
                    'info' => $a['info'],
                ], $t['actions']),
            ], $result['trace']),
            'job' => $job,
            'actualRoute' => $actualRoute,
            'actualSteps' => $actualSteps,
        ];
    }
}
