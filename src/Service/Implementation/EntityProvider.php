<?php

declare(strict_types=1);

namespace Cycle\ORM\Service\Implementation;

use Cycle\ORM\Heap\HeapInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Service\EntityProviderInterface;
use Cycle\ORM\Service\RepositoryProviderInterface;

/**
 * @internal
 */
final class EntityProvider implements EntityProviderInterface
{
    public function __construct(
        private HeapInterface $heap,
        private RepositoryProviderInterface $repositoryProvider,
    ) {}

    public function get(string $role, array $scope, bool $load = true): ?object
    {
        $e = $this->heap->find($role, $scope);

        if ($e !== null && $this->isInScope($e, $scope)) {
            return $e;
        }

        if (!$load) {
            return null;
        }

        return $this->repositoryProvider->getRepository($role)->findOne($scope);
    }

    /**
     * The heap may find an entity by an index that covers only a part of the scope, so the rest is compared here.
     * Not in the heap: {@see \Cycle\ORM\Iterator} looks entities up by a whole row, whose values may have changed.
     */
    private function isInScope(object $entity, array $scope): bool
    {
        return \count($scope) === 1
            || \array_udiff_assoc($scope, $this->heap->get($entity)?->getData() ?? [], [Node::class, 'compare']) === [];
    }
}
