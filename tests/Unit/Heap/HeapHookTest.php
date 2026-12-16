<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Heap;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Heap\HeapHook;
use Cycle\ORM\Heap\Node;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

final class HeapHookTest
{
    #[Test]
    public function cleanCallsHookForEachEntity(): void
    {
        $heap = new Heap();
        [$first, $firstNode] = $this->attach($heap, 1);
        [$second, $secondNode] = $this->attach($heap, 2);

        $calls = [];
        $heap->setHook(HeapHook::Clean, static function (object $entity, Node $node) use (&$calls): void {
            $calls[] = [$entity, $node];
        });
        $heap->clean();

        Assert::same($calls, [[$first, $firstNode], [$second, $secondNode]]);
    }

    #[Test]
    public function hookRunsOnEmptiedHeap(): void
    {
        $heap = new Heap();
        [$entity] = $this->attach($heap, 1);

        $seen = null;
        $heap->setHook(HeapHook::Clean, static function (object $e) use ($heap, &$seen): void {
            $seen = $heap->has($e);
        });
        $heap->clean();

        Assert::false($seen);
        Assert::false($heap->has($entity));
    }

    #[Test]
    public function throwingHookLeavesHeapClean(): void
    {
        $heap = new Heap();
        [$entity] = $this->attach($heap, 1);
        $heap->setHook(HeapHook::Clean, static fn() => throw new \RuntimeException('hook'));

        Expect::exception(\RuntimeException::class);
        try {
            $heap->clean();
        } finally {
            Assert::false($heap->has($entity));
            Assert::null($heap->find('user', ['id' => 1]));
        }
    }

    #[Test]
    public function setHookReturnsReplacedHook(): void
    {
        $heap = new Heap();
        $first = static function (): void {};
        $second = static function (): void {};

        Assert::null($heap->setHook(HeapHook::Clean, $first));
        Assert::same($heap->setHook(HeapHook::Clean, $second), $first);
        Assert::same($heap->setHook(HeapHook::Clean, null), $second);
    }

    #[Test]
    public function nullRemovesHook(): void
    {
        $heap = new Heap();
        $this->attach($heap, 1);
        $called = false;
        $heap->setHook(HeapHook::Clean, static function () use (&$called): void {
            $called = true;
        });

        $heap->setHook(HeapHook::Clean, null);
        $heap->clean();

        Assert::false($called);
    }

    #[Test]
    public function cloneHasNoHook(): void
    {
        $heap = new Heap();
        $called = false;
        $heap->setHook(HeapHook::Clean, static function () use (&$called): void {
            $called = true;
        });

        $clone = clone $heap;
        $this->attach($clone, 1);
        $clone->clean();

        Assert::false($called);
        Assert::null($clone->setHook(HeapHook::Clean, null));
    }

    #[Test]
    public function destroyCleansThroughHookThenRemovesIt(): void
    {
        $heap = new Heap();
        [$entity] = $this->attach($heap, 1);
        $calls = 0;
        $hook = static function () use (&$calls): void {
            ++$calls;
        };
        $heap->setHook(HeapHook::Clean, $hook);

        $heap->destroy();
        $heap->destroy();

        Assert::same($calls, 1);
        Assert::false($heap->has($entity));
        Assert::null($heap->setHook(HeapHook::Clean, null));
    }

    /**
     * @return array{object, Node}
     */
    private function attach(Heap $heap, int $id): array
    {
        $entity = new \stdClass();
        $node = new Node(Node::MANAGED, ['id' => $id], 'user');
        $heap->attach($entity, $node, ['id']);
        return [$entity, $node];
    }
}
