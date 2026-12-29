<?php

declare(strict_types=1);

namespace Cycle\ORM;

use Cycle\ORM\Heap\HeapInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Select\LoaderInterface;
use Cycle\ORM\Service\EntityFactoryInterface;
use IteratorAggregate;

/**
 * Iterates over given data-set and instantiates objects.
 *
 * @template-covariant TEntity
 *
 * @template-implements IteratorAggregate<array-key|array, TEntity>
 */
final class Iterator implements \IteratorAggregate
{
    /**
     * @param iterable<array-key, array> $source
     */
    private function __construct(
        private string $role,
        private HeapInterface $heap,
        private SchemaInterface $schema,
        private EntityFactoryInterface $entityFactory,
        private iterable $source,
        private bool $findInHeap = false,
        private bool $typecast = false,
    ) {}

    /**
     * @template TE of object
     *
     * @param class-string<TE>|string $class
     * @param iterable<array-key, array> $source
     *
     * @return self<TE>
     */
    public static function createWithOrm(
        ORMInterface $orm,
        string $class,
        iterable $source,
        bool $findInHeap = false,
        bool $typecast = false,
    ): self {
        return new self(
            $orm->resolveRole($class),
            $orm->getHeap(),
            $orm->getSchema(),
            $orm->getService(EntityFactoryInterface::class),
            $source,
            $findInHeap,
            $typecast,
        );
    }

    /**
     * @param non-empty-string $role
     * @param iterable<array-key, array> $source
     *
     * @return self<object>
     */
    public static function createWithServices(
        HeapInterface $heap,
        SchemaInterface $schema,
        EntityFactoryInterface $entityProvider,
        string $role,
        iterable $source,
        bool $findInHeap = false,
        bool $typecast = false,
    ): self {
        return new self(
            $role,
            $heap,
            $schema,
            $entityProvider,
            $source,
            $findInHeap,
            $typecast,
        );
    }

    /**
     * Generate entities using incoming data stream. Pivoted data would be
     * returned as key value if set.
     *
     * @return \Generator<array-key|array, TEntity, mixed, void>
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        foreach ($this->source as $index => $data) {
            // through-like relations
            if (isset($data['@'])) {
                $index = $data;
                unset($index['@']);
                /** @var array $data */
                $data = $data['@'];
            }

            // get role from joined table inheritance
            /** @var non-empty-string $role */
            $role = $data[LoaderInterface::ROLE_KEY] ?? $this->role;

            // add pipeline filter support?

            yield $index => $this->getEntity($data, $role);
        }
    }

    /**
     * @param non-empty-string $role
     *
     * @return TEntity
     */
    private function getEntity(array $data, string $role): object
    {
        if ($this->findInHeap) {
            /** @var non-empty-string|non-empty-array<non-empty-string> $pk */
            $pk = $this->schema->define($role, SchemaInterface::PRIMARY_KEY);
            if (\is_array($pk)) {
                $ids = [];
                foreach ($pk as $key) {
                    if (!isset($data[$key])) {
                        $ids = [];
                        break;
                    }
                    $ids[$key] = $data[$key];
                }
                $e = $this->heap->find($role, $ids);
            } elseif (isset($data[$pk])) {
                $e = $this->heap->find($role, [$pk => $data[$pk]]);
            }
        }

        /** @var TEntity */
        return $e ?? $this->entityFactory->make($role, $data, Node::MANAGED, typecast: $this->typecast);
    }
}
