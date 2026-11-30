<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Station;

use Lohndruckerei\Opus\Core\Content\JobStep\OpusJobStepCollection;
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
    protected ?int $capacity = null;
    protected ?OpusJobStepCollection $steps = null;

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
    public function getCapacity(): ?int { return $this->capacity; }
    public function setCapacity(?int $capacity): void { $this->capacity = $capacity; }
    public function getSteps(): ?OpusJobStepCollection { return $this->steps; }
    public function setSteps(OpusJobStepCollection $steps): void { $this->steps = $steps; }
}
