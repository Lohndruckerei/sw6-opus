<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Service\ReplacementService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Vertrag 0.14: Ersatz aus einer Reklamation in Ordo (Ordo-Vertrag 1.10, 5.7.9). Hört lose auf den Namen und liest
 * getValues()['replacement'] (inbound.schema.json); keine Ordo-Klassen. Ohne Ordo passiert nichts.
 *
 * - ordo.complaint.replacement_requested → REKLA-Job (nur target internal, Position mit Mensura; idempotent je
 *   Reklamation und Position)
 * - ordo.complaint.replacement_cancelled → noch nicht begonnen: abbrechen (complaint_cancelled), sonst Warnung am Job
 *
 * Ein Fehler in Opus darf Ordos Ablauf nicht abbrechen: er wird protokolliert (Shopware-Log), mehr nicht.
 */
class OrdoComplaintSubscriber implements EventSubscriberInterface
{
    public const REPLACEMENT_REQUESTED = 'ordo.complaint.replacement_requested';
    public const REPLACEMENT_CANCELLED = 'ordo.complaint.replacement_cancelled';

    public function __construct(
        private readonly ReplacementService $replacements,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::REPLACEMENT_REQUESTED => 'onRequested',
            self::REPLACEMENT_CANCELLED => 'onCancelled',
        ];
    }

    public function onRequested(object $event): void
    {
        $this->run($event, self::REPLACEMENT_REQUESTED, fn (array $values, Context $context) => $this->replacements->complaintRequested($values, $context));
    }

    public function onCancelled(object $event): void
    {
        $this->run($event, self::REPLACEMENT_CANCELLED, fn (array $values, Context $context) => $this->replacements->complaintCancelled($values, $context));
    }

    /**
     * @param callable(array<string, mixed>, Context): mixed $action
     */
    private function run(object $event, string $name, callable $action): void
    {
        $values = method_exists($event, 'getValues') ? $event->getValues() : null;
        $values = \is_array($values) && \is_array($values['replacement'] ?? null) ? $values['replacement'] : null;
        if ($values === null) {
            return;
        }
        $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context
            ? $event->getContext()
            : Context::createDefaultContext();

        try {
            $action($values, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Opus: Verarbeitung von ' . $name . ' fehlgeschlagen.', [
                'complaintId' => $values['complaintId'] ?? null,
                'orderLineItemId' => $values['orderLineItemId'] ?? null,
                'exception' => $e,
            ]);
        }
    }
}
