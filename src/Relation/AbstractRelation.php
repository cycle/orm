<?php

declare(strict_types=1);

namespace Cycle\ORM\Relation;

use Cycle\ORM\Exception\RelationException;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Heap\State;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Service\MapperProviderInterface;

/**
 * @internal
 */
abstract class AbstractRelation implements ActiveRelationInterface, \Stringable
{
    /**
     * Additional target roles: class-name of the primary role, roles and classes of primary role parents if the primary
     * role has parents
     *
     * @var class-string[]|string[]
     */
    protected array $targets = [];

    /** @var list<non-empty-string> */
    protected array $innerKeys;

    /** @var list<non-empty-string> */
    protected array $outerKeys;

    protected ?string $inversion;
    protected MapperProviderInterface $mapperProvider;
    protected SchemaInterface $ormSchema;

    /**
     * @param non-empty-string $target Primary target role
     */
    public function __construct(
        ORMInterface $orm,
        private string $role,
        protected string $name,
        protected string $target,
        protected array $schema,
    ) {
        $this->ormSchema = $orm->getSchema();
        $this->mapperProvider = $orm->getService(MapperProviderInterface::class);
        /** @var list<non-empty-string> */
        $this->innerKeys = (array) $schema[Relation::INNER_KEY];
        /** @var list<non-empty-string> */
        $this->outerKeys = (array) $schema[Relation::OUTER_KEY];
        /** @var string|null */
        $this->inversion = $schema[Relation::INVERSION] ?? null;
    }

    #[\Override]
    public function getInnerKeys(): array
    {
        return $this->innerKeys;
    }

    #[\Override]
    public function getName(): string
    {
        return $this->name;
    }

    #[\Override]
    public function getTarget(): string
    {
        return $this->target;
    }

    #[\Override]
    public function isCascade(): bool
    {
        return $this->schema[Relation::CASCADE] ?? false;
    }

    #[\Override]
    public function __toString(): string
    {
        // this is incorrect class
        return \sprintf('`%s` (%s)->%s', $this->name, $this::class, $this->target);
    }

    /**
     * Compares two scopes key by key, in any order. A driver may return a key as a string, as SQL Server does,
     * unlike a reference built by hand: integers and strings are compared as strings, as the heap indexes them,
     * so `'1e2'` and `'100'` still differ. Other values must be identical: a miss only costs a query.
     */
    protected static function isSameScope(array $a, array $b): bool
    {
        if (\count($a) !== \count($b)) {
            return false;
        }

        foreach (\array_keys($a) as $key) {
            if (!\array_key_exists($key, $b) || !self::isSameKey($a[$key], $b[$key])) {
                return false;
            }
        }

        return true;
    }

    protected function isNullable(): bool
    {
        // return $this->schema[Relation::NULLABLE] ?? false;
        return !empty($this->schema[Relation::NULLABLE]);
    }

    protected function getTargetRelationName(): string
    {
        return $this->inversion ?? $this->role . '.' . $this->name . ':' . $this->target;
    }

    /**
     * Assert that given entity is allowed for the relation.
     *
     * @throws RelationException
     */
    protected function assertValid(Node $related): void
    {
        if ($related->getRole() === $this->target || \in_array($related->getRole(), $this->targets, true)) {
            return;
        }
        $role = $this->ormSchema->resolveAlias($related->getRole());
        if ($role === $this->target) {
            $this->targets[] = $related->getRole();
            return;
        }
        // Check parents
        do {
            $parent = $this->ormSchema->define($role, SchemaInterface::PARENT);
            if ($parent === $this->target) {
                $this->targets[] = $related->getRole();
                return;
            }
            $role = $parent;
        } while ($parent !== null);
        throw new RelationException(\sprintf('Unable to link %s, given `%s`.', (string) $this, $related->getRole()));
    }

    protected function registerWaitingFields(State $state, bool $required = true): void
    {
        foreach ($this->innerKeys as $key) {
            $state->waitField($key, $required);
        }
    }

    protected function compareReferences(ReferenceInterface $original, mixed $related): bool
    {
        if ($original === $related) {
            return true;
        }
        if ($related instanceof ReferenceInterface) {
            return self::isSameScope($related->getScope(), $original->getScope());
        }
        return false;
    }

    private static function isSameKey(mixed $a, mixed $b): bool
    {
        return (\is_int($a) || \is_string($a)) && (\is_int($b) || \is_string($b))
            ? (string) $a === (string) $b
            : $a === $b;
    }
}
