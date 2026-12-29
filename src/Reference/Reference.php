<?php

declare(strict_types=1);

namespace Cycle\ORM\Reference;

class Reference implements ReferenceInterface
{
    private bool $loaded = false;
    private mixed $value;

    public function __construct(
        protected string $role,
        protected array $scope,
    ) {}

    #[\Override]
    final public function getRole(): string
    {
        return $this->role;
    }

    #[\Override]
    final public function getScope(): array
    {
        return $this->scope;
    }

    #[\Override]
    final public function hasValue(): bool
    {
        return $this->loaded;
    }

    #[\Override]
    final public function setValue(mixed $value): void
    {
        $this->loaded = true;
        $this->value = $value;
    }

    #[\Override]
    final public function getValue(): mixed
    {
        return $this->value;
    }
}
