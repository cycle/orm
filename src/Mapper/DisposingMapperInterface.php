<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper;

use Cycle\ORM\MapperInterface;

/**
 * A mapper that can take an entity out of the graph it is linked into, so that `Heap::clean()` frees the graph at
 * once instead of leaving it to the garbage collector.
 *
 * @see \Cycle\ORM\Options::withDisposeOnHeapClean()
 */
interface DisposingMapperInterface extends MapperInterface
{
    /**
     * Makes an entity the heap forgets release the entities and the ORM services it holds. The entity is of any
     * class of the mapper's role, a class passed by the user included.
     *
     * The object must not be used as an entity of the ORM afterwards. Whether its fields keep their values is up to
     * the mapper.
     */
    public function dispose(object $entity): void;
}
