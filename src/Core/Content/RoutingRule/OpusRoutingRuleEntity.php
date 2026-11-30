<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\RoutingRule;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusRoutingRuleEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;
    protected ?string $description = null;
    protected int $priority = 0;
    protected bool $active = true;
    protected ?array $conditions = null;
    protected array $actions = [];

    public function getName(): string { return $this->name; }
    public function setName(string $name): void { $this->name = $name; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): void { $this->description = $description; }
    public function getPriority(): int { return $this->priority; }
    public function setPriority(int $priority): void { $this->priority = $priority; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function getConditions(): ?array { return $this->conditions; }
    public function setConditions(?array $conditions): void { $this->conditions = $conditions; }
    public function getActions(): array { return $this->actions; }
    public function setActions(array $actions): void { $this->actions = $actions; }
}
