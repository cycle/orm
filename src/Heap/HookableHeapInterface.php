<?php

declare(strict_types=1);

namespace Cycle\ORM\Heap;

/**
 * A heap that calls a hook at the moments listed in {@see HeapHook}.
 */
interface HookableHeapInterface extends HeapInterface
{
    /**
     * Sets the hook of the type, replacing the previous one; NULL removes it. A clone of the heap has no hooks.
     *
     * @param null|\Closure(object, Node): void $hook
     *
     * @return null|\Closure(object, Node): void The replaced hook, to call it from the new one if both are needed.
     */
    public function setHook(HeapHook $type, ?\Closure $hook): ?\Closure;
}
