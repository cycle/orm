<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper;

use Cycle\ORM\MapperInterface;

/**
 * A mapper that can unset the relation properties of its entities, so that `Heap::clean()` frees a graph of linked
 * entities at once instead of leaving it to the garbage collector.
 *
 * @see \Cycle\ORM\Options::withCleanHeapRelations()
 */
interface RelationCleaningMapperInterface extends MapperInterface
{
    /**
     * Gives what unsets the relation properties of an entity of the mapper's role, or NULL if the role has no
     * relations. An ORM asks once and calls the cleaner for every entity the heap forgets, so it has to accept each
     * class of the role, a class passed by the user included. The entity must not be used with its relations
     * afterwards.
     *
     * @return null|\Closure(object): void
     */
    public function getRelationCleaner(): ?\Closure;
}
