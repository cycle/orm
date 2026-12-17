<?php

declare(strict_types=1);

namespace Cycle\ORM\Benchmarks;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Iterator;
use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Service\EntityFactoryInterface;
use Tally\Attribute\Before;
use Tally\Attribute\Constant;
use Tally\Attribute\DataProvider;
use Tally\Attribute\Warmup;
use Tally\Meter;

/**
 * The heap alone, without a database. Every row read and every lazy relation looks an entity up in it.
 */
#[Warmup(1)]
final class HeapBench
{
    private const ENTITIES = 1000;
    private const LOOKUPS = 100;
    private const INDEXES = ['id', 'parentId', ['shop', 'number']];

    /** @var list<array{object, Node}> */
    private array $entities = [];

    private Heap $heap;

    public function __construct(
        private readonly Meter $meter,
    ) {}

    /**
     * @return iterable<string, array{int}>
     */
    public static function sizes(): iterable
    {
        yield 'entities-100' => [100];
        yield 'entities-1000' => [1000];
        yield 'entities-10000' => [10000];
    }

    #[Before]
    public function boot(): void
    {
        $this->fill(self::ENTITIES);
    }

    public function benchFindByKey(): void
    {
        for ($i = 0; $i < self::LOOKUPS; ++$i) {
            $this->heap->find('image', ['id' => $i]);
        }
    }

    /**
     * Every new row is looked up before its entity is made.
     */
    public function benchFindMissing(): void
    {
        for ($i = 0; $i < self::LOOKUPS; ++$i) {
            $this->heap->find('image', ['id' => self::ENTITIES + $i]);
        }
    }

    public function benchFindByCompositeKey(): void
    {
        for ($i = 0; $i < self::LOOKUPS; ++$i) {
            $this->heap->find('image', ['shop' => $i % 10, 'number' => $i]);
        }
    }

    /**
     * An index covers only one key of the scope, as of a morphed relation.
     */
    public function benchFindByPartOfScope(): void
    {
        $this->findByPartOfScope();
    }

    public function benchAttach(): void
    {
        $heap = new Heap();
        foreach ($this->entities as [$entity, $node]) {
            $heap->attach($entity, $node, self::INDEXES);
        }
    }

    public function benchDetach(): void
    {
        $this->meter->exclude(fn() => $this->fill(self::ENTITIES));
        foreach ($this->entities as [$entity]) {
            $this->heap->detach($entity);
        }
    }

    /**
     * The cost of a lookup must not depend on the number of entities in the heap.
     */
    #[DataProvider('sizes')]
    #[Constant('entities')]
    public function benchFindByPartOfScopeGrowth(int $entities): void
    {
        $this->meter->exclude(fn() => $this->fill($entities));
        $this->findByPartOfScope();
    }

    /**
     * The rows of a lazy HasMany whose entities are in the heap. The primary key is an array,
     * as `cycle/schema-builder` compiles even a single one.
     */
    #[DataProvider('sizes')]
    #[Constant('entities')]
    public function benchIterateKnownRowsGrowth(int $entities): void
    {
        $iterator = $this->meter->exclude(function () use ($entities): Iterator {
            $this->fill($entities);
            $rows = [];
            for ($i = 0; $i < self::LOOKUPS; ++$i) {
                $rows[] = self::row($i);
            }

            return Iterator::createWithServices(
                $this->heap,
                new Schema(['image' => [SchemaInterface::PRIMARY_KEY => ['id']]]),
                new class implements EntityFactoryInterface {
                    public function make(
                        string $role,
                        array $data = [],
                        int $status = Node::NEW,
                        bool $typecast = false,
                    ): object {
                        throw new \LogicException('Every row must be found in the heap.');
                    }
                },
                'image',
                $rows,
                findInHeap: true,
            );
        });

        foreach ($iterator as $_) {
        }
    }

    /**
     * @return array<non-empty-string, int|string>
     */
    private static function row(int $i): array
    {
        return ['url' => "image-{$i}.png", 'id' => $i, 'parentId' => $i, 'parentType' => 'user', 'shop' => $i % 10, 'number' => $i];
    }

    private function findByPartOfScope(): void
    {
        for ($i = 0; $i < self::LOOKUPS; ++$i) {
            $this->heap->find('image', ['parentId' => $i, 'parentType' => 'user']);
        }
    }

    private function fill(int $entities): void
    {
        $this->heap = new Heap();
        $this->entities = [];
        for ($i = 0; $i < $entities; ++$i) {
            $entity = new \stdClass();
            $node = new Node(Node::MANAGED, self::row($i), 'image');
            $this->entities[] = [$entity, $node];
            $this->heap->attach($entity, $node, self::INDEXES);
        }
    }
}
