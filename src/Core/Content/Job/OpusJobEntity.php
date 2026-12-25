<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Job;

use Lohndruckerei\Opus\Core\Content\JobFile\OpusJobFileCollection;
use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepCollection;
use Lohndruckerei\Opus\Core\Content\Log\OpusLogCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusJobEntity extends Entity
{
    use EntityIdTrait;

    protected string $orderId;
    protected string $orderVersionId;
    protected string $orderLineItemId;
    protected string $orderLineItemVersionId;
    protected string $jobNumber;
    protected string $status;
    protected int $revision = 0;
    protected ?string $label = null;
    protected ?int $quantity = null;
    protected ?\DateTimeInterface $dueAt = null;
    protected int $priority = 0;
    protected bool $express = false;
    protected ?array $route = null;
    protected ?array $configuration = null;
    protected ?array $ticket = null;
    protected ?array $exchange = null;
    /** @var array<string, mixed>|null 0.8: verlässt den geplanten Weg {count, lastAt, lastBy, lastReasonCode, lastReason, lastFromStationName, lastToStationName} */
    protected ?array $offRoute = null;
    /** @var array<string, mixed>|null 0.9: Folgeauftrag {lineItemId, orderNumber, position, source, filesReused, found, jobId, jobNumber, …} */
    protected ?array $repeatOf = null;
    /** @var array{text: string, by: array<string, mixed>, at: string}|null */
    protected ?array $instruction = null;
    /** @var list<array<string, mixed>>|null */
    protected ?array $orderDeviations = null;
    /** @var array{processes: list<string>}|null */
    protected ?array $routeBasis = null;
    protected ?\DateTimeInterface $finishedAt = null;
    protected ?string $cancelReasonCode = null;
    protected ?string $cancelReason = null;
    protected ?\DateTimeInterface $cancelledAt = null;
    protected ?string $baseNumber = null;
    protected ?string $kind = null;
    protected ?int $counter = null;
    protected ?int $version = null;
    protected ?string $complaintId = null;
    /** @var array<string, mixed>|null */
    protected ?array $replacement = null;
    protected ?OrderEntity $order = null;
    protected ?OrderLineItemEntity $orderLineItem = null;
    protected ?OpusJobStepCollection $steps = null;
    protected ?OpusLogCollection $logs = null;
    protected ?OpusJobFileCollection $files = null;

    /** @return array{text: string, by: array<string, mixed>, at: string}|null */
    public function getInstruction(): ?array { return $this->instruction; }
    /** @param array<string, mixed>|null $instruction */
    public function setInstruction(?array $instruction): void { $this->instruction = $instruction; }
    /** @return array{processes: list<string>}|null */
    public function getRouteBasis(): ?array { return $this->routeBasis; }
    /** @return list<array<string, mixed>> */
    public function getOrderDeviations(): array { return $this->orderDeviations ?? []; }
    /** @param list<array<string, mixed>> $orderDeviations */
    public function setOrderDeviations(array $orderDeviations): void { $this->orderDeviations = $orderDeviations; }
    public function getOrderId(): string { return $this->orderId; }
    public function setOrderId(string $orderId): void { $this->orderId = $orderId; }
    public function getOrderVersionId(): string { return $this->orderVersionId; }
    public function setOrderVersionId(string $orderVersionId): void { $this->orderVersionId = $orderVersionId; }
    public function getOrderLineItemId(): string { return $this->orderLineItemId; }
    public function setOrderLineItemId(string $orderLineItemId): void { $this->orderLineItemId = $orderLineItemId; }
    public function getOrderLineItemVersionId(): string { return $this->orderLineItemVersionId; }
    public function setOrderLineItemVersionId(string $orderLineItemVersionId): void { $this->orderLineItemVersionId = $orderLineItemVersionId; }
    public function getJobNumber(): string { return $this->jobNumber; }
    public function setJobNumber(string $jobNumber): void { $this->jobNumber = $jobNumber; }
    public function getRevision(): int { return $this->revision; }
    public function setRevision(int $revision): void { $this->revision = $revision; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function getLabel(): ?string { return $this->label; }
    public function setLabel(?string $label): void { $this->label = $label; }
    public function getQuantity(): ?int { return $this->quantity; }
    public function setQuantity(?int $quantity): void { $this->quantity = $quantity; }
    public function getDueAt(): ?\DateTimeInterface { return $this->dueAt; }
    public function setDueAt(?\DateTimeInterface $dueAt): void { $this->dueAt = $dueAt; }
    public function getPriority(): int { return $this->priority; }
    public function setPriority(int $priority): void { $this->priority = $priority; }
    public function isExpress(): bool { return $this->express; }
    public function setExpress(bool $express): void { $this->express = $express; }
    public function getRoute(): ?array { return $this->route; }
    public function setRoute(?array $route): void { $this->route = $route; }
    public function getConfiguration(): ?array { return $this->configuration; }
    public function setConfiguration(?array $configuration): void { $this->configuration = $configuration; }
    public function getTicket(): ?array { return $this->ticket; }
    public function setTicket(?array $ticket): void { $this->ticket = $ticket; }
    public function getExchange(): ?array { return $this->exchange; }
    public function setExchange(?array $exchange): void { $this->exchange = $exchange; }
    /** @return array<string, mixed>|null */
    public function getOffRoute(): ?array { return $this->offRoute; }
    public function getRepeatOf(): ?array { return $this->repeatOf; }
    public function getFinishedAt(): ?\DateTimeInterface { return $this->finishedAt; }
    public function setFinishedAt(?\DateTimeInterface $finishedAt): void { $this->finishedAt = $finishedAt; }
    public function getCancelReasonCode(): ?string { return $this->cancelReasonCode; }
    public function setCancelReasonCode(?string $cancelReasonCode): void { $this->cancelReasonCode = $cancelReasonCode; }
    public function getCancelReason(): ?string { return $this->cancelReason; }
    public function setCancelReason(?string $cancelReason): void { $this->cancelReason = $cancelReason; }
    public function getCancelledAt(): ?\DateTimeInterface { return $this->cancelledAt; }
    public function setCancelledAt(?\DateTimeInterface $cancelledAt): void { $this->cancelledAt = $cancelledAt; }
    public function getBaseNumber(): ?string { return $this->baseNumber; }
    public function getKind(): ?string { return $this->kind; }
    public function getCounter(): ?int { return $this->counter; }
    public function getVersion(): ?int { return $this->version; }
    public function getComplaintId(): ?string { return $this->complaintId; }
    /** @return array<string, mixed>|null */
    public function getReplacement(): ?array { return $this->replacement; }
    public function getOrder(): ?OrderEntity { return $this->order; }
    public function setOrder(?OrderEntity $order): void { $this->order = $order; }
    public function getOrderLineItem(): ?OrderLineItemEntity { return $this->orderLineItem; }
    public function setOrderLineItem(?OrderLineItemEntity $orderLineItem): void { $this->orderLineItem = $orderLineItem; }
    public function getSteps(): ?OpusJobStepCollection { return $this->steps; }
    public function setSteps(OpusJobStepCollection $steps): void { $this->steps = $steps; }
    public function getLogs(): ?OpusLogCollection { return $this->logs; }
    public function setLogs(OpusLogCollection $logs): void { $this->logs = $logs; }
    public function getFiles(): ?OpusJobFileCollection { return $this->files; }
    public function setFiles(OpusJobFileCollection $files): void { $this->files = $files; }
}
