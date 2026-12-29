<?php

declare(strict_types=1);

namespace Cycle\ORM\Relation\Morphed;

use Cycle\ORM\Exception\RelationException;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Reference\EmptyReference;
use Cycle\ORM\Reference\Reference;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation;
use Cycle\ORM\Relation\BelongsTo;
use Cycle\ORM\Transaction\Pool;
use Cycle\ORM\Transaction\Tuple;

/**
 * @internal
 */
class BelongsToMorphed extends BelongsTo
{
    private string $morphKey;

    /**
     * @param non-empty-string $target
     */
    public function __construct(ORMInterface $orm, string $role, string $name, string $target, array $schema)
    {
        parent::__construct($orm, $role, $name, $target, $schema);
        /** @var string */
        $this->morphKey = $schema[Relation::MORPH_KEY];
    }

    #[\Override]
    public function initReference(Node $node): ReferenceInterface
    {
        $scope = $this->getReferenceScope($node);
        $nodeData = $node->getData();
        if (!isset($nodeData[$this->morphKey], $scope)) {
            return new EmptyReference('?', null);
        }
        // $scope[$this->morphKey] = $nodeData[$this->morphKey];
        /** @var string $target */
        $target = $nodeData[$this->morphKey];

        return $scope === [] ? new EmptyReference($target, null) : new Reference($target, $scope);
    }

    #[\Override]
    public function prepare(Pool $pool, Tuple $tuple, mixed $related, bool $load = true): void
    {
        parent::prepare($pool, $tuple, $related, $load);
        $related = $tuple->state->getRelation($this->getName());

        if ($related === null || $related instanceof EmptyReference) {
            return;
        }

        $role = $related instanceof ReferenceInterface
            ? $related->getRole()
            : $pool->offsetGet($related)?->node->getRole();
        $tuple->state->register($this->morphKey, $role);
    }

    /**
     * Assert that given entity is allowed for the relation.
     *
     * @throws RelationException
     */
    #[\Override]
    protected function assertValid(Node $related): void
    {
        // no need to validate morphed relation yet
    }

    #[\Override]
    protected function setNullFromRelated(Tuple $tuple, bool $isPreparing): void
    {
        if ($tuple->node->getRelation($this->getName()) !== null) {
            // Set morph key to null if the relation was changed to null
            $tuple->state->register($this->morphKey, null);
        }

        parent::setNullFromRelated($tuple, $isPreparing);
    }
}
