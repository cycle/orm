<?php

declare(strict_types=1);

namespace Cycle\ORM\Heap;

/**
 * Manages set of entities, their states and quick access through indexes.
 */
interface HeapInterface
{
    /**
     * Check if entity known to the heap.
     */
    public function has(object $entity): bool;

    /**
     * Get Node associated with given entity.
     */
    public function get(object $entity): ?Node;

    /**
     * Find an entity that matches the whole key=>value scope. Only indexed entities are found, so NULL does not
     * mean that the heap has no such entity: at least one index must consist of keys of the scope.
     */
    public function find(string $role, array $scope): ?object;

    /**
     * Attach entity to the heap and create index path.
     */
    public function attach(object $entity, Node $node, array $index = []): void;

    /**
     * Detach entity from the Heap.
     */
    public function detach(object $entity): void;

    /**
     * Detach all objects from the heap.
     */
    public function clean(): void;
}
