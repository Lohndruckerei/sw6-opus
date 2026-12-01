<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobCollection;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Lohndruckerei\Opus\Service\ActorResolver;
use Lohndruckerei\Opus\Service\OpusException;
use Lohndruckerei\Opus\Service\OpusTime;
use Shopware\Core\Checkout\Document\Service\DocumentGenerator;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Laufzettel drucken (Fahrplan 4, Q30): erzeugt das Shopware-Dokument „Laufzettel“ zum Job (erscheint bei den Dokumenten
 * der Bestellung), merkt es am Job (ticket) und protokolliert job.ticket (Vertrag 0.3). Probas Auftragsblatt kommt als Verweis mit
 * (jobSheet), der Arbeitsplatz bietet beide PDFs zusammen zum Druck an. Jeder Aufruf erzeugt einen neuen Laufzettel
 * (aktueller Stand der Route).
 */
class JobTicketService
{
    /**
     * @param EntityRepository<OpusJobCollection> $ldOpusJobRepository
     * @param EntityRepository<OpusLogCollection> $ldOpusLogRepository
     */
    public function __construct(
        private readonly DocumentGenerator $documentGenerator,
        private readonly EntityRepository $ldOpusJobRepository,
        private readonly EntityRepository $ldOpusLogRepository,
        private readonly JobTicketSheetFinder $sheetFinder,
        private readonly ActorResolver $actorResolver,
        private readonly EntityRepository $documentRepository,
    ) {
    }

    /**
     * @return array{documentId: string, documentNumber: ?string, deepLinkCode: string, createdAt: ?string, createdBy: array<string, mixed>, qr: bool, jobSheet: ?array{documentId: string, documentNumber: ?string, deepLinkCode: string, fileName: string}} admin-job.schema.json#/$defs/ticket
     */
    public function generate(string $jobId, Context $context): array
    {
        $actor = $this->actorResolver->resolve($context);
        $job = Uuid::isValid($jobId)
            ? $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ldOpusJobRepository->search(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria([$jobId]), $c)->first())
            : null;
        if ($job === null) {
            throw OpusException::jobNotFound($jobId, $actor->german);
        }

        // Als Automatik erzeugen (wie Proba): Shopware legt eine Version der Bestellung an; der Mitarbeiter braucht dafür
        // keine Rechte auf die Bestellung. Wer gedruckt hat, steht im Opus-Protokoll.
        $system = new Context(new SystemSource(), [], $context->getCurrencyId(), $context->getLanguageIdChain(), $context->getVersionId());
        $operation = new DocumentGenerateOperation($job->getOrderId(), 'pdf', ['custom' => ['ldOpusJobId' => $jobId, 'ldOpusJobNumber' => $job->getJobNumber()] + ($actor->type === 'user' ? ['ldOpusLocale' => $actor->german ? 'de-DE' : 'en-GB'] : [])]);
        $result = $this->documentGenerator->generate(JobTicketRenderer::TYPE, [$job->getOrderId() => $operation], $system);
        $errors = $result->getErrors();
        if ($errors !== []) {
            $error = reset($errors);
            throw new \RuntimeException('Laufzettel nicht erzeugt: ' . ($error instanceof \Throwable ? $error->getMessage() : 'unbekannter Fehler'));
        }
        $document = $result->getSuccess()->first();
        if ($document === null) {
            throw new \RuntimeException('Laufzettel nicht erzeugt');
        }
        $entity = $this->documentRepository->search(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria([$document->getId()]), $system)->getEntities()->first();
        $number = $entity?->getConfig()['documentNumber'] ?? null;

        $jobSheet = $this->sheetFinder->forJob($jobId);
        // Form wie admin-job.schema.json#/$defs/ticket (0.3)
        $ticket = [
            'documentId' => $document->getId(),
            'documentNumber' => \is_scalar($number) ? (string) $number : null,
            'deepLinkCode' => $document->getDeepLinkCode(),
            'createdAt' => OpusTime::dateTime(OpusTime::now()),
            'createdBy' => $actor->toArray(),
            'qr' => QrCode::available(),
            'jobSheet' => $jobSheet,
        ];

        $system->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($jobId, $ticket, $jobSheet, $actor): void {
            $this->ldOpusJobRepository->update([['id' => $jobId, 'ticket' => $ticket]], $c);
            $this->ldOpusLogRepository->create([[
                'jobId' => $jobId,
                'action' => 'job.ticket',
                'newValue' => ['documentNumber' => $ticket['documentNumber'], 'jobSheet' => $jobSheet['documentNumber'] ?? null],
                'actorType' => $actor->type,
                'userId' => $actor->userId,
                'actorName' => $actor->name,
            ]], $c);
        });

        return $ticket;
    }

    /**
     * PDF-Inhalt eines erzeugten Laufzettels (bzw. des Auftragsblatts) zum Ausliefern.
     */
    public function read(string $documentId, string $deepLinkCode, Context $context): ?string
    {
        $system = new Context(new SystemSource(), [], $context->getCurrencyId(), $context->getLanguageIdChain());
        $rendered = $this->documentGenerator->readDocument($documentId, $system, $deepLinkCode);

        return $rendered?->getContent() ?: null;
    }
}
