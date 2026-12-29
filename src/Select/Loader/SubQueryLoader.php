<?php

declare(strict_types=1);

namespace Cycle\ORM\Select\Loader;

use Cycle\Database\Query\SelectQuery;
use Cycle\ORM\FactoryInterface;
use Cycle\ORM\Parser\AbstractNode;
use Cycle\ORM\Parser\RootNode;
use Cycle\ORM\Relation;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Select\JoinableLoader;
use Cycle\ORM\Service\SourceProviderInterface;

/**
 * Wrap JoinableLoader with subquery
 *
 * @extends JoinableLoader<RootNode>
 *
 * @internal
 */
final class SubQueryLoader extends JoinableLoader
{
    protected array $options = [
        'load' => true,
        'using' => null,
        'as' => null,
    ];

    /** @var JoinableLoader<AbstractNode> */
    private JoinableLoader $loader;

    /**
     * @param JoinableLoader<AbstractNode> $loader
     */
    public function __construct(
        SchemaInterface $ormSchema,
        SourceProviderInterface $sourceProvider,
        FactoryInterface $factory,
        JoinableLoader $loader,
        array $options,
    ) {
        parent::__construct($ormSchema, $sourceProvider, $factory, $loader->name, $loader->getTarget(), $loader->schema);

        $this->loader = $loader->withContext($this, [
            'method' => self::SUBQUERY,
        ]);
        $this->options = $options;
        $this->options['as'] = self::limitAlias('sq_' . $options['as']);
        $this->columns = $loader->columns;
        $this->parent = $loader->parent;
    }

    #[\Override]
    public function configureQuery(SelectQuery $query, array $outerKeys = []): SelectQuery
    {
        $alias = $this->options['as'];
        $lAlias = $this->loader->getAlias();
        $queryColumns = $query->getColumns();

        $body = $this->loader->source->getDatabase()->select()->from(
            \sprintf('%s AS %s', $this->table, $lAlias),
        )->columns($queryColumns);
        $body = $this->loader->configureQuery($body);
        $bodyColumns = \array_slice($body->getColumns(), \count($queryColumns));
        $body = $body->columns($bodyColumns);

        $aliases = [];
        // Move columns to parent query
        /** @var string $column */
        foreach ($bodyColumns as $column) {
            \preg_match('/^([^\\s]+)\\.([^\\s]+) AS ([^\\s]+)$/i', $column, $matches);
            [, $table, $column, $as] = $matches;
            $queryColumns[] = "$alias.$as AS $as";
            if ($table === $lAlias) {
                $aliases[$column] = $as;
            }
        }

        $query = $query->columns($queryColumns);
        $parentKeys = (array) $this->schema[Relation::INNER_KEY];
        $parentPrefix = $this->parent->getAlias() . '.';
        $on = [];
        foreach ((array) $this->schema[Relation::OUTER_KEY] as $i => $key) {
            $field = $alias . '.' . $aliases[$this->fieldAlias($key)];
            $on[$field] = $parentPrefix . $this->parent->fieldAlias($parentKeys[$i]);
        }
        return $query->join($this->getJoinMethod(), $body, $alias)->on($on);
    }

    #[\Override]
    protected function initNode(): RootNode
    {
        throw new \RuntimeException('You shouldn\'t run this method.');
    }
}
