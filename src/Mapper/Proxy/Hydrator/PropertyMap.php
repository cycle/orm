<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper\Proxy\Hydrator;

/**
 * @internal
 */
class PropertyMap
{
    public const PUBLIC_CLASS = '';

    /**
     * @param array<string, array<string, string>> $properties Property names by the class scope they are written
     *        from, {@see PUBLIC_CLASS} for any scope.
     * @param array<string, array<string, \ReflectionProperty>> $readonlyProperties Readonly ones among them, keyed
     *        the same way.
     */
    public function __construct(
        private string $class,
        private array $properties,
        private array $readonlyProperties = [],
    ) {}

    public function isPublicProperty(string $name): bool
    {
        return $this->getPropertyClass($name) === static::PUBLIC_CLASS;
    }

    public function getPropertyClass(string $name): ?string
    {
        foreach ($this->properties as $class => $properties) {
            if (\in_array($name, $properties, true)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function getProperties(): array
    {
        return $this->properties;
    }

    /**
     * @return array<string, array<string, \ReflectionProperty>>
     */
    public function getReadonlyProperties(): array
    {
        return $this->readonlyProperties;
    }

    public function getClass(): string
    {
        return $this->class;
    }
}
