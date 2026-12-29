<?php

declare(strict_types=1);

namespace Cycle\ORM\Select\Loader\Morphed;

use Cycle\Database\Query\SelectQuery;
use Cycle\ORM\Relation;
use Cycle\ORM\Select\Loader\HasOneLoader;
use Cycle\ORM\Select\Traits\WhereTrait;

/**
 * Creates an additional query constrain based on parent entity alias.
 */
class MorphedHasOneLoader extends HasOneLoader
{
    use WhereTrait;

    #[\Override]
    public function configureQuery(SelectQuery $query, array $outerKeys = []): SelectQuery
    {
        $morphKey = $this->localKey(Relation::MORPH_KEY);
        \assert($morphKey !== null);

        return $this->setWhere(
            parent::configureQuery($query, $outerKeys),
            $this->isJoined() ? 'onWhere' : 'where',
            [$morphKey => $this->parent->getTarget()],
        );
    }
}
