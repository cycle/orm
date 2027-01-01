<?php

declare(strict_types=1);

namespace Cycle\ORM\Heap;

use Internal\Destroy\Destroyable;

final class Heap implements HookableHeapInterface, Destroyable, \IteratorAggregate
{
    private const INDEX_KEY_SEPARATOR = ':';

    /** @var \SplObjectStorage<object, Node> */
    private \SplObjectStorage $storage;

    /**
     * Role => index name => an entity under the values of the index keys, one level per key.
     *
     * @var array<string, array<array-key, array|null>>
     */
    private array $paths = [];

    /**
     * The hook of {@see HeapHook::Clean}, the only type there is.
     *
     * @var null|\Closure(object, Node): void
     */
    private ?\Closure $cleanHook = null;

    public function __construct()
    {
        $this->reset();
    }

    #[\Override]
    public function getIterator(): \SplObjectStorage
    {
        return $this->storage;
    }

    #[\Override]
    public function has(object $entity): bool
    {
        return $this->storage->offsetExists($entity);
    }

    #[\Override]
    public function get(object $entity): ?Node
    {
        return $this->storage->offsetExists($entity) ? $this->storage->offsetGet($entity) : null;
    }

    #[\Override]
    public function find(string $role, array $scope): ?object
    {
        if (!\array_key_exists($role, $this->paths) || $this->paths[$role] === []) {
            return null;
        }

        $indexes = $this->paths[$role];
        // The hot path: every row with a simple primary key goes through it.
        if (\count($scope) === 1) {
            return $indexes[\key($scope)][(string) \current($scope)] ?? null;
        }

        $scopeKeys = \array_keys($scope);
        $indexName = \implode(self::INDEX_KEY_SEPARATOR, $scopeKeys);
        if (\array_key_exists($indexName, $indexes)) {
            return self::findInIndex($indexes[$indexName], $scopeKeys, $scope);
        }

        // An index may cover only some keys of the scope, so the node is compared with it. The value of such
        // an index may belong to several entities, of which it keeps the last: a mismatch is not the end.
        foreach ($indexes as $indexName => $index) {
            $indexKeys = \explode(self::INDEX_KEY_SEPARATOR, (string) $indexName);
            if (\array_diff($indexKeys, $scopeKeys) !== []) {
                continue;
            }

            $entity = self::findInIndex($index, $indexKeys, $scope);
            if ($entity === null) {
                continue;
            }

            /** @var Node $node */
            $node = $this->get($entity);
            if (\array_udiff_assoc($scope, $node->getData(), [Node::class, 'compare']) === []) {
                return $entity;
            }
        }
        return null;
    }

    #[\Override]
    public function attach(object $entity, Node $node, array $index = []): void
    {
        $this->storage->offsetSet($entity, $node);
        $role = $node->getRole();

        $state = $node->getState();
        if ($state !== null) {
            $this->eraseIndexes($role, $node->getData(), $entity);
            $data = $state->getData();
        } else {
            $data = $node->getData();
        }

        if ($data === []) {
            return;
        }
        /** @var string|list<string> $key */
        foreach ($index as $key) {
            $compositeKeys = null;
            if (\is_array($key)) {
                switch (\count($key)) {
                    case 0:
                        continue 2;
                    case 1:
                        $indexName = \current($key);
                        break;
                    default:
                        $compositeKeys = $key;
                        $indexName = \implode(self::INDEX_KEY_SEPARATOR, $key);
                }
            } else {
                $indexName = $key;
            }

            $rolePath = &$this->paths[$role][$indexName];

            // composite key
            if ($compositeKeys !== null) {
                foreach ($compositeKeys as $k) {
                    if (!isset($data[$k])) {
                        continue 2;
                    }
                    $value = (string) $data[$k];
                    $rolePath = &$rolePath[$value];
                }
                $rolePath = $entity;
            } else {
                if (!isset($data[$indexName])) {
                    continue;
                }
                $value = (string) $data[$indexName];
                $rolePath[$value] = $entity;
            }
        }
    }

    #[\Override]
    public function detach(object $entity): void
    {
        $node = $this->get($entity);
        if ($node === null) {
            return;
        }

        $role = $node->getRole();

        // erase all the indexes
        $this->eraseIndexes($role, $node->getData(), $entity);
        $state = $node->getState();
        if ($state !== null) {
            $this->eraseIndexes($role, $state->getData(), $entity);
        }

        $this->storage->offsetUnset($entity);
    }

    #[\Override]
    public function clean(): void
    {
        $storage = $this->storage;
        // Emptied before the hook runs: a hook that throws or touches the heap still leaves it clean.
        $this->reset();

        if ($this->cleanHook !== null) {
            foreach ($storage as $entity) {
                /** @var Node $node */
                $node = $storage[$entity];
                ($this->cleanHook)($entity, $node);
            }
        }
    }

    #[\Override]
    public function setHook(HeapHook $type, ?\Closure $hook): ?\Closure
    {
        $previous = $this->cleanHook;
        $this->cleanHook = $hook;
        return $previous;
    }

    /**
     * Cleans the heap, calling the hook as {@see clean()} does, then removes the hook.
     */
    #[\Override]
    public function destroy(): void
    {
        $this->clean();
        $this->cleanHook = null;
    }

    /**
     * A clone starts empty and without hooks: its entities still belong to the original heap.
     */
    public function __clone()
    {
        $this->cleanHook = null;
        $this->reset();
    }

    public function __destruct()
    {
        $this->reset();
    }

    /**
     * @param array|null $index NULL when no entity has had a value for the index yet.
     * @param list<array-key> $keys Keys of the index, in its order.
     */
    private static function findInIndex(?array $index, array $keys, array $scope): ?object
    {
        $result = $index;
        foreach ($keys as $key) {
            $result = $result[(string) $scope[$key]] ?? null;
        }
        /** @var object|null $result */
        return $result;
    }

    private function reset(): void
    {
        $this->paths = [];
        $this->storage = new \SplObjectStorage();
    }

    private function eraseIndexes(string $role, array $data, object $entity): void
    {
        if (!isset($this->paths[$role]) || empty($data)) {
            return;
        }
        foreach ($this->paths[$role] as $index => &$values) {
            if ($values === null || $values === []) {
                continue;
            }
            $keys = \explode(self::INDEX_KEY_SEPARATOR, $index);
            $j = \count($keys) - 1;
            $next = &$values;
            $removeFrom = &$next;
            $removeKey = null;
            // Walk index
            foreach ($keys as $i => $key) {
                $value = isset($data[$key]) ? (string) $data[$key] : null;
                if ($value === null || !isset($next[$value])) {
                    continue 2;
                }
                $removeKey ??= $value;
                // If last key
                if ($i === $j) {
                    if ($next[$value] === $entity) {
                        unset($removeFrom[$removeKey]);
                    }
                    break;
                }
                // Optimization to remove empty arrays
                if (\count($next[$value]) > 1) {
                    $removeFrom = &$next[$value];
                    $removeKey = null;
                }
                $next = &$next[$value];
            }
        }
    }
}
