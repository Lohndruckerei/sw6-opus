<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Service;

use Lohndruckerei\Opus\Core\Content\Log\LogActor;

/**
 * Wer eine Aktion auslöst (Vertrag: actor) und in welcher Sprache Meldungen an ihn gehen.
 */
final class Actor
{
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly ?string $userId = null,
        public readonly bool $german = true,
    ) {
    }

    public static function system(): self
    {
        return new self(LogActor::SYSTEM, 'Automatik');
    }

    /**
     * @return array{type: string, name: string, userId: ?string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'name' => $this->name, 'userId' => $this->userId];
    }
}
