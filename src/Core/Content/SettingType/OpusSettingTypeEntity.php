<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Core\Content\SettingType;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OpusSettingTypeEntity extends Entity
{
    use EntityIdTrait;

    protected string $key;
    protected string $name;
    protected ?string $nameEn = null;
    protected string $kind;
    /** @var list<array{key: string, name: string, nameEn: ?string, active: bool}>|null */
    protected ?array $options = null;
    protected ?string $unit = null;
    protected ?string $help = null;
    protected ?string $helpEn = null;
    protected int $position = 0;
    protected bool $active = true;
    protected bool $repeat = false;
    protected ?bool $reportDeviation = false;

    public function getKey(): string { return $this->key; }
    public function getName(): string { return $this->name; }
    public function getNameEn(): ?string { return $this->nameEn; }
    public function getKind(): string { return $this->kind; }
    /** @return list<array{key: string, name: string, nameEn: ?string, active: bool}> */
    public function getOptions(): array { return $this->options ?? []; }
    public function getUnit(): ?string { return $this->unit; }
    public function getHelp(): ?string { return $this->help; }
    public function getHelpEn(): ?string { return $this->helpEn; }
    public function getPosition(): int { return $this->position; }
    public function isActive(): bool { return $this->active; }
    public function isRepeat(): bool { return $this->repeat; }
    public function isReportDeviation(): bool { return (bool) $this->reportDeviation; }
}
