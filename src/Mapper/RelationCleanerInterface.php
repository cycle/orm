<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper;

/**
 * A mapper that can unset the relation properties of its entities, so that `Heap::clean()` frees a graph of linked
 * entities at once instead of leaving it to the garbage collector.
 *
 * @see \Cycle\ORM\Options::withCleanHeapRelations()
 */
interface RelationCleanerInterface
{
    /**
     * Unsets every relation property of an entity the heap forgets. The entity must not be used with its relations
     * afterwards.
     */
    public function cleanRelations(object $entity): void;
}
