<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Core\Content\Job\CancelReason;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\StepService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Vertrag 0.6 (d): Job abbrechen, wenn eine Position in Ordo nicht mehr intern ist. Hört lose auf Ordos Ereignisse
 * (nur der Name, getValues(); keine Ordo-Klassen, keine Ordo-Tabellen). Ohne Ordo passiert nichts.
 *
 * - ordo.position.target_changed, getValues()['target']: internal false und previousTarget internal → target_changed
 * - ordo.position.state_changed, getValues()['position']: to cancelled → position_cancelled
 *
 * Der Lieferantenname kommt über die supplierId aus dem LieferLotse (Entity ld_supplier), wenn er aktiv ist.
 * Ein Fehler in Opus darf Ordos Ablauf nicht abbrechen: er wird protokolliert (Shopware-Log), mehr nicht.
 */
class OrdoPositionSubscriber implements EventSubscriberInterface
{
    public const TARGET_CHANGED = 'ordo.position.target_changed';
    public const STATE_CHANGED = 'ordo.position.state_changed';
    public const TARGET_INTERNAL = 'internal';
    public const STATE_CANCELLED = 'cancelled';

    public function __construct(
        private readonly StepService $stepService,
        private readonly DefinitionInstanceRegistry $registry,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::TARGET_CHANGED => 'onTargetChanged',
            self::STATE_CHANGED => 'onStateChanged',
        ];
    }

    public function onTargetChanged(object $event): void
    {
        $target = self::values($event, 'target');
        if ($target === null || ($target['internal'] ?? null) !== false || ($target['previousTarget'] ?? null) !== self::TARGET_INTERNAL) {
            return;
        }
        $context = self::context($event);
        $this->run(self::TARGET_CHANGED, $target, function () use ($target, $context): void {
            $supplier = $this->supplierName($target['supplierId'] ?? null, $context) ?? 'anderen Lieferanten';
            $why = self::text($target['reason'] ?? null);
            $reason = 'Umgeleitet an ' . $supplier . ($why !== null && !\in_array($why, ['automatic', 'manual'], true) ? ': ' . $why : '');
            $this->stepService->cancelForLineItem((string) $target['lineItemId'], CancelReason::TARGET_CHANGED, $reason, self::actor(), self::note($target), $context);
        });
    }

    public function onStateChanged(object $event): void
    {
        $position = self::values($event, 'position');
        if ($position === null || ($position['to'] ?? null) !== self::STATE_CANCELLED) {
            return;
        }
        $context = self::context($event);
        $this->run(self::STATE_CHANGED, $position, function () use ($position, $context): void {
            $why = self::text($position['reason'] ?? null);
            $reason = 'Position storniert' . ($why !== null ? ': ' . $why : '');
            $this->stepService->cancelForLineItem((string) $position['lineItemId'], CancelReason::POSITION_CANCELLED, $reason, self::actor(), self::note($position), $context);
        });
    }

    /**
     * @param array<string, mixed> $values
     */
    private function run(string $name, array $values, callable $action): void
    {
        if (!\is_string($values['lineItemId'] ?? null) || !Uuid::isValid($values['lineItemId'])) {
            return;
        }
        try {
            $action();
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Verarbeitung von ' . $name . ' fehlgeschlagen.', ['lineItemId' => $values['lineItemId'], 'exception' => $e]);
        }
    }

    private function supplierName(mixed $supplierId, Context $context): ?string
    {
        if (!\is_string($supplierId) || !Uuid::isValid($supplierId) || !$this->registry->has('ld_supplier')) {
            return null;
        }
        try {
            $supplier = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->registry->getRepository('ld_supplier')->search(new Criteria([$supplierId]), $c)->first());
            $name = $supplier?->get('name');
        } catch (\Throwable) {
            return null;
        }

        return \is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function values(object $event, string $key): ?array
    {
        if (!method_exists($event, 'getValues')) {
            return null;
        }
        $values = $event->getValues();

        return \is_array($values[$key] ?? null) ? $values[$key] : null;
    }

    private static function context(object $event): Context
    {
        return method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
    }

    private static function actor(): Actor
    {
        return new Actor(LogActor::INTEGRATION, 'Ordo');
    }

    /**
     * Wer in Ordo ausgelöst hat (Ordos actor ist ein Text: Benutzername oder system) – nur fürs Protokoll.
     *
     * @param array<string, mixed> $values
     */
    private static function note(array $values): ?string
    {
        $actor = self::text($values['actor'] ?? null);

        return $actor !== null ? 'in Ordo: ' . $actor : null;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
