<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Log;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusLogEntity extends Entity
{
    use EntityIdTrait;

    protected string $jobId;
    protected ?string $jobStepId = null;
    protected ?string $stationId = null;
    protected ?string $stationName = null;
    protected string $action;
    protected ?array $oldValue = null;
    protected ?array $newValue = null;
    protected ?string $reason = null;
    protected string $actorType;
    protected ?string $userId = null;
    protected ?string $actorName = null;
    protected ?OpusJobEntity $job = null;

    public function getJobId(): string { return $this->jobId; }
    public function setJobId(string $jobId): void { $this->jobId = $jobId; }
    public function getJobStepId(): ?string { return $this->jobStepId; }
    public function setJobStepId(?string $jobStepId): void { $this->jobStepId = $jobStepId; }
    public function getStationId(): ?string { return $this->stationId; }
    public function setStationId(?string $stationId): void { $this->stationId = $stationId; }
    public function getStationName(): ?string { return $this->stationName; }
    public function setStationName(?string $stationName): void { $this->stationName = $stationName; }
    public function getAction(): string { return $this->action; }
    public function setAction(string $action): void { $this->action = $action; }
    public function getOldValue(): ?array { return $this->oldValue; }
    public function setOldValue(?array $oldValue): void { $this->oldValue = $oldValue; }
    public function getNewValue(): ?array { return $this->newValue; }
    public function setNewValue(?array $newValue): void { $this->newValue = $newValue; }
    public function getReason(): ?string { return $this->reason; }
    public function setReason(?string $reason): void { $this->reason = $reason; }
    public function getActorType(): string { return $this->actorType; }
    public function setActorType(string $actorType): void { $this->actorType = $actorType; }
    public function getUserId(): ?string { return $this->userId; }
    public function setUserId(?string $userId): void { $this->userId = $userId; }
    public function getActorName(): ?string { return $this->actorName; }
    public function setActorName(?string $actorName): void { $this->actorName = $actorName; }
    public function getJob(): ?OpusJobEntity { return $this->job; }
    public function setJob(?OpusJobEntity $job): void { $this->job = $job; }
}
