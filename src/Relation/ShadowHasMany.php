<?php

declare(strict_types=1);

namespace Cycle\ORM\Relation;

use Cycle\ORM\Heap\State;
use Cycle\ORM\Transaction\Pool;
use Cycle\ORM\Transaction\Tuple;

/**
 * @internal
 */
class ShadowHasMany implements ReversedRelationInterface, DependencyInterface
{
    private string $targetContainer;

    /**
     * @param non-empty-string $name
     * @param list<non-empty-string> $innerKeys
     * @param list<non-empty-string> $outerKeys
     */
    public function __construct(
        private string $name,
        private string $target,
        private array $innerKeys,
        private array $outerKeys,
    ) {
        $this->targetContainer = $name . ':' . $target;
    }

    /**
     * @return list<non-empty-string>
     */
    #[\Override]
    public function getInnerKeys(): array
    {
        return $this->innerKeys;
    }

    #[\Override]
    public function prepare(Pool $pool, Tuple $tuple, mixed $related, bool $load = true): void
    {
        $value = $tuple->state->getRelation($this->getName());
        $tuple->state->setRelation($this->getName(), $value ?? []);
        $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_PROCESS);
    }

    #[\Override]
    public function queue(Pool $pool, Tuple $tuple): void
    {
        if ($tuple->status <= Tuple::STATUS_WAITED) {
            return;
        }
        $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);

        /** @var array<array-key, object> $related Pivots sent by {@see ManyToMany::newLink()} */
        $related = $tuple->state->getRelation($this->getName());

        if (\count($related) === 0) {
            return;
        }

        foreach ($related as $item) {
            $rTuple = $pool->offsetGet($item);
            \assert($rTuple !== null);
            $this->applyChanges($tuple->state, $rTuple->state);
            $rTuple->state->setRelationStatus($this->targetContainer, RelationInterface::STATUS_RESOLVED);
        }
    }

    /**
     * @return non-empty-string
     */
    #[\Override]
    public function getName(): string
    {
        return $this->name;
    }

    #[\Override]
    public function getTarget(): string
    {
        return $this->target;
    }

    #[\Override]
    public function isCascade(): bool
    {
        return true;
    }

    private function applyChanges(State $from, State $to): void
    {
        foreach ($this->innerKeys as $i => $innerKey) {
            $to->register($this->outerKeys[$i], $from->getValue($innerKey));
        }
    }
}
