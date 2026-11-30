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
    protected ?\DateTimeInterface $startedAt = null;
    protected ?\DateTimeInterface $finishedAt = null;
    protected ?string $userId = null;
    protected ?string $userName = null;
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
    public function getStartedAt(): ?\DateTimeInterface { return $this->startedAt; }
    public function setStartedAt(?\DateTimeInterface $startedAt): void { $this->startedAt = $startedAt; }
    public function getFinishedAt(): ?\DateTimeInterface { return $this->finishedAt; }
    public function setFinishedAt(?\DateTimeInterface $finishedAt): void { $this->finishedAt = $finishedAt; }
    public function getUserId(): ?string { return $this->userId; }
    public function setUserId(?string $userId): void { $this->userId = $userId; }
    public function getUserName(): ?string { return $this->userName; }
    public function setUserName(?string $userName): void { $this->userName = $userName; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): void { $this->note = $note; }
    public function getBlockReason(): ?string { return $this->blockReason; }
    public function setBlockReason(?string $blockReason): void { $this->blockReason = $blockReason; }
    public function getJob(): ?OpusJobEntity { return $this->job; }
    public function setJob(?OpusJobEntity $job): void { $this->job = $job; }
    public function getStation(): ?OpusStationEntity { return $this->station; }
    public function setStation(?OpusStationEntity $station): void { $this->station = $station; }
}
