<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper\Proxy\Hydrator;

/**
 * @internal
 */
class ClassPropertiesExtractor
{
    public const KEY_FIELDS = 'class';
    public const KEY_RELATIONS = 'relations';

    /**
     * Extract all properties from given class
     *
     * @param class-string|object $objectOrClass
     * @param string[] $relations
     *
     * @return array<string, PropertyMap>
     * @throws \ReflectionException
     */
    public function extract(string|object $objectOrClass, array $relations): array
    {
        $classProperties = [];
        $relationProperties = [];
        $readonlyProperties = [];

        $reflection = new \ReflectionClass($objectOrClass);

        $properties = $this->findAllInstanceProperties($reflection);
        foreach ($properties as $property) {
            $className = $property->getDeclaringClass()->getName();
            $propertyName = $property->getName();

            if (\in_array($propertyName, $relations, true)) {
                $class = $property->isPublic() ? PropertyMap::PUBLIC_CLASS : $className;
                $relationProperties[$class][$propertyName] = $propertyName;
                continue;
            }

            $class = $this->isWritableFromOutside($property) ? PropertyMap::PUBLIC_CLASS : $className;
            $classProperties[$class][$propertyName] = $propertyName;
            if ($property->isReadOnly()) {
                $readonlyProperties[$class][$propertyName] = $property;
            }
        }

        return [
            self::KEY_FIELDS => new PropertyMap($reflection->getName(), $classProperties, $readonlyProperties),
            self::KEY_RELATIONS => new PropertyMap($reflection->getName(), $relationProperties),
        ];
    }

    /**
     * A readonly property and, as of PHP 8.4, a property with a restricted set visibility are written only from
     * the scope of the declaring class.
     */
    private function isWritableFromOutside(\ReflectionProperty $property): bool
    {
        if (!$property->isPublic() || $property->isReadOnly()) {
            return false;
        }

        return \PHP_VERSION_ID < 80400 || !($property->isPrivateSet() || $property->isProtectedSet());
    }

    /**
     * Find all class properties recursively using class hierarchy without
     * removing name redefinitions
     *
     * @param \ReflectionClass<object>|null $class
     *
     * @return \ReflectionProperty[]
     */
    private function findAllInstanceProperties(?\ReflectionClass $class = null): array
    {
        if ($class === null) {
            return [];
        }

        return \array_merge(
            $this->findAllInstanceProperties($class->getParentClass() ?: null),
            \array_filter(
                $class->getProperties(),
                static fn(\ReflectionProperty $property): bool => !$property->isStatic(),
            ),
        );
    }
}
