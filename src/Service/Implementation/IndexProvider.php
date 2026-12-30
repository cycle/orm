<?php

declare(strict_types=1);

namespace Cycle\ORM\Service\Implementation;

use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Service\IndexProviderInterface;

/**
 * @internal
 */
final class IndexProvider implements IndexProviderInterface
{
    private array $indexes = [];

    public function __construct(
        private SchemaInterface $schema,
    ) {}

    #[\Override]
    public function getIndexes(string $entity): array
    {
        if (isset($this->indexes[$entity])) {
            return $this->indexes[$entity];
        }

        $pk = $this->schema->define($entity, SchemaInterface::PRIMARY_KEY);
        $keys = $this->schema->define($entity, SchemaInterface::FIND_BY_KEYS) ?? [];
        // An embedded role has no primary key.
        $indexes = $pk === null ? [] : [$pk];

        return $this->indexes[$entity] = \array_unique(\array_merge($indexes, $keys), \SORT_REGULAR);
    }
}
