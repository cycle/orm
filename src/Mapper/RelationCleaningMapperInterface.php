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
     * Unsets the relation properties of an entity the heap forgets. The entity is of any class of the mapper's role,
     * a class passed by the user included, and must not be used with its relations afterwards.
     */
    public function cleanRelations(object $entity): void;
}
