<?php

declare(strict_types=1);

namespace Cycle\ORM\Collection\Pivoted;

/**
 * Carry information about ordered list of entities and associated pivot context.
 *
 * @template TEntity of object
 * @template TPivot of object|array
 *
 * @implements \IteratorAggregate<array-key, TEntity>
 */
class PivotedStorage implements \IteratorAggregate, \Countable
{
    /** @var TEntity[] */
    private array $elements;

    /**
     * Built on first use: until then, a loaded relation keeps its pivots in {@see $pivots}, a list that takes less
     * than half the memory.
     *
     * @var \SplObjectStorage<TEntity, TPivot>|null
     */
    private ?\SplObjectStorage $context;

    /** @var list<TPivot>|null The pivot of each element, in the order of the elements. */
    private ?array $pivots = null;

    /**
     * @param TEntity[] $elements
     * @param \SplObjectStorage<TEntity, TPivot>|null $context
     */
    public function __construct(array $elements = [], ?\SplObjectStorage $context = null)
    {
        $this->elements = $elements;
        $this->context = $context;
    }

    /**
     * @internal
     *
     * @template E of object
     * @template P of object|array
     *
     * @param list<E> $elements
     * @param list<P> $pivots The pivot of each element, in the same order.
     *
     * @return self<E, P>
     */
    public static function withPivots(array $elements, array $pivots): self
    {
        $storage = new self($elements);
        $storage->pivots = $pivots;

        return $storage;
    }

    /**
     * @return TEntity[]
     */
    public function getElements(): array
    {
        return $this->elements;
    }

    /**
     * @return \Traversable<array-key, TEntity>
     */
    #[\Override]
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->getElements());
    }

    /**
     * @return \SplObjectStorage<TEntity, TPivot>
     */
    public function getContext(): \SplObjectStorage
    {
        return $this->context();
    }

    /**
     * Check if entity belongs to the storage.
     */
    public function has(object $entity): bool
    {
        return \in_array($entity, $this->elements, true);
    }

    /**
     * @param TEntity $entity
     */
    public function hasContext(object $entity): bool
    {
        return $this->context()->offsetExists($entity);
    }

    /**
     * Get entity context.
     *
     * @param TEntity $entity
     *
     * @return TPivot|null
     */
    public function get(object $entity): object|array|null
    {
        $context = $this->context();

        return $context->offsetExists($entity) ? $context->offsetGet($entity) : null;
    }

    /**
     * Get entity context.
     *
     * @param TEntity $entity
     * @param TPivot $pivot
     */
    public function set(object $entity, object|array $pivot): void
    {
        $this->context()->offsetSet($entity, $pivot);
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->elements);
    }

    /**
     * Not {@see getContext()}: a subclass may override it, and the pivots set here must reach the real context.
     *
     * @return \SplObjectStorage<TEntity, TPivot>
     */
    private function context(): \SplObjectStorage
    {
        if ($this->context !== null) {
            return $this->context;
        }

        $this->context = new \SplObjectStorage();
        foreach ($this->pivots ?? [] as $i => $pivot) {
            $this->context->offsetSet($this->elements[$i], $pivot);
        }
        $this->pivots = null;

        return $this->context;
    }
}
