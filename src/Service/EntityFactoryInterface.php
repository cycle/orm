<?php

declare(strict_types=1);

namespace Cycle\ORM\Service;

use Cycle\ORM\Exception\MapperException;
use Cycle\ORM\Heap\Node;

interface EntityFactoryInterface
{
    /**
     * Create new entity based on given role and input data.
     *
     * The data is trusted: the `@role` key, relation keys and the STI discriminator decide the type
     * of the entity and the graph of related entities it builds. Never pass raw request data.
     *
     * @template T
     *
     * @param non-empty-string|class-string<T> $role Entity role.
     * @param array<non-empty-string, mixed> $data Entity data.
     * @param bool $typecast Indicates that data is raw, and typecasting should be applied.
     *
     * @return T
     * @throws MapperException
     *
     * @psalm-taint-sink extract $data
     */
    public function make(string $role, array $data = [], int $status = Node::NEW, bool $typecast = false): object;
}
