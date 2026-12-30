<?php

declare(strict_types=1);

namespace Cycle\ORM\Relation;

use Cycle\ORM\Reference\ReferenceInterface;

/**
 * A relation to a single entity. The heap alone can resolve its reference, unlike one of a collection:
 * the heap does not know whether it holds all of the items.
 *
 * @internal
 */
interface ToOneRelationInterface extends ActiveRelationInterface
{
    /**
     * @param bool $load If false, the entity is only searched in the heap, and NULL means it is not there.
     */
    #[\Override]
    public function resolve(ReferenceInterface $reference, bool $load): ?object;
}
