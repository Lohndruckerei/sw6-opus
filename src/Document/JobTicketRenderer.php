<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Document;

use Lohndruckerei\Opus\Migration\Migration1796000400OpusJobTicket;
use Lohndruckerei\Opus\Service\Gang\GangReader;
use Lohndruckerei\Opus\Service\JobKindService;
use Lohndruckerei\Opus\Service\JobReader;
use Shopware\Core\Checkout\Document\Renderer\AbstractDocumentRenderer;
use Shopware\Core\Checkout\Document\Renderer\DocumentRendererConfig;
use Shopware\Core\Checkout\Document\Renderer\OrderDocumentCriteriaFactory;
use Shopware\Core\Checkout\Document\Renderer\RendererResult;
use Shopware\Core\Checkout\Document\Service\DocumentConfigLoader;
use Shopware\Core\Checkout\Document\Service\DocumentFileRendererRegistry;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Checkout\DocumentV2\Struct\RenderedDocument;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;

/**
 * Renderer des Dokumenttyps „Laufzettel“ (`ld_opus_job_ticket`). Aufruf über den Shopware-DocumentGenerator mit
 * `config.custom.ldOpusJobId` (JobTicketService); rendert `@LdOpus/documents/job_ticket.html.twig` mit `ldOpus`.
 * Anpassbar wie alle Shopware-Dokumente (Einstellungen → Dokumente, Vorlage per sw_extends).
 */
class JobTicketRenderer extends AbstractDocumentRenderer
{
    public const TYPE = Migration1796000400OpusJobTicket::TYPE;
    public const TEMPLATE = '@LdOpus/documents/job_ticket.html.twig';

    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly JobReader $jobReader,
        private readonly JobTicketSheetFinder $sheetFinder,
        private readonly DocumentConfigLoader $documentConfigLoader,
        private readonly NumberRangeValueGeneratorInterface $numberRangeValueGenerator,
        private readonly DocumentFileRendererRegistry $fileRendererRegistry,
        private readonly JobKindService $jobKinds,
        private readonly GangReader $gangReader,
    ) {
    }

    public function supports(): string
    {
        return self::TYPE;
    }

    public function render(array $operations, Context $context, DocumentRendererConfig $rendererConfig): RendererResult
    {
        $result = new RendererResult();
        foreach ($operations as $orderId => $operation) {
            /** @var DocumentGenerateOperation $operation */
            try {
                $criteria = OrderDocumentCriteriaFactory::create([$operation->getOrderId()], $rendererConfig->deepLinkCode, self::TYPE);
                $order = $this->orderRepository->search($criteria, $context)->getEntities()->first();
                if (!$order instanceof OrderEntity) {
                    throw new \RuntimeException('Bestellung fehlt: ' . $operation->getOrderId());
                }
                $context = $context->assign(['languageIdChain' => array_values(array_unique(array_filter([$order->getLanguageId(), ...$context->getLanguageIdChain()])))]);

                $config = clone $this->documentConfigLoader->load(self::TYPE, $order->getSalesChannelId(), $context);
                $config->merge($operation->getConfig());
                $number = $config->getDocumentNumber() ?: $this->numberRangeValueGenerator->getValue(
                    Migration1796000400OpusJobTicket::NUMBER_RANGE, $context, $order->getSalesChannelId(), $operation->isPreview()
                );
                $custom = $operation->getConfig()['custom'] ?? [];
                $config->merge([
                    'documentNumber' => $number,
                    'documentDate' => $operation->getConfig()['documentDate'] ?? (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                    'custom' => $custom + ['jobTicketNumber' => $number],
                ]);

                $operation->setOrderVersionId($this->orderRepository->createVersion($order->getId(), $context, 'document'));

                $doc = new RenderedDocument($number, $config->buildName(), $operation->getFileType(), $config->jsonSerialize());
                if ($operation->isStatic()) {
                    $result->addSuccess($orderId, $doc);
                    continue;
                }

                // Sprache dessen, der druckt (Laufzettel ist für die Halle), sonst die der Bestellung
                $locale = \is_string($custom['ldOpusLocale'] ?? null) ? $custom['ldOpusLocale'] : ($order->getLanguage()?->getLocale()?->getCode() ?? 'de-DE');
                $doc->setParameters(['ldOpus' => $this->data((string) ($custom['ldOpusJobId'] ?? ''), $locale, $context)]);
                $doc->setTemplate(self::TEMPLATE);
                $doc->setOrder($order);
                $doc->setContext($context);
                $doc->setContent($this->fileRendererRegistry->render($doc));

                $result->addSuccess($orderId, $doc);
            } catch (\Throwable $e) {
                $result->addError($orderId, $e);
            }
        }

        return $result;
    }

    public function getDecorated(): AbstractDocumentRenderer
    {
        throw new DecorationPatternException(self::class);
    }

    /**
     * Inhalt des Laufzettels ohne PDF (Prüfung, Vorschau im Arbeitsplatz).
     *
     * @return array<string, mixed>
     */
    public function data(string $jobId, string $locale, Context $context): array
    {
        $entity = $this->jobReader->load($jobId, $context);
        if ($entity === null) {
            throw new \RuntimeException('Arbeitsauftrag fehlt: ' . $jobId);
        }
        $job = $this->jobReader->format($entity, $context);

        // 0.14: Chip der Job-Art (Name in der Sprache des Laufzettels, Farbe aus der Einstellung „Job-Arten“)
        $kind = null;
        if (($job['kind'] ?? null) !== null) {
            $row = $this->jobKinds->get((string) $job['kind']);
            $kind = [
                'code' => (string) $job['kind'],
                'label' => $row !== null ? $this->jobKinds->label($row, str_starts_with(strtolower($locale), 'de')) : (string) $job['kind'],
                'color' => $row !== null ? (string) $row['color'] : '#000000',
            ];
        }

        // 0.25: Sammelform über mehrere Bestellungen – je Mitglied Bestellung, Kunde und Termin
        $gangOrders = [];
        if (\count($job['gang']['orders'] ?? []) > 1) {
            $gangOrders = $this->gangReader->orderInfoForJobs(array_column(array_filter($job['gang']['members'] ?? [], static fn ($m) => ($m['leftAt'] ?? null) === null), 'jobId'));
        }

        return JobTicketData::build($job, $this->sheetFinder->forJob($jobId), QrCode::dataUri($jobId), $locale, new \DateTimeImmutable(), $kind, $gangOrders);
    }
}
