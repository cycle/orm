<?php

declare(strict_types=1);

namespace Cycle\ORM;

/**
 * ORM behavior options.
 */
final class Options
{
    /**
     * @readonly
     * @note will be set to TRUE in the next major version.
     */
    public bool $ignoreUninitializedRelations = false;

    /**
     * @readonly
     * @note will be set to TRUE in the next major version.
     */
    public bool $groupByToDeduplicate = false;

    /**
     * @readonly
     */
    public bool $disposeOnHeapClean = false;

    /**
     * If TRUE, ORM will ignore relations on uninitialized Entity properties.
     * In this case, `unset($entity->relation)` will not change the relation when saving,
     * and it will hydrate it if the relation is loaded in the query.
     *
     * If FALSE, uninitialized properties will be treated as NULL (an empty collection or empty value).
     * `unset($entity->relation)` will lead to a change in the relation
     * (removing the link with another entity or entities).
     */
    public function withIgnoreUninitializedRelations(bool $value): static
    {
        $clone = clone $this;
        $clone->ignoreUninitializedRelations = $value;
        return $clone;
    }

    /**
     * If TRUE, ORM will use GROUP BY to deduplicate entities in Select queries in cases where
     * `limit` and `offset` with JOINs are used.
     *
     * If FALSE, ORM will not use GROUP BY, which may lead wrong results in cases where
     * `limit` and `offset` are used with JOINs.
     */
    public function withGroupByToDeduplicate(bool $value): static
    {
        $clone = clone $this;
        $clone->groupByToDeduplicate = $value;
        return $clone;
    }

    /**
     * If TRUE, `Heap::clean()` disposes of every entity it forgets, through mappers that implement
     * {@see Mapper\DisposingMapperInterface}, so a graph of linked entities is freed at once instead of waiting for
     * the garbage collector. After the clean such an object must not be used as an entity of the ORM, and its field
     * values are not guaranteed. `Heap::destroy()` and `ORM::destroy()` clean the heap the same way. A heap that is
     * cloned or just goes out of scope disposes of nothing.
     *
     * If FALSE, `Heap::clean()` only forgets the entities.
     */
    public function withDisposeOnHeapClean(bool $value): static
    {
        $clone = clone $this;
        $clone->disposeOnHeapClean = $value;
        return $clone;
    }
}
