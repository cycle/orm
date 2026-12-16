<?php

declare(strict_types=1);

namespace Cycle\ORM;

use Cycle\ORM\Heap\HeapInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Reference\EmptyReference;
use Cycle\ORM\Relation\ActiveRelationInterface;
use Cycle\ORM\Relation\BelongsTo;
use Cycle\ORM\Relation\DependencyInterface;
use Cycle\ORM\Relation\Embedded;
use Cycle\ORM\Relation\HasOne;
use Cycle\ORM\Relation\RefersTo;
use Cycle\ORM\Relation\RelationInterface;
use Cycle\ORM\Relation\SameRowRelationInterface;
use Cycle\ORM\Relation\ShadowBelongsTo;
use Cycle\ORM\Relation\ShadowHasMany;
use Cycle\ORM\Service\EntityFactoryInterface;

/**
 * Manages the position of node in the relation graph and provide access to neighbours.
 *
 * @internal
 */
final class RelationMap
{
    /** @var array<non-empty-string, ActiveRelationInterface> */
    private array $innerRelations;

    /** @var array<non-empty-string, DependencyInterface> */
    private array $dependencies = [];

    /** @var array<non-empty-string, RelationInterface> */
    private array $slaves = [];

    /** @var array<non-empty-string, SameRowRelationInterface> */
    private array $embedded = [];

    /**
     * Relations whose reference resolves to a single entity, so it can be taken from the heap by its scope.
     * A collection cannot: the heap does not know whether it holds all of its items.
     * Empty unless {@see Options::$resolveRelationsFromHeap} gave a heap.
     *
     * @var array<array-key, true>
     */
    private array $toOne = [];

    private function __construct(
        array $innerRelations,
        array $outerRelations,
        private readonly ?HeapInterface $heap = null,
    ) {
        $this->innerRelations = $innerRelations;

        foreach ($innerRelations as $name => $relation) {
            if ($heap !== null && ($relation instanceof BelongsTo || $relation instanceof RefersTo
                || $relation instanceof HasOne || $relation instanceof Embedded)) {
                $this->toOne[$name] = true;
            }

            if ($relation instanceof DependencyInterface) {
                $this->dependencies[$name] = $relation;
            } elseif ($relation instanceof SameRowRelationInterface) {
                $this->embedded[$name] = $relation;
            } else {
                $this->slaves[$name] = $relation;
            }
        }
    }

    /**
     * @param HeapInterface|null $heap The heap to take lazy to-one relations from, if any.
     */
    public static function build(OrmInterface $orm, string $role, ?HeapInterface $heap = null): self
    {
        $factory = $orm->getFactory();
        $schema = $orm->getSchema();

        $outerRelations = $schema->getOuterRelations($role);
        $innerRelations = $schema->getInnerRelations($role);

        // Build relations
        $relations = [];
        foreach ($innerRelations as $relName => $relSchema) {
            $relations[$relName] = $factory->relation($orm, $schema, $role, $relName);
        }

        // add Parent's relations
        $parent = $schema->define($role, SchemaInterface::PARENT);
        while ($parent !== null) {
            foreach ($schema->getInnerRelations($parent) as $relName => $relSchema) {
                if (isset($relations[$relName])) {
                    continue;
                }
                $relations[$relName] = $factory->relation($orm, $schema, $parent, $relName);
            }

            $outerRelations += $schema->getOuterRelations($parent);
            $parent = $schema->define($parent, SchemaInterface::PARENT);
        }

        $result = new self($relations, $outerRelations, $heap);

        foreach ($outerRelations as $outerRole => $relations) {
            foreach ($relations as $container => $relationSchema) {
                $result->registerOuterRelation($outerRole, $container, $relationSchema);
            }
        }
        return $result;
    }

    public function hasDependencies(): bool
    {
        return $this->dependencies !== [];
    }

    public function hasSlaves(): bool
    {
        return $this->slaves !== [];
    }

    public function hasEmbedded(): bool
    {
        return $this->embedded !== [];
    }

    /**
     * Init relation data in entity data and entity state.
     */
    public function init(EntityFactoryInterface $factory, Node $node, array $data): array
    {
        foreach ($this->innerRelations as $name => $relation) {
            if (!\array_key_exists($name, $data)) {
                if ($node->hasRelation($name)) {
                    continue;
                }

                $reference = $relation->initReference($node);
                $data[$name] = $reference;
                // A to-one entity already in the heap is set as eager loading sets it, and the reference is dropped.
                // The lookup is the one `resolve($reference, false)` makes, without its calls.
                if (isset($this->toOne[$name]) && !$reference->hasValue() && !$reference instanceof EmptyReference) {
                    \assert($this->heap !== null);
                    $data[$name] = $this->heap->find($reference->getRole(), $reference->getScope()) ?? $reference;
                }
                $node->setRelation($name, $data[$name]);
                continue;
            }

            $item = $data[$name];
            if (\is_object($item) || $item === null) {
                // cyclic initialization
                $node->setRelation($name, $item);
                continue;
            }

            // init relation for the entity and for state and the same time
            $data[$name] = $relation->init($factory, $node, $item);
        }

        return $data;
    }

    /**
     * @return RelationInterface[]
     */
    public function getSlaves(): array
    {
        return $this->slaves;
    }

    /**
     * @return array<string, DependencyInterface>
     */
    public function getMasters(): array
    {
        return $this->dependencies;
    }

    /**
     * @return SameRowRelationInterface[]
     */
    public function getEmbedded(): array
    {
        return $this->embedded;
    }

    /**
     * @return array<non-empty-string, ActiveRelationInterface>
     */
    public function getRelations(): array
    {
        return $this->innerRelations;
    }

    private function registerOuterRelation(string $role, string $container, array $relationSchema): void
    {
        // todo: it better to check instanceOf \Cycle\ORM\Relation\DependencyInterface instead of int
        $relationType = $relationSchema[Relation::TYPE];
        // skip dependencies
        if ($relationType === Relation::BELONGS_TO || $relationType === Relation::REFERS_TO) {
            return;
        }
        if ($relationType === Relation::MANY_TO_MANY) {
            $handshaked = \is_string($relationSchema[Relation::SCHEMA][Relation::INVERSION] ?? null);
            // Create ShadowHasMany
            if (!$handshaked) {
                $relation = new ShadowHasMany(
                    $role . '.' . $container . ':' . $relationSchema[Relation::TARGET],
                    $relationSchema[Relation::SCHEMA][Relation::THROUGH_ENTITY],
                    (array) $relationSchema[Relation::SCHEMA][Relation::OUTER_KEY],
                    (array) $relationSchema[Relation::SCHEMA][Relation::THROUGH_OUTER_KEY],
                );
                $this->slaves[$relation->getName()] = $relation;
            }
            return;
        }
        if ($relationType === Relation::MORPHED_HAS_ONE || $relationType === Relation::MORPHED_HAS_MANY) {
            // todo: find morphed collisions, decide handshake
            $relation = new ShadowBelongsTo('~morphed~' . $container, $role, $relationSchema);
            $this->dependencies[$relation->getName()] ??= $relation;
            return;
        }

        /** @see Tests\Functional\Driver\Common\Integration\Issue489\CaseTest */
        // if (isset($relationSchema[Relation::SCHEMA][Relation::INVERSION])) {
        //     // handshaked relation, skip
        //     return;
        // }

        $relation = new ShadowBelongsTo($container, $role, $relationSchema);
        $this->dependencies[$relation->getName()] = $relation;
    }
}
