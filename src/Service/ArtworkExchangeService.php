<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Opus\Core\Content\Job\JobStatus;
use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\StepStatus;
use Lohndruckerei\Opus\Core\Content\Log\LogActor;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Lohndruckerei\Opus\Service\Gang\GangService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Datentausch nach dem Produktionsstart (INTEGRATION „Proba → Opus“, Q3; Proba uebergabe.md 5.1):
 *
 * - proba.artwork.exchange_requested → laufender bzw. nächster Schritt angehalten, Grund „Klärung Datentausch“
 * - proba.artwork.exchange_decided declined → Schritt wieder frei (voriger Status)
 * - proba.artwork.exchange_decided accepted → bleibt angehalten, Grund „Neue Daten in Prüfung“
 * - proba.artwork.released mit genau dieser Version → Version übernommen (ArtworkHandoverService), Schritt frei
 *
 * Der offene Datentausch steht am Job (exchange). Ereignisse mit anderem Ziel als opus werden ignoriert.
 * Jede Änderung wird protokolliert (Akteur Proba).
 */
class ArtworkExchangeService
{
    public const REASON_REQUESTED = 'Klärung Datentausch';
    public const REASON_ACCEPTED = 'Neue Daten in Prüfung';
    public const STATE_REQUESTED = 'requested';
    public const STATE_ACCEPTED = 'accepted';

    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     * @param EntityRepository<OpusLogCollection> $ldOpusLogRepository
     */
    public function __construct(
        private readonly JobReader $jobReader,
        private readonly StepService $stepService,
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly EntityRepository $ldOpusLogRepository,
        private readonly Connection $connection,
        private readonly ?GangService $gangService = null,
    ) {
    }

    /**
     * @param array<string, mixed> $artwork artwork aus proba.artwork.exchange_requested
     *
     * @return string|null Job-ID, null wenn kein Job betroffen ist
     */
    public function requested(array $artwork, Context $context): ?string
    {
        $job = $this->job($artwork, $context);
        if ($job === null) {
            return null;
        }
        $actor = self::actor();
        $versionId = self::uuid($artwork['versionId'] ?? null);
        $versionNumber = isset($artwork['versionNumber']) ? (int) $artwork['versionNumber'] : null;
        $note = \is_string($artwork['note'] ?? null) && trim($artwork['note']) !== '' ? mb_substr(trim($artwork['note']), 0, 1000) : null;
        $exchange = $job->getExchange();

        if ($exchange !== null && ($exchange['versionId'] ?? null) === $versionId && ($exchange['state'] ?? null) === self::STATE_REQUESTED) {
            return $job->getId(); // dieselbe Anfrage noch einmal
        }

        if ($exchange !== null && isset($exchange['stepId'])) {
            // schon angehalten (andere Version oder nach „angenommen“ neu angefragt): nur Version und Grund aktualisieren
            $this->stepService->changeBlockReason($exchange['stepId'], $actor, self::REASON_REQUESTED, $context);
            $exchange = ['state' => self::STATE_REQUESTED, 'versionId' => $versionId, 'versionNumber' => $versionNumber, 'source' => $artwork['source'] ?? null, 'note' => $note, 'requestedAt' => OpusTime::dateTime(OpusTime::now())] + $exchange;
            $this->save($job->getId(), $exchange, $context);
            $this->log($job->getId(), 'exchange.requested', null, ['versionNumber' => $versionNumber, 'source' => $artwork['source'] ?? null], $note, $actor, $context);
            $this->gangService?->leaveAutomatically($job->getId(), \sprintf('Datentausch angefordert (Version %s)', (string) $versionNumber), $actor, $context);

            return $job->getId();
        }

        $current = StepFlow::current(StepFlow::sorted($job->getSteps() ?? []));
        if ($current === null) {
            $this->log($job->getId(), 'exchange.requested', null, ['versionNumber' => $versionNumber, 'source' => $artwork['source'] ?? null],
                trim('Arbeitsauftrag ist fertig, kein Schritt anzuhalten. ' . ($note ?? '')), $actor, $context);

            return $job->getId();
        }
        $previous = $current->getStatus() === StepStatus::BLOCKED
            ? null // schon aus anderem Grund angehalten: Datentausch hängt sich an, gibt später nicht frei
            : $this->stepService->blockByIntegration($current->getId(), $actor, self::REASON_REQUESTED, $context);

        $this->save($job->getId(), [
            'state' => self::STATE_REQUESTED,
            'versionId' => $versionId,
            'versionNumber' => $versionNumber,
            'stepId' => $current->getId(),
            'stepPreviousStatus' => $previous,
            'source' => $artwork['source'] ?? null,
            'note' => $note,
            'requestedAt' => OpusTime::dateTime(OpusTime::now()),
        ], $context);
        $this->log($job->getId(), 'exchange.requested', null, ['versionNumber' => $versionNumber, 'source' => $artwork['source'] ?? null, 'stepId' => $current->getId()], $note, $actor, $context);
        // 0.21: neue Druckdaten → die Position verlässt ihre Sammelform (auch wenn der Schritt schon aus anderem Grund angehalten war)
        $this->gangService?->leaveAutomatically($job->getId(), \sprintf('Datentausch angefordert (Version %s)', (string) $versionNumber), $actor, $context);

        return $job->getId();
    }

