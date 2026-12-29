<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper\Proxy\Hydrator;

use Cycle\ORM\EntityProxyInterface;
use Cycle\ORM\Exception\MapperException;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\RelationMap;

/**
 * @internal
 */
class ClosureHydrator
{
    /** @var array<string, \Closure(object, array<string, string>, array): void> Bound setters by class scope */
    private array $setters = [];

    /**
     * @param array<string, PropertyMap> $propertyMaps Array of class properties
     */
    public function hydrate(RelationMap $relMap, array $propertyMaps, object $object, array $data): object
    {
        $isProxy = $object instanceof EntityProxyInterface;

        $fields = $propertyMaps[ClassPropertiesExtractor::KEY_FIELDS];
        $this->setEntityProperties($fields->getProperties(), $fields->getReadonlyProperties(), $object, $data);

        if (!$isProxy) {
            $properties = $propertyMaps[ClassPropertiesExtractor::KEY_RELATIONS]->getProperties();
            if ($properties !== []) {
                $this->setRelationProperties($properties, $relMap, $object, $data);
            }
        }

        foreach ($data as $property => $value) {
            try {
                if (isset($relMap->getRelations()[$property])) {
                    unset($object->{$property});
                }
                // Use @ to try to ignore deprecations
                @$object->{$property} = $value;
            } catch (\Throwable $e) {
                // Proxies may reject extra columns (e.g. unmapped foreign keys).
                if ($e::class !== \TypeError::class && !\property_exists($object, (string) $property)) {
                    continue;
                }

                throw new MapperException(
                    $e::class === \TypeError::class
                        ? "Can't hydrate an entity because property and value types are incompatible."
                        : \sprintf("Can't hydrate property `%s`.", $property),
                    previous: $e,
                );
            }
        }

        return $object;
    }

    /**
     * Map entity properties written from the scope of the declaring class: non-public, readonly and,
     * as of PHP 8.4, with a restricted set visibility
     *
     * @param array<string, array<string, string>> $properties
     * @param array<string, array<string, \ReflectionProperty>> $readonly
     */
    private function setEntityProperties(array $properties, array $readonly, object $object, array &$data): void
    {
        foreach ($properties as $class => $props) {
            if ($class === '') {
                continue;
            }

            ($this->setters[$class] ??= $this->bindSetter($class, $readonly[$class] ?? []))($object, $props, $data);
        }
    }

    /**
     * The readonly properties of a class scope are fixed by the class itself, so the setter of a scope is
     * shared by every entity class that inherits it.
     *
     * @param array<string, \ReflectionProperty> $readonly
     *
     * @return \Closure(object, array<string, string>, array): void
     */
    private function bindSetter(string $class, array $readonly): \Closure
    {
        $setter = \Closure::bind(
            /**
             * @param array<string, string> $props
             */
            static function (object $object, array $props, array &$data) use ($readonly): void {
                foreach ($props as $property) {
                    if (!\array_key_exists($property, $data)) {
                        continue;
                    }

                    // A readonly property keeps its first value: the sync after an insert passes it again,
                    // and a rewrite would fail.
                    if (isset($readonly[$property]) && $readonly[$property]->isInitialized($object)) {
                        unset($data[$property]);
                        continue;
                    }

                    try {
                        // Use @ to try to ignore deprecations
                        @$object->{$property} = $data[$property];
                        unset($data[$property]);
                    } catch (\Throwable $e) {
                        throw new MapperException(
                            $e::class === \TypeError::class
                                ? "Can't hydrate an entity because property and value types are incompatible."
                                : \sprintf("Can't hydrate property `%s`.", $property),
                            previous: $e,
                        );
                    }
                }
            },
            null,
            $class,
        );
        \assert($setter !== null);

        return $setter;
    }

    /**
     * Map private relations of non-proxy entity
     *
     * @param array<string, array<string, string>> $properties
     */
    private function setRelationProperties(array $properties, RelationMap $relMap, object $object, array &$data): void
    {
        $refl = new \ReflectionClass($object);
        /**
         * @param array<string, string> $props
         */
        $setter = static function (object $object, array $props, array &$data) use ($refl, $relMap): void {
            foreach ($props as $property) {
                if (!\array_key_exists($property, $data)) {
                    continue;
                }

                $value = $data[$property];

                if ($value instanceof ReferenceInterface) {
                    $prop = $refl->getProperty($property);

                    if ($prop->hasType()) {
                        // todo: we can cache this
                        /** @var \ReflectionNamedType[] $types */
                        $types = $prop->getType() instanceof \ReflectionUnionType
                            ? $prop->getType()->getTypes()
                            : [$prop->getType()];

                        $relation = $relMap->getRelations()[$property];
                        foreach ($types as $type) {
                            $c = $type->getName();
                            if ($c === 'object' || $c === 'mixed' || $value instanceof $c) {
                                $value = $relation->collect($relation->resolve($value, false)) ?? $value;

                                $object->{$property} = $value;
                                unset($data[$property]);

                                // go to next property
                                continue 2;
                            }
                        }
                        $value = $relation->collect($relation->resolve($value, true));
                    }
                }

                $object->{$property} = $value;
                unset($data[$property]);
            }
        };

        foreach ($properties as $class => $props) {
            if ($class === '') {
                // Hydrate public properties
                $setter($object, $props, $data);
                continue;
            }

            \Closure::bind($setter, null, $class)($object, $props, $data);
        }
    }
}
