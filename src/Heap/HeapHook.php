<?php

declare(strict_types=1);

namespace Cycle\ORM\Heap;

/**
 * A moment of the heap a hook can be set for with {@see HookableHeapInterface::setHook()}.
 */
enum HeapHook
{
    /**
     * Called for each entity {@see HeapInterface::clean()} forgets, after the heap is already empty.
     */
    case Clean;
}
