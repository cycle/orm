<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Fixtures;

use Cycle\ORM\Mapper\DatabaseMapper;
use Cycle\ORM\Reference\ReferenceInterface;

/**
 * Carries data over stdClass objects, as `StdMapper` does, but keeps in the entity each reference it resolves
 * from the heap while hydrating instead of the entity.
 */
final class ReferenceKeepingMapper extends DatabaseMapper
{
    public function init(array $data, ?string $role = null): object
    {
        return new \stdClass();
    }

    public function hydrate($entity, array $data): object
    {
        $relations = $this->relationMap->getRelations();
        foreach ($data as $k => $v) {
            if ($v instanceof ReferenceInterface && \array_key_exists($k, $relations)) {
                $relations[$k]->resolve($v, false);
            }
            $entity->{$k} = $v;
        }

        return $entity;
    }

    public function extract($entity): array
    {
        return \get_object_vars($entity);
    }

    public function fetchFields(object $entity): array
    {
        return \array_intersect_key($this->extract($entity), $this->columns + $this->parentColumns);
    }

    public function fetchRelations(object $entity): array
    {
        return \array_intersect_key($this->extract($entity), $this->relationMap->getRelations());
    }
}
