<?php

declare(strict_types=1);

namespace Cycle\ORM\Select\Loader;

use Cycle\Database\Query\SelectQuery;
use Cycle\ORM\Parser\AbstractNode;
use Cycle\ORM\Parser\ArrayNode;
use Cycle\ORM\Relation;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Select\JoinableLoader;
use Cycle\ORM\Select\Traits\WhereTrait;

/**
 * Loads given entity table without any specific condition.
 *
 * @extends JoinableLoader<ArrayNode>
 *
 * @internal
 */
class PivotLoader extends JoinableLoader
{
    use WhereTrait;

    /**
     * Default set of relation options. Child implementation might defined their of default options.
     */
    protected array $options = [
        'load' => false,
        'scope' => true,
        'method' => self::JOIN,
        'minify' => true,
        'as' => null,
        'using' => null,
    ];

    public function getTable(): string
    {
        return $this->define(SchemaInterface::TABLE);
    }

    #[\Override]
    public function configureQuery(SelectQuery $query, array $outerKeys = []): SelectQuery
    {
        // user specified WHERE conditions
        $this->setWhere(
            $query,
            $this->isJoined() ? 'onWhere' : 'where',
            $this->options['where'] ?? $this->schema[Relation::THROUGH_WHERE] ?? [],
        );

        return parent::configureQuery($query, $outerKeys);
    }

    #[\Override]
    protected function initNode(): AbstractNode
    {
        return new ArrayNode(
            $this->columnNames(),
            (array) $this->define(SchemaInterface::PRIMARY_KEY),
            (array) $this->schema[Relation::THROUGH_INNER_KEY],
            (array) $this->schema[Relation::INNER_KEY],
        );
    }
}
