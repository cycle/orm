<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper\Proxy;

use Cycle\ORM\EntityProxyInterface;
use Cycle\ORM\Mapper\Proxy\Hydrator\ClassPropertiesExtractor;
use Cycle\ORM\Mapper\Proxy\Hydrator\ClosureHydrator;
use Cycle\ORM\Mapper\Proxy\Hydrator\PropertyMap;
use Cycle\ORM\RelationMap;
use Doctrine\Instantiator\Instantiator;

/**
 * @internal
 */
class ProxyEntityFactory
{
    /**
     * @var string[]
     *
     * @psalm-var class-string[]
     */
    private array $classMap = [];

    /** @var array<class-string, array<string, PropertyMap>> */
    private array $classProperties = [];

    /** @var array<class-string, list<\Closure(object): void>> Unsetters of relation properties, one per scope. */
    private array $relationUnsetters = [];

    private Instantiator $instantiator;
    private \Closure $initializer;

    public function __construct(
        private ClosureHydrator $hydrator,
        private ClassPropertiesExtractor $propertiesExtractor,
    ) {
        $this->instantiator = new Instantiator();
        /**
         * @param array<string, string> $properties
         */
        $this->initializer = static function (object $entity, array $properties): void {
            foreach ($properties as $name) {
                unset($entity->$name);
            }
        };
    }

    /**
     * Creates an empty Entity.
     */
    public function create(
        RelationMap $relMap,
        string $sourceClass,
    ): object {
        $class = \array_key_exists($sourceClass, $this->classMap)
            ? $this->classMap[$sourceClass]
            : $this->defineClass($sourceClass);

        $proxy = $this->instantiator->instantiate($class);
        $proxy->__cycle_orm_rel_map = $relMap;
        $scopes = $this->getEntityProperties($proxy, $relMap);
        $proxy->__cycle_orm_relation_props = $scopes[ClassPropertiesExtractor::KEY_RELATIONS];

        // init
        foreach ($scopes[ClassPropertiesExtractor::KEY_RELATIONS]->getProperties() as $scope => $properties) {
            \Closure::bind($this->initializer, null, $scope === '' ? $class : $scope)($proxy, $properties);
        }

        return $proxy;
    }

    /**
     * Unsets the relation properties of an entity and the state of a proxy. Field values stay, and so does
     * a relation property holding NULL: it links nothing.
     */
    public function dispose(RelationMap $relMap, object $entity): void
    {
        foreach ($this->relationUnsetters[$entity::class] ??= $this->bindRelationUnsetters($relMap, $entity) as $unsetter) {
            $unsetter($entity);
        }
        /**
         * The map leads to every mapper and the database: an entity the user keeps would hold them. It is not set on
         * a proxy already disposed of, where the unset would call `__unset()`, which reads the map.
         *
         * @psalm-suppress NoInterfaceProperties {@see EntityProxyTrait} declares them.
         */
        if ($entity instanceof EntityProxyInterface && isset($entity->__cycle_orm_rel_map)) {
            unset($entity->__cycle_orm_rel_data, $entity->__cycle_orm_rel_map);
        }
    }

    /**
     * Sets an Entity's column values from data.
     *
     * @return object Entity with hydrated data
     */
    public function upgrade(
        RelationMap $relMap,
        object $entity,
        array $data,
    ): object {
        $properties = $this->getEntityProperties($entity, $relMap);

        // new set of data and relations always overwrite entity state
        return $this->hydrator->hydrate(
            $relMap,
            $properties,
            $entity,
            $data,
        );
    }

    /**
     * Get an entity relation column values as array, except primitive columns.
     *
     * @return array array<string, mixed>
     */
    public function extractRelations(RelationMap $relMap, object $entity): array
    {
        if (!\property_exists($entity, '__cycle_orm_rel_data')) {
            return \array_intersect_key($this->entityToArray($entity), $relMap->getRelations());
        }

        /** @var array<string, mixed> $currentData */
        $currentData = $entity->__cycle_orm_rel_data;
        foreach ($relMap->getRelations() as $key => $relation) {
            if (!\array_key_exists($key, $currentData)) {
                $arrayData ??= $this->entityToArray($entity);

                if (\array_key_exists($key, $arrayData)) {
                    $currentData[$key] = $arrayData[$key];
                }
            }
        }

        return $currentData;
    }

