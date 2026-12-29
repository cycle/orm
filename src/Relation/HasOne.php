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
class HasOne extends AbstractRelation implements ToOneRelationInterface
{
    use HasSomeTrait;
    use ToOneTrait;

    private HeapInterface $heap;

    /**
     * @param non-empty-string $target
     */
    public function __construct(ORMInterface $orm, string $role, string $name, string $target, array $schema)
    {
        $this->entityProvider = $orm->getService(EntityProviderInterface::class);
        $this->heap = $orm->getHeap();

        parent::__construct($orm, $role, $name, $target, $schema);
    }

    #[\Override]
    public function prepare(Pool $pool, Tuple $tuple, mixed $related, bool $load = true): void
    {
        $node = $tuple->node;
        $original = $node->getRelation($this->getName());
        $tuple->state->setRelation($this->getName(), $related);

        if ($original instanceof ReferenceInterface) {
            $same = !$load && $this->compareReferences($original, $related);
            if (!$same) {
                $original = $this->resolve($original, true);
                $node->setRelation($this->getName(), $original);
            }
        } else {
            $same = \is_object($original) && !$load && $this->isSameChild($related, $node);
            if ($same && $this->heap->get($original) !== null) {
                // The reference points to the child in the node, which the heap still holds: store its changes.
                \assert($related instanceof ReferenceInterface);
                $related->setValue($original);
                $related = $original;
                $tuple->state->setRelation($this->getName(), $related);
            }
        }

        if ($same) {
            $original = $related instanceof ReferenceInterface ? $this->resolve($related, false) : $related;
            if ($original === null) {
                // not found in heap
                $node->setRelation($this->getName(), $related);
                $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);
                return;
            }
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

    #[\Override]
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
     * The node holds the child entity instead of its reference after eager loading or once it was taken from the
     * heap: the child may have left the heap since, so the reference assigned is compared with the parent keys,
     * not loaded.
     */
    private function isSameChild(mixed $related, Node $node): bool
    {
        // A reference with a value, an empty one included, resolves without a query, so it takes the usual path,
        // as does one to another role, which the usual path rejects.
        if (!$related instanceof ReferenceInterface || $related->hasValue() || $related->getRole() !== $this->target) {
            return false;
        }

        $scope = $this->getReferenceScope($node);

        return $scope !== null && $scope !== [] && self::isSameScope($scope, $related->getScope());
    }
}
