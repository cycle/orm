<?php

declare(strict_types=1);

namespace Cycle\ORM\Reference;

use Cycle\ORM\Relation\ActiveRelationInterface;

final class Promise implements ReferenceInterface
{
    public function __construct(
        private ActiveRelationInterface $relation,
        private ReferenceInterface $origin,
    ) {}

    public function fetch(): object|iterable|null
    {
        if (!$this->origin->hasValue()) {
            $this->resolve();
        }
        return $this->relation->collect($this->origin->getValue());
    }

    public function resolve(): void
    {
        $this->relation->resolve($this->origin, true);
    }

    #[\Override]
    public function getRole(): string
    {
        return $this->origin->getRole();
    }

    #[\Override]
    public function getScope(): array
    {
        return $this->origin->getScope();
    }

    #[\Override]
    public function hasValue(): bool
    {
        return $this->origin->hasValue();
    }

    #[\Override]
    public function setValue(mixed $value): void
    {
        $this->origin->setValue($value);
    }

    #[\Override]
    public function getValue(): mixed
    {
        return $this->origin->getValue();
    }
}
