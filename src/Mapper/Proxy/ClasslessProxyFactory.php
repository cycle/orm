<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper\Proxy;

use Cycle\ORM\EntityProxyInterface;
use Cycle\ORM\RelationMap;

/**
 * @internal
 */
class ClasslessProxyFactory
{
    /** @var array<non-empty-string, class-string> */
    private array $classMap = [];

    /** @var array<class-string, \Closure(object, RelationMap): void> Unsetters of relation properties. */
    private array $relationUnsetters = [];

    private RelationMap $emptyRelationMap;

    public function __construct()
    {
        $this->emptyRelationMap = RelationMap::empty();
    }

    /**
     * Create empty entity
     *
     * @param non-empty-string $role
     * @param array<non-empty-string, mixed> $data
     */
    public function create(
        RelationMap $relMap,
        string $role,
        array $data,
    ): object {
        $class = $this->defineClass($role, $relMap, $data);
        $proxy = new $class();
        $proxy->__cycle_orm_rel_map = $relMap;
        return $proxy;
    }

    public function upgrade(
        object $entity,
        array $data,
    ): object {
        foreach ($data as $key => $value) {
            $entity->$key = $value;
        }
        return $entity;
    }

    /**
     * Unsets the relation properties of an entity and empties the state of a proxy. Field values stay.
     */
    public function dispose(RelationMap $relMap, object $entity): void
    {
        ($this->relationUnsetters[$entity::class] ??= $this->bindRelationUnsetter($entity::class))($entity, $relMap);
        if ($entity instanceof EntityProxyInterface) {
            /** @psalm-suppress NoInterfaceProperties {@see ClasslessProxyTrait} declares it. */
            $entity->__cycle_orm_rel_data = [];
            /**
             * The map of the role leads to every mapper and the database: an entity the user keeps would hold them.
             *
             * @psalm-suppress NoInterfaceProperties
             */
            $entity->__cycle_orm_rel_map = $this->emptyRelationMap;
        }
    }

    public function extractRelations(RelationMap $relMap, object $entity): array
    {
        if (!\property_exists($entity, '__cycle_orm_rel_data')) {
            return \array_intersect_key($this->entityToArray($entity), $relMap->getRelations());
        }
        $currentData = $entity->__cycle_orm_rel_data;
        foreach ($relMap->getRelations() as $key => $relation) {
            if (!\array_key_exists($key, $currentData)) {
                $arrayData ??= $this->entityToArray($entity);
                $currentData[$key] = $arrayData[$key];
            }
        }
        return $currentData;
    }

    public function extractData(RelationMap $relMap, object $entity): array
    {
        return \array_diff_key($this->entityToArray($entity), $relMap->getRelations());
    }

    public function entityToArray(object $entity): array
    {
        $result = [];
        foreach ((array) $entity as $key => $value) {
            $result[$key[0] === "\0" ? \substr($key, \strrpos($key, "\0", 1) + 1) : $key] = $value;
        }
        $relations = $result['__cycle_orm_rel_data'] ?? [];
        unset($result['__cycle_orm_rel_map'], $result['__cycle_orm_rel_data']);
        return $relations + $result;
    }

    /**
     * Binds an unsetter to the entity class: a proxy declares its relations private.
     *
     * @param class-string $class
     *
     * @return \Closure(object, RelationMap): void
     */
    private function bindRelationUnsetter(string $class): \Closure
    {
        $unsetter = static function (object $entity, RelationMap $relMap): void {
            foreach ($relMap->getRelations() as $name => $_) {
                unset($entity->$name);
            }
        };
        // PHP refuses the scope of an internal class, such as `stdClass`.
        if ((new \ReflectionClass($class))->isInternal()) {
            return $unsetter;
        }

        $unsetter = \Closure::bind($unsetter, null, $class);
        \assert($unsetter !== null);
        return $unsetter;
    }

    /**
     * @param non-empty-string $role
     * @param array<non-empty-string, mixed> $fields
     *
     * @return class-string
     */
    private function defineClass(string $role, RelationMap $relMap, array $fields): string
    {
        if (\array_key_exists($role, $this->classMap)) {
            return $this->classMap[$role];
        }
        $i = 0;
        do {
            $className = "Classless {$role} {$i} Cycle ORM Proxy";
            $namespace = 'Cycle\\ORM\\ClasslessProxy';
            $class = $namespace . '\\' . $className;
            ++$i;
        } while (\class_exists($class, false));

        $properties = [];
        // Generate properties
        foreach ($fields as $field) {
            $properties[] = "public \${$field};";
        }
        foreach ($relMap->getRelations() as $field => $relation) {
            $properties[] = "private \${$field};";
        }
        $properties = \implode("\n    ", $properties);

        $this->classMap[$role] = $class;
        /** @see ClasslessProxyTrait */
        $classStr = <<<PHP
            namespace {$namespace};
            class {$className} implements \\Cycle\\ORM\\EntityProxyInterface {
                use \\Cycle\ORM\\Mapper\\Proxy\\ClasslessProxyTrait;

                {$properties}
            }
            PHP;
        eval($classStr);
        return $class;
    }
}
