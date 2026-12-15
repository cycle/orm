<?php

declare(strict_types=1);

namespace Cycle\ORM\Relation;

use Cycle\ORM\Heap\HeapInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation\Traits\HasSomeTrait;
use Cycle\ORM\Relation\Traits\ToOneTrait;
use Cycle\ORM\Service\EntityProviderInterface;
use Cycle\ORM\Transaction\Pool;
use Cycle\ORM\Transaction\Tuple;

/**
 * Provides the ability to own and forward context values to child entity.
 *
 * @internal
 */
class HasOne extends AbstractRelation
{
    use HasSomeTrait;
    use ToOneTrait;

    private HeapInterface $heap;

    public function __construct(ORMInterface $orm, string $role, string $name, string $target, array $schema)
    {
        $this->entityProvider = $orm->getService(EntityProviderInterface::class);
        $this->heap = $orm->getHeap();

        parent::__construct($orm, $role, $name, $target, $schema);
    }

    public function prepare(Pool $pool, Tuple $tuple, mixed $related, bool $load = true): void
    {
        $node = $tuple->node;
        $original = $node->getRelation($this->getName());
        $tuple->state->setRelation($this->getName(), $related);

        if ($original !== null && !$load && $this->isSameChild($original, $related, $node)) {
            if (!$original instanceof ReferenceInterface && $this->heap->get($original) !== null) {
                // The reference points to the child in the node, which the heap still holds: store its changes.
                $related->setValue($original);
                $related = $original;
                $tuple->state->setRelation($this->getName(), $related);
            }
            $original = $related instanceof ReferenceInterface ? $this->resolve($related, false) : $related;
            if ($original === null) {
                // not found in heap
                $node->setRelation($this->getName(), $related);
                $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);
                return;
            }
            $node->setRelation($this->getName(), $original);
        } elseif ($original instanceof ReferenceInterface) {
            $original = $this->resolve($original, true);
            $node->setRelation($this->getName(), $original);
        }

        if ($related instanceof ReferenceInterface) {
            $related = $this->resolve($related, true);
            $tuple->state->setRelation($this->getName(), $related);
        } elseif (SpecialValue::isNotSet($related)) {
            $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);
            return;
        }

        if ($related === null) {
            $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);
            if ($original === null) {
                return;
            }
            $this->deleteChild($pool, $tuple, $original);
            return;
        }
        $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_PROCESS);

        $rTuple = $pool->attachStore($related, true);
        $this->assertValid($rTuple->node);

        if ($original !== null && $original !== $related) {
            $this->deleteChild($pool, $tuple, $original);
        }
    }

    public function queue(Pool $pool, Tuple $tuple): void
    {
        if ($tuple->task !== Tuple::TASK_STORE) {
            return;
        }
        $related = $tuple->state->getRelation($this->getName());
        $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);

        if ($related instanceof ReferenceInterface && !$related->hasValue()) {
            return;
        }

        $rTuple = $pool->offsetGet($related);
        $this->applyChanges($tuple, $rTuple);
        $rTuple->state->setRelationStatus($this->getTargetRelationName(), RelationInterface::STATUS_RESOLVED);
    }

    /**
     * A driver may return the parent key as a string, as SQL Server does, unlike a reference built by hand:
     * integers and strings are compared as strings, as the heap indexes them, so `'1e2'` and `'100'` still differ.
     * Other values must be identical: a miss only costs the usual path.
     */
    private static function isSameKey(mixed $a, mixed $b): bool
    {
        return (\is_int($a) || \is_string($a)) && (\is_int($b) || \is_string($b))
            ? (string) $a === (string) $b
            : $a === $b;
    }

    /**
     * The node holds the child entity instead of its reference after eager loading: the child may have left the heap
     * since, so the reference assigned is compared with the parent keys, not loaded.
     */
    private function isSameChild(mixed $original, mixed $related, Node $node): bool
    {
        if ($original instanceof ReferenceInterface) {
            return $this->compareReferences($original, $related);
        }

        // A reference with a value, an empty one included, resolves without a query, so it takes the usual path,
        // as does one to another role, which the usual path rejects.
        if (!$related instanceof ReferenceInterface || $related->hasValue() || $related->getRole() !== $this->target) {
            return false;
        }

        $scope = $this->getReferenceScope($node);
        if ($scope === null || $scope === []) {
            return false;
        }

        $relatedScope = $related->getScope();
        if (\count($relatedScope) !== \count($scope)) {
            return false;
        }

        foreach ($scope as $key => $value) {
            if (!\array_key_exists($key, $relatedScope) || !self::isSameKey($value, $relatedScope[$key])) {
                return false;
            }
        }

        return true;
    }
}
