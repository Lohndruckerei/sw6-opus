<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Station;

use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepCollection;
use Lohndruckerei\Opus\Core\Content\Process\OpusProcessEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusStationEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;
    protected string $shortName;
    protected string $code;
    protected int $position = 0;
    protected ?string $color = null;
    protected ?string $icon = null;
    protected bool $active = true;
    protected bool $inDefaultRoute = true;
    protected bool $gangs = false;
    protected ?int $capacity = null;
    protected ?string $routeLevel = null;
    /** @var array{key: string, label: string}|null */
    protected ?array $statusOnStart = null;
    /** @var array{key: string, label: string}|null */
    protected ?array $statusOnFinish = null;
    protected ?OpusJobStepCollection $steps = null;
    protected ?string $processId = null;
    /** @var array<string, array<string, mixed>>|null */
    protected ?array $capabilities = null;
    /** @var array<string, mixed>|null */
    protected ?array $defaults = null;
    /** @var list<array{id: string, name: string, settings: array<string, mixed>}>|null */
    protected ?array $presets = null;
    protected ?OpusProcessEntity $process = null;

    public function getName(): string { return $this->name; }
    public function setName(string $name): void { $this->name = $name; }
    public function getShortName(): string { return $this->shortName; }
    public function setShortName(string $shortName): void { $this->shortName = $shortName; }
    public function getCode(): string { return $this->code; }
    public function setCode(string $code): void { $this->code = $code; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): void { $this->position = $position; }
    public function getColor(): ?string { return $this->color; }
    public function setColor(?string $color): void { $this->color = $color; }
    public function getIcon(): ?string { return $this->icon; }
    public function setIcon(?string $icon): void { $this->icon = $icon; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function isInDefaultRoute(): bool { return $this->inDefaultRoute; }
    public function setInDefaultRoute(bool $inDefaultRoute): void { $this->inDefaultRoute = $inDefaultRoute; }
    public function isGangs(): bool { return $this->gangs; }
    public function setGangs(bool $gangs): void { $this->gangs = $gangs; }
    public function getCapacity(): ?int { return $this->capacity; }
    public function setCapacity(?int $capacity): void { $this->capacity = $capacity; }
    /** @return array{key: string, label: string}|null */
    public function getStatusOnStart(): ?array { return $this->statusOnStart; }
    /** @param array{key: string, label: string}|null $statusOnStart */
    public function setStatusOnStart(?array $statusOnStart): void { $this->statusOnStart = $statusOnStart; }
    /** @return array{key: string, label: string}|null */
    public function getStatusOnFinish(): ?array { return $this->statusOnFinish; }
    /** @param array{key: string, label: string}|null $statusOnFinish */
    public function setStatusOnFinish(?array $statusOnFinish): void { $this->statusOnFinish = $statusOnFinish; }
    public function getSteps(): ?OpusJobStepCollection { return $this->steps; }
    public function setSteps(OpusJobStepCollection $steps): void { $this->steps = $steps; }
    public function getProcessId(): ?string { return $this->processId; }
    /** @return array<string, array<string, mixed>> */
    public function getCapabilities(): array { return $this->capabilities ?? []; }
    /** @return array<string, mixed> */
    public function getDefaults(): array { return $this->defaults ?? []; }
    /** @return list<array{id: string, name: string, settings: array<string, mixed>}> */
    public function getPresets(): array { return $this->presets ?? []; }
    public function getProcess(): ?OpusProcessEntity { return $this->process; }
}
