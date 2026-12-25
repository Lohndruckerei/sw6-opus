<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\Process\OpusProcessEntity;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusJobStepEntity extends Entity
{
    use EntityIdTrait;

    protected string $jobId;
    protected ?string $stationId = null;
    protected ?string $processId = null;
    /** @var list<array<string, mixed>>|null */
    protected ?array $settings = null;
    /** @var array<string, mixed>|null */
    protected ?array $machine = null;
    /** @var array<string, mixed>|null 0.8: am Ausgangsschritt – wohin und warum umgeleitet */
    protected ?array $reroute = null;
    /** @var array<string, mixed>|null */
    protected ?array $checklist = null;
    /** @var array{text: string, by: array<string, mixed>, at: string}|null */
    protected ?array $instruction = null;
    /** @var array<string, mixed>|null */
    protected ?array $manual = null;
    protected ?string $originFromStepId = null;
    protected ?bool $originFollowUp = null;
    protected ?OpusProcessEntity $process = null;
    protected int $position = 0;
    protected string $status;
    protected string $originType = StepOrigin::ROUTE;
    protected ?string $originRuleId = null;
    protected ?string $originRuleName = null;
    protected ?\DateTimeInterface $readyAt = null;
    protected ?\DateTimeInterface $startedAt = null;
    protected ?string $startedByType = null;
    protected ?string $startedById = null;
    protected ?string $startedByName = null;
    protected ?\DateTimeInterface $finishedAt = null;
    protected ?string $finishedByType = null;
    protected ?string $finishedById = null;
    protected ?string $finishedByName = null;
    protected ?string $note = null;
    protected ?string $blockReason = null;
    protected ?string $blockReasonCode = null;
    protected ?\DateTimeInterface $blockedAt = null;
    protected ?string $blockedByType = null;
    protected ?string $blockedById = null;
    protected ?string $blockedByName = null;
    protected ?string $blockPreviousStatus = null;
    protected ?string $skipReason = null;
    protected ?string $statusKey = null;
    protected ?string $statusLabel = null;
    protected ?\DateTimeInterface $statusAt = null;
    protected ?OpusJobEntity $job = null;
    protected ?OpusStationEntity $station = null;

    public function getJobId(): string { return $this->jobId; }
    public function setJobId(string $jobId): void { $this->jobId = $jobId; }
    /** 0.7: null = Schritt ohne Maschine */
    public function getStationId(): ?string { return $this->stationId; }
    public function setStationId(?string $stationId): void { $this->stationId = $stationId; }
    public function getProcessId(): ?string { return $this->processId; }
    /** @return list<array<string, mixed>> */
    public function getSettings(): array { return $this->settings ?? []; }
    /** @return array<string, mixed>|null */
    public function getMachine(): ?array { return $this->machine; }
    /** @param list<array<string, mixed>> $settings */
    public function setSettings(array $settings): void { $this->settings = $settings; }
    /** @return array{text: string, by: array<string, mixed>, at: string}|null */
    public function getInstruction(): ?array { return $this->instruction; }
    /** @param array<string, mixed>|null $instruction */
    public function setInstruction(?array $instruction): void { $this->instruction = $instruction; }
    /** @return array<string, mixed> */
    public function getManual(): array { return $this->manual ?? []; }
    /** @param array<string, mixed>|null $manual */
    public function setManual(?array $manual): void { $this->manual = $manual; }
    public function setProcessId(?string $processId): void { $this->processId = $processId; }
    /** 0.31: über den Produktionsweg weggelassen, zurückholbar */
    public function isDropped(): bool { return $this->status === StepStatus::SKIPPED && isset($this->manual['dropped']); }
    /** @return array<string, mixed>|null */
    public function getChecklist(): ?array { return $this->checklist; }
    /** @param array<string, mixed>|null $checklist */
    public function setChecklist(?array $checklist): void { $this->checklist = $checklist; }
    public function getReroute(): ?array { return $this->reroute; }
    /** @param array<string, mixed>|null $reroute */
    public function setReroute(?array $reroute): void { $this->reroute = $reroute; }
    public function getOriginFromStepId(): ?string { return $this->originFromStepId; }
    public function getOriginFollowUp(): ?bool { return $this->originFollowUp; }
    public function getProcess(): ?OpusProcessEntity { return $this->process; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): void { $this->position = $position; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function getOriginType(): string { return $this->originType; }
    public function setOriginType(string $originType): void { $this->originType = $originType; }
    public function getOriginRuleId(): ?string { return $this->originRuleId; }
    public function setOriginRuleId(?string $originRuleId): void { $this->originRuleId = $originRuleId; }
    public function getOriginRuleName(): ?string { return $this->originRuleName; }
    public function setOriginRuleName(?string $originRuleName): void { $this->originRuleName = $originRuleName; }
    public function getReadyAt(): ?\DateTimeInterface { return $this->readyAt; }
    public function setReadyAt(?\DateTimeInterface $readyAt): void { $this->readyAt = $readyAt; }
    public function getStartedAt(): ?\DateTimeInterface { return $this->startedAt; }
    public function setStartedAt(?\DateTimeInterface $startedAt): void { $this->startedAt = $startedAt; }
    public function getStartedByType(): ?string { return $this->startedByType; }
    public function setStartedByType(?string $startedByType): void { $this->startedByType = $startedByType; }
    public function getStartedById(): ?string { return $this->startedById; }
    public function setStartedById(?string $startedById): void { $this->startedById = $startedById; }
    public function getStartedByName(): ?string { return $this->startedByName; }
    public function setStartedByName(?string $startedByName): void { $this->startedByName = $startedByName; }
    public function getFinishedAt(): ?\DateTimeInterface { return $this->finishedAt; }
    public function setFinishedAt(?\DateTimeInterface $finishedAt): void { $this->finishedAt = $finishedAt; }
    public function getFinishedByType(): ?string { return $this->finishedByType; }
    public function setFinishedByType(?string $finishedByType): void { $this->finishedByType = $finishedByType; }
    public function getFinishedById(): ?string { return $this->finishedById; }
    public function setFinishedById(?string $finishedById): void { $this->finishedById = $finishedById; }
    public function getFinishedByName(): ?string { return $this->finishedByName; }
    public function setFinishedByName(?string $finishedByName): void { $this->finishedByName = $finishedByName; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): void { $this->note = $note; }
    public function getBlockReason(): ?string { return $this->blockReason; }
    public function setBlockReason(?string $blockReason): void { $this->blockReason = $blockReason; }
    public function getBlockReasonCode(): ?string { return $this->blockReasonCode; }
    public function setBlockReasonCode(?string $blockReasonCode): void { $this->blockReasonCode = $blockReasonCode; }
    public function getBlockedAt(): ?\DateTimeInterface { return $this->blockedAt; }
    public function setBlockedAt(?\DateTimeInterface $blockedAt): void { $this->blockedAt = $blockedAt; }
    public function getBlockedByType(): ?string { return $this->blockedByType; }
    public function setBlockedByType(?string $blockedByType): void { $this->blockedByType = $blockedByType; }
    public function getBlockedById(): ?string { return $this->blockedById; }
    public function setBlockedById(?string $blockedById): void { $this->blockedById = $blockedById; }
    public function getBlockedByName(): ?string { return $this->blockedByName; }
    public function setBlockedByName(?string $blockedByName): void { $this->blockedByName = $blockedByName; }
    public function getBlockPreviousStatus(): ?string { return $this->blockPreviousStatus; }
    public function setBlockPreviousStatus(?string $blockPreviousStatus): void { $this->blockPreviousStatus = $blockPreviousStatus; }
    public function getSkipReason(): ?string { return $this->skipReason; }
    public function setSkipReason(?string $skipReason): void { $this->skipReason = $skipReason; }
    public function getStatusKey(): ?string { return $this->statusKey; }
    public function setStatusKey(?string $statusKey): void { $this->statusKey = $statusKey; }
    public function getStatusLabel(): ?string { return $this->statusLabel; }
    public function setStatusLabel(?string $statusLabel): void { $this->statusLabel = $statusLabel; }
    public function getStatusAt(): ?\DateTimeInterface { return $this->statusAt; }
    public function setStatusAt(?\DateTimeInterface $statusAt): void { $this->statusAt = $statusAt; }
    public function getJob(): ?OpusJobEntity { return $this->job; }
    public function setJob(?OpusJobEntity $job): void { $this->job = $job; }
    public function getStation(): ?OpusStationEntity { return $this->station; }
    public function setStation(?OpusStationEntity $station): void { $this->station = $station; }
}
