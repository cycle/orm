<?php

declare(strict_types=1);

namespace Cycle\ORM;

use Cycle\ORM\Heap\Node;
use Cycle\ORM\Relation\ActiveRelationInterface;
use Cycle\ORM\Relation\DependencyInterface;
use Cycle\ORM\Relation\RelationInterface;
use Cycle\ORM\Relation\SameRowRelationInterface;
use Cycle\ORM\Relation\ShadowBelongsTo;
use Cycle\ORM\Relation\ShadowHasMany;
use Cycle\ORM\Relation\ToOneRelationInterface;
use Cycle\ORM\Service\EntityFactoryInterface;

/**
 * Manages the position of node in the relation graph and provide access to neighbours.
 *
 * @internal
 *
 * @psalm-import-type RelationSchema from SchemaInterface
 */
final class RelationMap
{
    /** @var array<non-empty-string, ActiveRelationInterface> */
    private array $innerRelations;

    /** @var array<string, DependencyInterface> */
    private array $dependencies = [];

    /** @var array<string, RelationInterface> */
    private array $slaves = [];

    /** @var array<non-empty-string, SameRowRelationInterface> */
    private array $embedded = [];

    /** @var array<non-empty-string, ToOneRelationInterface> */
    private array $toOneRelations = [];

    /**
     * @param array<non-empty-string, ActiveRelationInterface> $innerRelations
     */
    private function __construct(
        array $innerRelations,
        array $outerRelations,
        private readonly bool $resolveFromHeap,
    ) {
        $this->innerRelations = $innerRelations;

        foreach ($innerRelations as $name => $relation) {
            if ($relation instanceof ToOneRelationInterface) {
                $this->toOneRelations[$name] = $relation;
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
     * @param bool $resolveFromHeap Whether {@see init()} takes lazy to-one relations from the heap by default.
     */
    public static function build(ORMInterface $orm, string $role, bool $resolveFromHeap = false): self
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

        /** @var array<non-empty-string, ActiveRelationInterface> $relations */
        $result = new self($relations, $outerRelations, $resolveFromHeap);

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
     *
     * @param bool|null $resolveFromHeap Whether a to-one relation missing from the data is set to its entity
     *        when the heap has it, instead of a reference. NULL: as the map was built.
     */
    public function init(
        EntityFactoryInterface $factory,
        Node $node,
        array $data,
        ?bool $resolveFromHeap = null,
    ): array {
        $resolveFromHeap ??= $this->resolveFromHeap;

        foreach ($this->innerRelations as $name => $relation) {
            if (!\array_key_exists($name, $data)) {
                if ($node->hasRelation($name)) {
                    continue;
                }

                $reference = $relation->initReference($node);
                // An entity already in the heap is set as eager loading sets it, and the reference is dropped.
                $data[$name] = $resolveFromHeap && isset($this->toOneRelations[$name]) && !$reference->hasValue()
                    ? $this->toOneRelations[$name]->resolve($reference, false) ?? $reference
                    : $reference;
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

    /**
     * @param RelationSchema $relationSchema
     */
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
