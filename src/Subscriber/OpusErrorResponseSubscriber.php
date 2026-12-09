<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Subscriber;

use Lohndruckerei\Opus\Service\OpusException;
use Shopware\Core\SalesChannelRequest;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Probelauf 09.12.: Opus-Fehler unverändert ausliefern.
 *
 * Shopwares ErrorResponseFactory hält jeden Text mit genau 16 Zeichen, der nicht nur aus druckbarem ASCII besteht, für
 * eine binäre ID und ersetzt ihn durch „ATTENTION: Converted binary string …“ – z. B. den Titel „Sendung geändert“ oder
 * Namen in meta.job/meta.shipping („Müller & Söhne KG“). Opus-Fehler enthalten nie Binärdaten (IDs immer hex), deshalb
 * baut Opus die Antwort selbst, in derselben Form ({"errors": [...]}, Status aus der Ausnahme), kurz bevor Shopware es
 * täte (ResponseExceptionListener, Priorität -1). Bei gleicher Priorität 0 läuft Opus vor Symfonys logKernelException;
 * Opus-Fehler sind erwartete Rückmeldungen (404/409/422) und landen dadurch nicht mehr als Warnung im Shopware-Log.
 */
class OpusErrorResponseSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 0]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof OpusException
            || $event->getRequest()->attributes->get(SalesChannelRequest::ATTRIBUTE_IS_SALES_CHANNEL_REQUEST)) {
            return;
        }

        $response = new JsonResponse(null, $exception->getStatusCode());
        $response->setEncodingOptions($response->getEncodingOptions() | \JSON_INVALID_UTF8_SUBSTITUTE);
        $response->setData(['errors' => iterator_to_array($exception->getErrors(), false)]);
        $event->setResponse($response);
    }
}
