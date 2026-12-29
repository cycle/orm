<?php

declare(strict_types=1);

namespace Cycle\ORM\Service\Implementation;

use Cycle\ORM\Exception\ORMException;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\RelationMap;
use Cycle\ORM\Service\RelationProviderInterface;

/**
 * @internal
 */
final class RelationProvider implements RelationProviderInterface
{
    /** @var array<non-empty-string, RelationMap> */
    private array $relMaps = [];

    /**
     * @param bool $resolveFromHeap Whether relation maps take lazy to-one relations from the heap.
     */
    public function __construct(
        private ?ORMInterface $orm,
        private readonly bool $resolveFromHeap = false,
    ) {}

    /**
     * Get relation map associated with the given class.
     */
    #[\Override]
    public function getRelationMap(string $entity): RelationMap
    {
        if (isset($this->relMaps[$entity])) {
            return $this->relMaps[$entity];
        }
        if ($this->orm === null) {
            throw new ORMException('Relation Map is not prepared.');
        }

        return $this->relMaps[$entity] = RelationMap::build($this->orm, $entity, $this->resolveFromHeap);
    }

    public function prepareRelationMaps(): void
    {
        if ($this->orm === null) {
            return;
        }
        foreach ($this->orm->getSchema()->getRoles() as $role) {
            $this->getRelationMap($role);
        }
        $this->orm = null;
    }
}
