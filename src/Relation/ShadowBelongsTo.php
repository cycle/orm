<?php

declare(strict_types=1);

namespace Cycle\ORM\Relation;

use Cycle\ORM\Heap\State;
use Cycle\ORM\Relation;
use Cycle\ORM\Transaction\Pool;
use Cycle\ORM\Transaction\Tuple;

/**
 * @internal
 */
class ShadowBelongsTo implements ReversedRelationInterface, DependencyInterface
{
    /** @var non-empty-string */
    private string $name;

    private string $target;
    private array $schema;

    /** @var list<non-empty-string> */
    private array $innerKeys;

    private bool $cascade;

    public function __construct(string $name, string $target, array $schema)
    {
        /** @var string $relationTarget */
        $relationTarget = $schema[Relation::TARGET];
        $this->name = $target . '.' . $name . ':' . $relationTarget;
        $this->target = $target;
        $this->schema = $schema;
        /** @var list<non-empty-string> */
        $this->innerKeys = (array) ($schema[Relation::SCHEMA][Relation::OUTER_KEY] ?? []);
        $this->cascade = (bool) ($schema[Relation::SCHEMA][Relation::CASCADE] ?? false);
    }

    #[\Override]
    public function getInnerKeys(): array
    {
        return $this->innerKeys;
    }

    #[\Override]
    public function prepare(Pool $pool, Tuple $tuple, mixed $related, bool $load = true): void
    {
        $tuple->state->setRelation($this->getName(), $related);
        $this->registerWaitingFields($tuple->state, !$this->isNullable());
        $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_PROCESS);
    }

    #[\Override]
    public function queue(Pool $pool, Tuple $tuple): void
    {
        $status = $tuple->state->getRelationStatus($this->getName());
        if ($status === RelationInterface::STATUS_PREPARE && $this->isNullable()) {
            $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_DEFERRED);
        }
        if ($tuple->status >= Tuple::STATUS_WAITED) {
            // Check fields
            if ($this->isNullable() || $this->checkFieldsExists($tuple->state)) {
                $tuple->state->setRelationStatus($this->getName(), RelationInterface::STATUS_RESOLVED);
            }
        }
    }

    /**
     * @return non-empty-string
     */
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
        return $this->cascade;
    }

    public function isNullable(): bool
    {
        return (bool) ($this->schema[Relation::SCHEMA][Relation::NULLABLE] ?? false);
    }

    private function checkFieldsExists(State $state): bool
    {
        $data = $state->getData();
        foreach ($this->innerKeys as $key) {
            if (!isset($data[$key])) {
                return false;
            }
        }
        return true;
    }

    private function registerWaitingFields(State $state, bool $required = true): void
    {
        foreach ($this->innerKeys as $key) {
            $state->waitField($key, $required);
        }
    }
}
