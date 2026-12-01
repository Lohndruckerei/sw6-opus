<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Event\OpusStepEvent;
use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Macht die Opus-Ereignisse im Flow Builder auswählbar (Mails, Tags, Status ohne Code), wie bei Proba.
 */
class FlowEventCollectorSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly BusinessEventCollector $collector)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventCollectorEvent::NAME => 'onCollect'];
    }

    public function onCollect(BusinessEventCollectorEvent $event): void
    {
        $collection = $event->getCollection();
        foreach (OpusStepEvent::CLASSES as $class) {
            $definition = $this->collector->define($class);
            if ($definition !== null) {
                $collection->set($definition->getName(), $definition);
            }
        }
    }
}
