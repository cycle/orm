<?php

declare(strict_types=1);

namespace Cycle\ORM\Reference;

final class EmptyReference implements ReferenceInterface
{
    public function __construct(
        private string $role,
        private mixed $value,
    ) {}

    #[\Override]
    public function getRole(): string
    {
        return $this->role;
    }

    #[\Override]
    public function getScope(): array
    {
        throw new \RuntimeException();
    }

    #[\Override]
    public function hasValue(): bool
    {
        return true;
    }

    #[\Override]
    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }

    #[\Override]
    public function getValue(): mixed
    {
        return $this->value;
    }
}
