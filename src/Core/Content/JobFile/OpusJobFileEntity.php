<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\JobFile;

use Lohndruckerei\Opus\Core\Content\Job\OpusJobEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusJobFileEntity extends Entity
{
    use EntityIdTrait;

    protected string $jobId;
    protected ?string $artworkId = null;
    protected ?string $artworkVersionId = null;
    protected ?int $versionNumber = null;
    protected string $kind = JobFileKind::ARTWORK;
    protected string $name;
    protected ?string $part = null;
    protected ?string $internalName = null;
    protected ?string $fileMode = null;
    protected ?string $archiveFileId = null;
    protected ?string $documentId = null;
    protected ?string $path = null;
    protected ?string $sha256 = null;
    protected ?int $pageCount = null;
    protected ?array $distribution = null;
    protected ?array $answers = null;
    protected ?array $preview = null;
    protected ?\DateTimeInterface $supersededAt = null;
    protected ?OpusJobEntity $job = null;

    public function getJobId(): string { return $this->jobId; }
    public function setJobId(string $jobId): void { $this->jobId = $jobId; }
    public function getArtworkId(): ?string { return $this->artworkId; }
    public function setArtworkId(?string $artworkId): void { $this->artworkId = $artworkId; }
    public function getArtworkVersionId(): ?string { return $this->artworkVersionId; }
    public function setArtworkVersionId(?string $artworkVersionId): void { $this->artworkVersionId = $artworkVersionId; }
    public function getVersionNumber(): ?int { return $this->versionNumber; }
    public function setVersionNumber(?int $versionNumber): void { $this->versionNumber = $versionNumber; }
    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): void { $this->kind = $kind; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): void { $this->name = $name; }
    public function getPart(): ?string { return $this->part; }
    public function setPart(?string $part): void { $this->part = $part; }
    public function getInternalName(): ?string { return $this->internalName; }
    public function setInternalName(?string $internalName): void { $this->internalName = $internalName; }
    public function getFileMode(): ?string { return $this->fileMode; }
    public function setFileMode(?string $fileMode): void { $this->fileMode = $fileMode; }
    public function getArchiveFileId(): ?string { return $this->archiveFileId; }
    public function setArchiveFileId(?string $archiveFileId): void { $this->archiveFileId = $archiveFileId; }
    public function getDocumentId(): ?string { return $this->documentId; }
    public function setDocumentId(?string $documentId): void { $this->documentId = $documentId; }
    public function getPath(): ?string { return $this->path; }
    public function setPath(?string $path): void { $this->path = $path; }
    public function getSha256(): ?string { return $this->sha256; }
    public function setSha256(?string $sha256): void { $this->sha256 = $sha256; }
    public function getPageCount(): ?int { return $this->pageCount; }
    public function setPageCount(?int $pageCount): void { $this->pageCount = $pageCount; }
    public function getDistribution(): ?array { return $this->distribution; }
    public function setDistribution(?array $distribution): void { $this->distribution = $distribution; }
    public function getAnswers(): ?array { return $this->answers; }
    public function setAnswers(?array $answers): void { $this->answers = $answers; }
    public function getPreview(): ?array { return $this->preview; }
    public function setPreview(?array $preview): void { $this->preview = $preview; }
    public function getSupersededAt(): ?\DateTimeInterface { return $this->supersededAt; }
    public function setSupersededAt(?\DateTimeInterface $supersededAt): void { $this->supersededAt = $supersededAt; }
    public function getJob(): ?OpusJobEntity { return $this->job; }
    public function setJob(?OpusJobEntity $job): void { $this->job = $job; }
}
