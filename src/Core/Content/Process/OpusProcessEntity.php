<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\Process;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusProcessEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;
    protected ?string $nameEn = null;
    protected int $position = 0;
    protected string $mode = OpusProcessDefinition::MODE_REQUIRED;
    protected ?string $defaultStationId = null;
    protected bool $active = true;
    protected ?string $routeLevel = RouteLevel::VIEW;
    /** @var list<string>|null */
    protected ?array $fields = null;

    public function getName(): string { return $this->name; }
    public function getNameEn(): ?string { return $this->nameEn; }
    public function getPosition(): int { return $this->position; }
    public function getMode(): string { return $this->mode; }
    public function getDefaultStationId(): ?string { return $this->defaultStationId; }
    public function isActive(): bool { return $this->active; }
    public function getRouteLevel(): string { return $this->routeLevel ?? RouteLevel::VIEW; }
    /** @return list<string> */
    public function getRouteFields(): array { return $this->fields ?? []; }

    public function label(bool $german): string
    {
        return !$german && $this->nameEn !== null && $this->nameEn !== '' ? $this->nameEn : $this->name;
    }
}
