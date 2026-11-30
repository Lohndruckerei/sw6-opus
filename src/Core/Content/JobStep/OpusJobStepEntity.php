<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobStep;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Lohndruckerei\Opus\Core\Content\Station\OpusStationEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusJobStepEntity extends Entity
{
    use EntityIdTrait;

    protected string $jobId;
    protected string $stationId;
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
    protected ?OpusJobEntity $job = null;
    protected ?OpusStationEntity $station = null;

    public function getJobId(): string { return $this->jobId; }
    public function setJobId(string $jobId): void { $this->jobId = $jobId; }
    public function getStationId(): string { return $this->stationId; }
    public function setStationId(string $stationId): void { $this->stationId = $stationId; }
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
    public function getJob(): ?OpusJobEntity { return $this->job; }
    public function setJob(?OpusJobEntity $job): void { $this->job = $job; }
    public function getStation(): ?OpusStationEntity { return $this->station; }
    public function setStation(?OpusStationEntity $station): void { $this->station = $station; }
}
