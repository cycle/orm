<?php

declare(strict_types=1);

namespace Cycle\ORM\Mapper;

use Cycle\ORM\Mapper\Proxy\ProxyEntityFactory;
use Cycle\ORM\Mapper\Traits\SingleTableTrait;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\SchemaInterface;

/**
 * Provide the ability to carry data over the specific class instances using proxy classes.
 *
 * Supports table inheritance using hidden entity field.
 */
class Mapper extends DatabaseMapper implements DisposingMapperInterface
{
    use SingleTableTrait;

    /** @var class-string */
    protected string $entity;

    /** @var array<array-key, class-string> Discriminator value => class. */
    protected array $children = [];

    public function __construct(
        ORMInterface $orm,
        protected ProxyEntityFactory $entityFactory,
        string $role,
    ) {
        parent::__construct($orm, $role);

        $this->schema = $orm->getSchema();
        /** @var class-string $entity */
        $entity = $this->schema->define($role, SchemaInterface::ENTITY);
        $this->entity = $entity;
        /** @var array<array-key, class-string>|null $children */
        $children = $this->schema->define($role, SchemaInterface::CHILDREN);
        $this->children = $children ?? [];
        /** @var string|null $discriminator */
        $discriminator = $this->schema->define($role, SchemaInterface::DISCRIMINATOR);
        $this->discriminator = $discriminator ?? $this->discriminator;
    }

    #[\Override]
    public function init(array $data, ?string $role = null): object
    {
        $class = $this->resolveClass($data, $role);
        return $this->entityFactory->create($this->relationMap, $class);
    }

    #[\Override]
    public function hydrate(object $entity, array $data): object
    {
        $this->entityFactory->upgrade($this->relationMap, $entity, $data);
        return $entity;
    }

    #[\Override]
    public function extract(object $entity): array
    {
        return $this->entityFactory->extractData($this->relationMap, $entity)
            + $this->entityFactory->extractRelations($this->relationMap, $entity);
    }

    #[\Override]
    public function fetchFields(object $entity): array
    {
        $values = \array_intersect_key(
            $this->entityFactory->extractData($this->relationMap, $entity),
            $this->columns + $this->parentColumns,
        );
        return $values + $this->getDiscriminatorValues($entity);
    }

    #[\Override]
    public function fetchRelations(object $entity): array
    {
        return $this->entityFactory->extractRelations($this->relationMap, $entity);
    }

    #[\Override]
    public function dispose(object $entity): void
    {
        $this->entityFactory->dispose($this->relationMap, $entity);
    }
}
