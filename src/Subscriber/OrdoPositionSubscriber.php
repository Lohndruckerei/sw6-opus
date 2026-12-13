<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Core\Content\Job\CancelReason;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Service\Actor;
use Lohndruckerei\Opus\Service\JobService;
use Lohndruckerei\Opus\Service\OrdoPathService;
use Lohndruckerei\Opus\Service\PendingPositions;
use Lohndruckerei\Opus\Service\ShipmentGroupKeeper;
use Lohndruckerei\Opus\Service\StepService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Vertrag 0.6 (d): Job abbrechen, wenn eine Position in Ordo nicht mehr intern ist. Hört lose auf Ordos Ereignisse
 * (nur der Name, getValues(); keine Ordo-Klassen, keine Ordo-Tabellen). Ohne Ordo passiert nichts.
 *
 * - ordo.position.target_changed, getValues()['target']: internal false und previousTarget internal → target_changed
 * - ordo.position.state_changed, getValues()['position']: to cancelled → position_cancelled
 * - ordo.position.state_changed mit to released (Ordo ab main 4641a8e, Benutzer 09.12.): Position ohne Druck → Job anlegen
 *   (JobService::createWithoutPrint, Route nur „Verpackung“). Nur wenn die Position keine Druckdaten braucht (dieselbe
 *   Regel wie Ordo ArtworkGate::requiresArtwork und Proba: keine `ldMensura.configuration`, kein `ldProba.required`) und
 *   Ordos PositionTargetProvider (lose, `on-invalid="null"`) das Ziel intern meldet. Positionen mit Druck legt weiter nur
 *   proba.artwork.released an; gibt es schon einen Job, bleibt es bei ihm (idempotent).
 * - ordo.position.state_changed mit to shipped/delivered (Probedurchlauf 09.12., „Weg b“): außerhalb von Opus versendet →
 *   offenen Job der Position schließen (StepService::closeShippedElsewhere), für alle normalen Jobs, mit und ohne Druck.
 * - 0.17 (R-OD-1 a): Sendungen warten auch auf Druckpositionen ohne Job. Storno und Versand merkt sich Opus je Position
 *   (PendingPositions::close, auch ohne Job); danach und bei jedem target_changed (beide Richtungen) bewertet
 *   ShipmentGroupKeeper::reviewOrder die offenen Sendungen der Bestellung neu und versendet die Ereignisse.
 *
 * - 0.18 (Ordo 1.22, 5.13.6): to on_hold → aktueller Schritt blocked ordo_hold; danach in der Datenprüfung bleibt der Halt,
 *   sonst werden nur die ordo_hold-Schritte frei; released mit afterArtworkRequest → derselbe Job beginnt beim RIP neu
 *   (OrdoPathService). Nie abbrechen.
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
    public const STATE_RELEASED = 'released';
    /** Ordo PositionState::SHIPPED / DELIVERED */
    public const STATES_SHIPPED = ['shipped', 'delivered'];
    public const ACTOR_NAME = 'Ordo';

    public function __construct(
        private readonly StepService $stepService,
        private readonly DefinitionInstanceRegistry $registry,
        private readonly LoggerInterface $logger,
        private readonly ?JobService $jobService = null,
        private readonly ?Connection $connection = null,
        private readonly ?object $positionTargetProvider = null,
        private readonly ?PendingPositions $pending = null,
        private readonly ?ShipmentGroupKeeper $keeper = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly ?OrdoPathService $ordoPath = null,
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
        if ($target === null) {
            return;
        }
        $context = self::context($event);
        // 0.17: neues Ziel – Sendungen der Bestellung neu bewerten (nach dem Abbruch eines Jobs, unten)
        if (($target['internal'] ?? null) !== false || ($target['previousTarget'] ?? null) !== self::TARGET_INTERNAL) {
            $this->run(self::TARGET_CHANGED, $target, fn () => $this->review((string) $target['lineItemId'], null, $context));

            return;
        }
        $this->run(self::TARGET_CHANGED, $target, function () use ($target, $context): void {
            $supplier = $this->supplierName($target['supplierId'] ?? null, $context) ?? 'anderen Lieferanten';
            $why = self::text($target['reason'] ?? null);
            $reason = 'Umgeleitet an ' . $supplier . ($why !== null && !\in_array($why, ['automatic', 'manual'], true) ? ': ' . $why : '');
            $this->stepService->cancelForLineItem((string) $target['lineItemId'], CancelReason::TARGET_CHANGED, $reason, self::actor(), self::note($target), $context);
            $this->review((string) $target['lineItemId'], null, $context);
        });
    }

    public function onStateChanged(object $event): void
    {
        $position = self::values($event, 'position');
        // 0.18: Anhalten und Fortsetzen durch Ordo (vor dem Rest; abgebrochen wird weiter nur bei cancelled)
        if ($position !== null && $this->ordoPath !== null) {
            $context = self::context($event);
            $this->run(self::STATE_CHANGED, $position, function () use ($position, $context): void {
                $lineItemId = (string) $position['lineItemId'];
                if (($position['to'] ?? null) === 'on_hold') {
                    $this->ordoPath->hold($lineItemId, self::text($position['reason'] ?? null), $context);

                    return;
                }
                $this->ordoPath->stateChanged($lineItemId, self::text($position['from'] ?? null), self::text($position['to'] ?? null),
                    self::text($position['reason'] ?? null), self::text($position['afterArtworkRequest'] ?? null), $context);
            });
        }
        if ($position !== null && ($position['to'] ?? null) === self::STATE_RELEASED) {
            $context = self::context($event);
            $this->run(self::STATE_CHANGED, $position, fn () => $this->releasedWithoutPrint($position, $context));

            return;
        }
        if ($position !== null && \in_array($position['to'] ?? null, self::STATES_SHIPPED, true)) {
            $context = self::context($event);
            $this->run(self::STATE_CHANGED, $position, function () use ($position, $context): void {
                $this->stepService->closeShippedElsewhere((string) $position['lineItemId'], 'Außerhalb von Opus versendet', self::actor(), self::note($position), $context);
                $this->review((string) $position['lineItemId'], PendingPositions::CLOSED_SHIPPED, $context);
            });

            return;
        }
        if ($position === null || ($position['to'] ?? null) !== self::STATE_CANCELLED) {
            return;
        }
        $context = self::context($event);
        $this->run(self::STATE_CHANGED, $position, function () use ($position, $context): void {
            $why = self::text($position['reason'] ?? null);
            $reason = 'Position storniert' . ($why !== null ? ': ' . $why : '');
            $this->stepService->cancelForLineItem((string) $position['lineItemId'], CancelReason::POSITION_CANCELLED, $reason, self::actor(), self::note($position), $context);
            $this->review((string) $position['lineItemId'], PendingPositions::CLOSED_CANCELLED, $context);
        });
    }

    /**
     * 0.17: Storno/Versand der Position merken (auch ohne Job) und die offenen Sendungen der Bestellung neu bewerten.
     * Idempotent: die Bewertung richtet sich nur nach dem Stand, das Protokoll nur nach geänderten Listen.
     */
    private function review(string $lineItemId, ?string $closed, Context $context): void
    {
        if ($this->pending === null || $this->keeper === null || !Uuid::isValid($lineItemId)) {
            return;
        }
        $orderId = $closed !== null ? $this->pending->close($lineItemId, $closed) : $this->pending->orderOf($lineItemId);
        if ($orderId === null) {
            return;
        }
        foreach ($this->keeper->reviewOrder($orderId, self::actor(), $context) as $event) {
            $this->eventDispatcher?->dispatch($event, $event->getName());
        }
    }

    /**
     * Freigabe in Ordo: Position ohne Druck mit Ziel intern → Job (Route nur bis zur Versand-Station).
     *
     * @param array<string, mixed> $position
     *
     * @return string|null Job-ID, null wenn die Position nicht passt
     */
    public function releasedWithoutPrint(array $position, Context $context): ?string
    {
        $lineItemId = $position['lineItemId'] ?? null;
        if ($this->jobService === null || $this->connection === null || !\is_string($lineItemId) || !Uuid::isValid($lineItemId)) {
            return null;
        }
        $lineItemId = strtolower($lineItemId);
        $payload = $this->connection->fetchOne(
            'SELECT payload FROM order_line_item WHERE id = :id AND version_id = :version',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        if ($payload === false) {
            return null;
        }
        $payload = \is_string($payload) ? (json_decode($payload, true) ?: []) : [];
        if (self::requiresArtwork(\is_array($payload) ? $payload : []) || !$this->isInternal($lineItemId, $context)) {
            return null;
        }
        $note = self::note($position);

        return $this->jobService->createWithoutPrint(
            $lineItemId,
            $context,
            self::ACTOR_NAME,
            'Freigabe in Ordo: Artikel ohne Druck' . ($note !== null ? ' (' . $note . ')' : ''),
        );
    }

    /**
     * Braucht die Position Druckdaten? Dieselbe Regel wie Ordo (ArtworkGate::requiresArtwork) und Proba: Mensura-
     * Konfiguration oder Proba-Kennzeichen. Solche Positionen legt nur proba.artwork.released an.
     *
     * @param array<string, mixed> $payload
     */
    public static function requiresArtwork(array $payload): bool
    {
        return PendingPositions::requiresArtwork($payload);
    }

    /**
     * Ziel der Position aus Ordos PositionTargetProvider (`internal`); ohne Dienst oder ohne Ziel: nicht intern.
     */
    private function isInternal(string $lineItemId, Context $context): bool
    {
        if ($this->positionTargetProvider === null || !method_exists($this->positionTargetProvider, 'forLineItem')) {
            return false;
        }
        $target = $this->positionTargetProvider->forLineItem($lineItemId, $context);

        return \is_array($target) && ($target['internal'] ?? false) === true;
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