    /**
     * @param array<string, mixed> $artwork artwork aus proba.artwork.exchange_decided
     */
    public function decided(array $artwork, Context $context): ?string
    {
        $job = $this->job($artwork, $context);
        $exchange = $job?->getExchange();
        if ($job === null || $exchange === null) {
            return null;
        }
        $actor = self::actor();
        $decision = $artwork['decision'] ?? null;
        $message = \is_string($artwork['message'] ?? null) && trim($artwork['message']) !== '' ? mb_substr(trim($artwork['message']), 0, 1000) : null;

        if ($decision === 'declined') {
            $this->release($job->getId(), $exchange, 'Datentausch abgelehnt, Produktion geht weiter', $actor, $context);
            $this->save($job->getId(), null, $context);
            $this->log($job->getId(), 'exchange.declined', ['state' => $exchange['state'] ?? null, 'versionNumber' => $exchange['versionNumber'] ?? null], null, $message, $actor, $context);

            return $job->getId();
        }
        if ($decision === 'accepted') {
            if (isset($exchange['stepId'])) {
                $this->stepService->changeBlockReason($exchange['stepId'], $actor, self::REASON_ACCEPTED, $context);
            }
            $versionId = self::uuid($artwork['versionId'] ?? null) ?? ($exchange['versionId'] ?? null);
            $versionNumber = isset($artwork['versionNumber']) ? (int) $artwork['versionNumber'] : ($exchange['versionNumber'] ?? null);
            $this->save($job->getId(), ['state' => self::STATE_ACCEPTED, 'versionId' => $versionId, 'versionNumber' => $versionNumber, 'acceptedAt' => OpusTime::dateTime(OpusTime::now())] + $exchange, $context);
            $this->log($job->getId(), 'exchange.accepted', null, ['versionNumber' => $versionNumber], $message ?? 'Neue Version wird in Proba geprüft, danach neu übergeben', $actor, $context);

            return $job->getId();
        }

        return null;
    }

    /**
     * Nach der Übernahme einer Version (released): War genau diese Version angenommen, wird der Schritt freigegeben.
     */
    public function versionReleased(string $jobId, ?string $versionId, Context $context): bool
    {
        $job = $this->jobReader->load($jobId, $context);
        $exchange = $job?->getExchange();
        if ($job === null || $exchange === null || ($exchange['state'] ?? null) !== self::STATE_ACCEPTED) {
            return false;
        }
        if ($versionId === null || ($exchange['versionId'] ?? null) !== strtolower($versionId)) {
            return false;
        }
        $actor = self::actor();
        $this->release($jobId, $exchange, 'Neue Version ' . ($exchange['versionNumber'] ?? '') . ' aus Proba übernommen', $actor, $context);
        $this->save($jobId, null, $context);
        $this->log($jobId, 'exchange.completed', ['state' => self::STATE_ACCEPTED], ['versionNumber' => $exchange['versionNumber'] ?? null], null, $actor, $context);

        return true;
    }

    /**
     * @param array<string, mixed> $exchange
     */
    private function release(string $jobId, array $exchange, string $reason, Actor $actor, Context $context): void
    {
        if (isset($exchange['stepId']) && \is_string($exchange['stepPreviousStatus'] ?? null)) {
            $this->stepService->unblockByIntegration($exchange['stepId'], $exchange['stepPreviousStatus'], $actor, $reason, $context);
        }
    }

    /**
     * Neuester nicht abgebrochener Job der Position, nur bei Ziel opus.
     *
     * @param array<string, mixed> $artwork
     */
    private function job(array $artwork, Context $context): ?\Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity
    {
        if (($artwork['target'] ?? null) !== ArtworkHandoverService::TARGET_OPUS) {
            return null;
        }
        $lineItemId = self::uuid($artwork['lineItemId'] ?? $artwork['orderLineItemId'] ?? null);
        if ($lineItemId === null) {
            return null;
        }
        $jobId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(id)) FROM ld_opus_job WHERE order_line_item_id = :id AND status <> :cancelled ORDER BY created_at DESC LIMIT 1',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'cancelled' => JobStatus::CANCELLED],
        );

        return \is_string($jobId) ? $this->jobReader->load($jobId, $context) : null;
    }

    /**
     * @param array<string, mixed>|null $exchange
     */
    private function save(string $jobId, ?array $exchange, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusJobRepository->update([['id' => $jobId, 'exchange' => $exchange]], $c));
    }

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    private function log(string $jobId, string $action, ?array $old, ?array $new, ?string $reason, Actor $actor, Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusLogRepository->create([[
            'jobId' => $jobId, 'action' => $action, 'oldValue' => $old, 'newValue' => $new,
            'reason' => $reason !== null ? mb_substr($reason, 0, 1000) : null,
            'actorType' => $actor->type, 'userId' => $actor->userId, 'actorName' => $actor->name,
        ]], $c));
    }

    private static function actor(): Actor
    {
        return new Actor(LogActor::INTEGRATION, ArtworkHandoverService::ACTOR_NAME);
    }

    private static function uuid(mixed $value): ?string
    {
        return \is_string($value) && Uuid::isValid($value) ? strtolower($value) : null;
    }
}