    /**
     * Get an entity column values as array, except relations.
     *
     * @return array<string, mixed>
     */
    public function extractData(RelationMap $relMap, object $entity): array
    {
        return \array_diff_key($this->entityToArray($entity), $relMap->getRelations());
    }

    /**
     * @return array<string, mixed>
     */
    private function entityToArray(object $entity): array
    {
        $result = [];
        foreach ((array) $entity as $key => $value) {
            $key = (string) $key;
            $result[$key[0] === "\0" ? \substr($key, \strrpos($key, "\0", 1) + 1) : $key] = $value;
        }

        unset(
            $result['__cycle_orm_rel_map'],
            $result['__cycle_orm_rel_data'],
            $result['__cycle_orm_relation_props'],
        );

        return $result;
    }

    /**
     * @return class-string
     */
    private function defineClass(string $class): string
    {
        if (!\class_exists($class, true)) {
            throw new \RuntimeException(\sprintf(
                'The entity `%s` class does not exist. Proxy factory can not create classless entities.',
                $class,
            ));
        }

        if (\array_key_exists($class, $this->classMap)) {
            return $this->classMap[$class];
        }

        $reflection = new \ReflectionClass($class);
        if ($reflection->isFinal()) {
            throw new \RuntimeException(\sprintf('The entity `%s` class is final and can\'t be extended.', $class));
        }
        /** @var class-string $className */
        $className = "{$class} Cycle ORM Proxy";
        $this->classMap[$class] = $className;

        if (!\class_exists($className, false)) {
            if (\str_contains($className, '\\')) {
                $pos = \strrpos($className, '\\');
                $namespaceStr = \sprintf("namespace %s;\n", \substr($className, 0, $pos));
                $classNameStr = \substr($className, $pos + 1);
            } else {
                $namespaceStr = '';
                $classNameStr = $className;
            }

            /** @see EntityProxyTrait */
            $classStr = <<<PHP
                {$namespaceStr}
                #[\AllowDynamicProperties]
                class {$classNameStr} extends \\{$class} implements \\Cycle\\ORM\\EntityProxyInterface {
                    use \\Cycle\ORM\\Mapper\\Proxy\\EntityProxyTrait;
                }
                PHP;

            eval($classStr);
        }

        return $className;
    }

    /**
     * Binds an unsetter to each scope the relation properties of the entity class are declared in.
     *
     * @return list<\Closure(object): void>
     */
    private function bindRelationUnsetters(RelationMap $relMap, object $entity): array
    {
        $result = [];
        /** @var array<string, list<string>> $scopes */
        $scopes = $this->getEntityProperties($entity, $relMap)[ClassPropertiesExtractor::KEY_RELATIONS]->getProperties();
        foreach ($scopes as $scope => $names) {
            $unsetter = \Closure::bind(static function (object $entity) use ($names): void {
                foreach ($names as $name) {
                    // The unset of a property already unset, as of a lazy relation, would call `__unset()` of the proxy.
                    if (isset($entity->$name)) {
                        unset($entity->$name);
                    }
                }
            }, null, $scope === PropertyMap::PUBLIC_CLASS ? $entity::class : $scope);
            \assert($unsetter !== null);
            $result[] = $unsetter;
        }

        return $result;
    }

    /**
     * Gets property map (primitive fields, relations) for given Entity.
     *
     * @return array<string, PropertyMap>
     * @throws \ReflectionException
     */
    private function getEntityProperties(object $entity, RelationMap $relMap): array
    {
        return $this->classProperties[$entity::class] ??= $this->propertiesExtractor
            ->extract($entity, \array_keys($relMap->getRelations()));
    }
}
