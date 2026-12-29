<?php

declare(strict_types=1);

namespace Cycle\ORM;

use Cycle\Database\Driver\CursorOptions;
use Cycle\Database\Injection\FragmentInterface;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use Cycle\Database\StatementInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Select\JoinableLoader;
use Cycle\ORM\Select\LoaderInterface;
use Cycle\ORM\Select\Options\LoadOptions;
use Cycle\ORM\Select\QueryBuilder;
use Cycle\ORM\Select\RootLoader;
use Cycle\ORM\Select\ScopeInterface;
use Cycle\ORM\Service\EntityFactoryInterface;
use Cycle\ORM\Service\MapperProviderInterface;
use Cycle\ORM\Service\SourceProviderInterface;
use Spiral\Pagination\PaginableInterface;

/**
 * Query builder and entity selector. Mocks SelectQuery. Attention, Selector does not mount RootLoader scope by default.
 *
 * Trait provides the ability to transparently configure underlying loader query.
 *
 * @template-covariant TEntity of object
 *
 * @implements \IteratorAggregate<array-key|array, TEntity>
 */
class Select implements \IteratorAggregate, \Countable, PaginableInterface
{
    // load relation data within same query
    public const SINGLE_QUERY = JoinableLoader::INLOAD;

    // load related data after the query
    public const OUTER_QUERY = JoinableLoader::POSTLOAD;

    protected int $limit = 0;
    protected int $offset = 0;
    protected bool $allowGroupBy;
    private RootLoader $loader;
    private QueryBuilder $builder;
    private MapperProviderInterface $mapperProvider;
    private Heap\HeapInterface $heap;
    private SchemaInterface $schema;
    private EntityFactoryInterface $entityFactory;

    /**
     * @param class-string<TEntity>|string $role
     */
    public function __construct(
        ORMInterface $orm,
        string $role,
    ) {
        $this->heap = $orm->getHeap();
        $this->schema = $orm->getSchema();
        $this->mapperProvider = $orm->getService(MapperProviderInterface::class);
        $this->entityFactory = $orm->getService(EntityFactoryInterface::class);
        $this->allowGroupBy = $orm->getService(Options::class)->groupByToDeduplicate;
        $this->loader = new RootLoader(
            $orm->getSchema(),
            $orm->getService(SourceProviderInterface::class),
            $orm->getFactory(),
            $orm->resolveRole($role),
        );
        $this->builder = new QueryBuilder($this->loader->getQuery(), $this->loader);
    }

    /**
     * Override the source table for the query. Useful when the entity schema points to one table
     * but at runtime you need to read from a different one (e.g. an archive or partition).
     *
     * The entity mapping, column aliases and relations remain unchanged — only the
     * FROM clause is replaced:
     *
     *     // Read users from an archive table instead of the default one
     *     $select->from('user_archive')->where('id', 1)->fetchOne();
     *
     *     // Combine with relations — comments are still loaded from their own table
     *     $select->from('user_archive')
     *         ->load('comments')
     *         ->orderBy('id')
     *         ->fetchAll();
     *
     * @param non-empty-string $table
     *
     * @return static<TEntity>
     */
    public function from(string $table): static
    {
        $this->loader->getQuery()->from(\sprintf('%s AS %s', $table, $this->loader->getAlias()));
        return $this;
    }

    /**
     * Mark query to return only distinct results.
     *
     *     $select->distinct()->fetchAll();
     *
     * @return static<TEntity>
     */
    public function distinct(): static
    {
        $this->builder->distinct();
        return $this;
    }

    /**
     * Create new Selector with applied scope. By default no scope used.
     *
     * @return static<TEntity>
     */
    public function scope(?ScopeInterface $scope = null): self
    {
        $this->loader->setScope($scope);

        return $this;
    }

    /**
     * Get Query proxy.
     */
    public function getBuilder(): QueryBuilder
    {
        return $this->builder;
    }

    /**
     * Compiled SQL query, changes in this query would not affect Selector state (but bound parameters will).
     */
    public function buildQuery(): SelectQuery
    {
        return $this->addGroupByPK()->loader->buildQuery();
    }

    /**
     * Shortcut to where method to set AND condition for entity primary key.
     *
     * @psalm-param string|int|list<string|int>|object ...$ids
     *
     * @return static<TEntity>
     */
    public function wherePK(string|int|array|object ...$ids): self
    {
        $pk = $this->loader->getPrimaryFields();
        \assert($pk !== []);

        if (\count($pk) > 1) {
            return $this->buildCompositePKQuery($pk, $ids);
        }
        $this->loader->getQuery()->where(
            $this->builder->resolve(\current($pk)),
            \count($ids) > 1 ? new Parameter($ids) : \current($ids),
        );

        return $this;
    }

    /**
     * Add a WHERE condition to the query. Supports multiple calling conventions.
     *
     * Simple equality and comparison:
     *
     *     // Equality (column, value)
     *     $select->where('id', 2);
     *     $select->where('status', 'active');
     *     // Operator comparison (column, operator, value)
     *     $select->where('level', '>=', 10);
     *     $select->where('deleted_at', '=', null);
     *     $select->where('name', 'LIKE', '%john%');
     *     // BETWEEN (column, 'between', from, to)
     *     $select->where('comments.id', 'between', 1, 4);
     *
     * Array syntax allows multiple conditions (AND by default):
     *
     *     // Simple equalities
     *     $select->where(['id' => 2]);
     *     $select->where(['key1' => 1, 'key2' => 2]);
     *     // IN clause using Parameter
     *     $select->where(['id' => new Parameter([1, 2])]);
     *     // Operator syntax
     *     $select->where(['id' => ['>' => 0, '<' => 3]]);
     *     $select->where(['comments.id' => ['between' => [1, 4]]]);
     *
     * Logical grouping with "@or" / "@AND":
     *
     *     $select->where([
     *         "@or" => [
     *             ['comments.message' => 'msg 1'],
     *             ['comments.message' => 'msg 3'],
     *         ],
     *     ]);
     *
     *     $select->where([
     *         "@AND" => [
     *             ['name' => 'Valeriy'],
     *             ['level' => ['>=' => 10]],
     *         ],
     *     ]);
     *
     * Closure for nested or complex conditions:
     *
     *     $select->where(function (\Cycle\ORM\Select\QueryBuilder $q): void {
     *         $q->where('id', 2);
     *     });
     *
     *     // Combining AND / OR inside a closure
     *     $select->where(function (\Cycle\ORM\Select\QueryBuilder $q): void {
     *         $q->where('comments.message', 'msg 3')
     *           ->orWhere(function (\Cycle\ORM\Select\QueryBuilder $q): void {
     *               $q->where('id', 1);
     *           });
     *     });
     *
     * Raw SQL fragments and expressions:
     *
     *     // Fragment with bound parameters
     *     $select->where(new \Cycle\Database\Injection\Fragment('fp.filter_id = ?', 5));
     *     // Expression as a value
     *     $select->where('comments.id', new \Cycle\Database\Injection\Expression('user.id'));
     *
     * When used with relations joined via {@see with()}, prefix columns with the relation alias:
     *
     *     $select->with('comments')->where('comments.approved', true);
     *     $select->with('posts.comments')->where('posts_comments.approved', true);
     *
     * @param mixed ...$args [(column, value), (column, operator, value), (array), (closure), (Fragment)]
     *
     * @return static<TEntity>
     */
    public function where(mixed ...$args): static
    {
        $this->builder->where(...$args);
        return $this;
    }

    /**
     * Add an AND WHERE condition to the query. Behaves identically to {@see where()},
     * but explicitly uses AND conjunction when chaining multiple conditions.
     *
     *     $select->where('status', 'active')->andWhere('balance', '>', 0);
     *     $select->andWhere(['role' => 'admin', 'active' => true]);
     *
     * @param mixed ...$args [(column, value), (column, operator, value), (array), (closure), (Fragment)]
     *
     * @return static<TEntity>
     *
     * @see where()
     */
    public function andWhere(mixed ...$args): static
    {
        $this->builder->andWhere(...$args);
        return $this;
    }

    /**
     * Add an OR WHERE condition to the query. Accepts the same arguments as {@see where()},
     * but uses OR conjunction.
     *
     *     $select->where('id', 1)->orWhere('id', 2);
     *
     *     // Closure for grouped OR conditions
     *     $select->where('status', 'active')->orWhere(function (\Cycle\ORM\Select\QueryBuilder $q): void {
     *         $q->where('role', 'admin')
     *           ->where('balance', '>', 0);
     *     });
     *
     * @param mixed ...$args [(column, value), (column, operator, value), (array), (closure), (Fragment)]
     *
     * @return static<TEntity>
     *
     * @see where()
     */
    public function orWhere(mixed ...$args): static
    {
        $this->builder->orWhere(...$args);
        return $this;
    }

    /**
     * Add a HAVING condition to the query. Typically used with {@see SelectQuery::groupBy()}
     * to filter aggregated results.
     *
     *     $select->having('COUNT(comments.id)', '>', 5);
     *     $select->having(['COUNT(id)' => ['>=' => 10]]);
     *
     * @param mixed ...$args [(column, value), (column, operator, value), (array), (closure)]
     *
     * @return static<TEntity>
     */
    public function having(mixed ...$args): static
    {
        $this->builder->having(...$args);
        return $this;
    }

    /**
     * Add an AND HAVING condition to the query.
     *
     *     $select->having('COUNT(id)', '>', 5)->andHaving('SUM(balance)', '<', 1000);
     *
     * @param mixed ...$args [(column, value), (column, operator, value), (array), (closure)]
     *
     * @return static<TEntity>
     *
     * @see having()
     */
    public function andHaving(mixed ...$args): static
    {
        $this->builder->andHaving(...$args);
        return $this;
    }

    /**
     * Add an OR HAVING condition to the query.
     *
     *     $select->having('COUNT(id)', '>', 10)->orHaving('SUM(balance)', '>', 1000);
     *
     * @param mixed ...$args [(column, value), (column, operator, value), (array), (closure)]
     *
     * @return static<TEntity>
     *
     * @see having()
     */
    public function orHaving(mixed ...$args): static
    {
        $this->builder->orHaving(...$args);
        return $this;
    }

    /**
     * Sort results by column, expression or multiple columns at once.
     *
     *     $select->orderBy('id');
     *     $select->orderBy('created_at', 'DESC');
     *
     *     // Multiple columns
     *     $select->orderBy([
     *         'id' => 'ASC',
     *         'name' => 'DESC',
     *     ]);
     *
     *     // Raw expression (direction is ignored)
     *     $select->orderBy(new \Cycle\Database\Injection\Fragment('RAND()'));
     *
     * @param non-empty-string|FragmentInterface|array<non-empty-string, non-empty-string> $expression
     * @param 'ASC'|'DESC'|null $direction Sorting direction, default ASC.
     *
     * @return static<TEntity>
     */
    public function orderBy(string|FragmentInterface|array $expression, ?string $direction = 'ASC'): static
    {
        $this->builder->orderBy($expression, $direction);
        return $this;
    }

    /**
     * Add a FOR UPDATE lock to the query. Selected rows will be locked for the duration
     * of the current transaction, preventing other transactions from modifying them.
     *
     *     // Inside a transaction
     *     $user = $select->where('id', 1)->forUpdate()->fetchOne();
     *     $user->balance -= 100;
     *
     * @return static<TEntity>
     */
    public function forUpdate(): static
    {
        $this->builder->forUpdate();
        return $this;
    }

    /**
     * Filter by JSON field value using exact match.
     *
     *     $select->whereJson('settings->theme', 'dark');
     *     $select->whereJson('meta->score', 10);
     *
     * @return static<TEntity>
     */
    public function whereJson(string $path, mixed $value): static
    {
        $this->builder->whereJson($path, $value);
        return $this;
    }

    /**
     * OR version of {@see whereJson()}.
     *
     *     $select->whereJson('settings->theme', 'dark')
     *         ->orWhereJson('settings->theme', 'light');
     *
     * @return static<TEntity>
     */
    public function orWhereJson(string $path, mixed $value): static
    {
        $this->builder->orWhereJson($path, $value);
        return $this;
    }

    /**
     * Filter rows where a JSON array or object contains the given value.
     *
     *     $select->whereJsonContains('tags', 'php');
     *     $select->whereJsonContains('meta->roles', 'admin');
     *
     * @return static<TEntity>
     */
    public function whereJsonContains(string $path, mixed $value, bool $encode = true, bool $validate = true): static
    {
        $this->builder->whereJsonContains($path, $value, $encode, $validate);
        return $this;
    }

    /**
     * OR version of {@see whereJsonContains()}.
     *
     *     $select->whereJsonContains('tags', 'php')
     *         ->orWhereJsonContains('tags', 'go');
     *
     * @return static<TEntity>
     */
    public function orWhereJsonContains(string $path, mixed $value, bool $encode = true, bool $validate = true): static
    {
        $this->builder->orWhereJsonContains($path, $value, $encode, $validate);
        return $this;
    }

    /**
     * Filter rows where a JSON array or object does NOT contain the given value.
     *
     *     $select->whereJsonDoesntContain('tags', 'deprecated');
     *
     * @return static<TEntity>
     */
    public function whereJsonDoesntContain(string $path, mixed $value, bool $encode = true, bool $validate = true): static
    {
        $this->builder->whereJsonDoesntContain($path, $value, $encode, $validate);
        return $this;
    }

    /**
     * OR version of {@see whereJsonDoesntContain()}.
     *
     *     $select->whereJsonDoesntContain('tags', 'a')
     *         ->orWhereJsonDoesntContain('tags', 'b');
     *
     * @return static<TEntity>
     */
    public function orWhereJsonDoesntContain(string $path, mixed $value, bool $encode = true, bool $validate = true): static
    {
        $this->builder->orWhereJsonDoesntContain($path, $value, $encode, $validate);
        return $this;
    }

    /**
     * Filter rows where a key exists in a JSON object.
     *
     *     $select->whereJsonContainsKey('settings->notifications');
     *
     * @return static<TEntity>
     */
    public function whereJsonContainsKey(string $path): static
    {
        $this->builder->whereJsonContainsKey($path);
        return $this;
    }

    /**
     * OR version of {@see whereJsonContainsKey()}.
     *
     *     $select->whereJsonContainsKey('settings->email')
     *         ->orWhereJsonContainsKey('settings->sms');
     *
     * @return static<TEntity>
     */
    public function orWhereJsonContainsKey(string $path): static
    {
        $this->builder->orWhereJsonContainsKey($path);
        return $this;
    }

    /**
     * Filter rows where a key does NOT exist in a JSON object.
     *
     *     $select->whereJsonDoesntContainKey('settings->legacy_flag');
     *
     * @return static<TEntity>
     */
    public function whereJsonDoesntContainKey(string $path): static
    {
        $this->builder->whereJsonDoesntContainKey($path);
        return $this;
    }

    /**
     * OR version of {@see whereJsonDoesntContainKey()}.
     *
     *     $select->whereJsonDoesntContainKey('settings->a')
     *         ->orWhereJsonDoesntContainKey('settings->b');
     *
     * @return static<TEntity>
     */
    public function orWhereJsonDoesntContainKey(string $path): static
    {
        $this->builder->orWhereJsonDoesntContainKey($path);
        return $this;
    }

    /**
     * Filter rows by the length of a JSON array.
     *
     *     $select->whereJsonLength('tags', 3);
     *     $select->whereJsonLength('tags', 5, '>');
     *
     * @return static<TEntity>
     */
    public function whereJsonLength(string $path, int $length, string $operator = '='): static
    {
        $this->builder->whereJsonLength($path, $length, $operator);
        return $this;
    }

    /**
     * OR version of {@see whereJsonLength()}.
     *
     *     $select->whereJsonLength('tags', 0)
     *         ->orWhereJsonLength('roles', 0);
     *
     * @return static<TEntity>
     */
    public function orWhereJsonLength(string $path, int $length, string $operator = '='): static
    {
        $this->builder->orWhereJsonLength($path, $length, $operator);
        return $this;
    }

    /**
     * Attention, column will be quoted by driver!
     *
     * @param non-empty-string|null $column When column is null DISTINCT(PK) will be generated.
     */
    #[\Override]
    public function count(?string $column = null): int
    {
        if ($column === null) {
            $pk = (array) $this->loader->getPK();
            $column = \count($pk) > 1
                ? '*'
                : \sprintf('DISTINCT(%s)', \reset($pk));
        }

        return $this->builder->withQuery(
            $this->buildQuery(),
        )->count($column);
    }

    /**
     * Perform AVG aggregation on the given column or expression.
     *
     *     $avgBalance = $select->avg('balance');
     *     $avgScore = $select->where('status', 'active')->avg('score');
     *
     * @param non-empty-string $identifier Column or expression to aggregate.
     */
    public function avg(string $identifier): mixed
    {
        return $this->builder->withQuery(
            $this->buildQuery(),
        )->avg($identifier);
    }

    /**
     * Perform MIN aggregation on the given column or expression.
     *
     *     $minBalance = $select->min('balance');
     *     $minPrice = $select->where('active', true)->min('price');
     *
     * @param non-empty-string $identifier Column or expression to aggregate.
     */
    public function min(string $identifier): mixed
    {
        return $this->builder->withQuery(
            $this->buildQuery(),
        )->min($identifier);
    }

    /**
     * Perform MAX aggregation on the given column or expression.
     *
     *     $maxBalance = $select->max('balance');
     *     $maxLevel = $select->where('role', 'admin')->max('level');
     *
     * @param non-empty-string $identifier Column or expression to aggregate.
     */
    public function max(string $identifier): mixed
    {
        return $this->builder->withQuery(
            $this->buildQuery(),
        )->max($identifier);
    }

    /**
     * Perform SUM aggregation on the given column or expression.
     *
     *     $totalBalance = $select->sum('balance');
     *     $totalSpent = $select->where('year', 2025)->sum('amount');
     *
     * @param non-empty-string $identifier Column or expression to aggregate.
     */
    public function sum(string $identifier): mixed
    {
        return $this->builder->withQuery(
            $this->buildQuery(),
        )->sum($identifier);
    }

    /**
     * @return static<TEntity>
     */
    #[\Override]
    public function limit(int $limit): self
    {
        $this->limit = $limit;
        $this->loader->getQuery()->limit($limit);

        return $this;
    }

    /**
     * @return static<TEntity>
     */
    #[\Override]
    public function offset(int $offset): self
    {
        $this->offset = $offset;
        $this->loader->getQuery()->offset($offset);

        return $this;
    }

    /**
     * Pre-load related data for the given relation(s).
     *
     * The loader automatically selects the most efficient strategy (additional query or JOIN).
     * Loaded data is populated into entity relations. Use "." to specify nested relations.
     *
     * Use typed DTO options for a safe, discoverable API:
     *
     *     use Cycle\ORM\Select\Options\HasManyLoadOptions;
     *     use Cycle\ORM\Select\Options\LoadMethod;
     *
     *     // Load comments using a separate query (default for HasMany)
     *     $select->load('comments', new HasManyLoadOptions());
     *
     *     // Force loading within the same query via JOIN
     *     $select->load('comments', new HasManyLoadOptions(
     *         method: LoadMethod::SingleQuery,
     *     ));
     *
     *     // Custom WHERE / ORDER BY
     *     $select->load('comments', new HasManyLoadOptions(
     *         where: ['@.status' => 'public'],
     *         orderBy: ['@.created_at' => 'DESC'],
     *     ));
     *
     *     // Load from an archive table
     *     $select->load('comments', new HasManyLoadOptions(
     *         table: 'comment_archive',
     *     ));
     *
     * Available DTO classes (one per relation type):
     * - {@see Select\Options\HasOneLoadOptions}
     * - {@see Select\Options\HasManyLoadOptions}
     * - {@see Select\Options\BelongsToLoadOptions} applicable for both Belongs To and Refers To relations
     * - {@see Select\Options\ManyToManyLoadOptions}
     * - {@see Select\Options\MorphedHasOneLoadOptions}
     * - {@see Select\Options\MorphedHasManyLoadOptions}
     * - {@see Select\Options\BelongsToMorphedLoadOptions}
     *
     * Raw array options are still supported for backwards compatibility:
     *
     *     $select->load('comments', ['where' => ['@.status' => 'public']]);
     *
     * Multiple relations can be loaded at once. The second argument applies
     * shared options to every relation in the list:
     *
     *     $select->load(['posts', 'comments', 'profile']);
     *     $select->load(['posts', 'comments'], new JoinableLoadOptions(
     *         method: LoadMethod::SingleQuery,
     *     ));
     *
     * @see with()
     *
     * @return static<TEntity>
     */
    public function load(array|string $relation, LoadOptions|array $options = []): self
    {
        if (\is_string($relation)) {
            $this->loader->loadRelation($relation, $options, false, true);

            return $this;
        }

        foreach ($relation as $name => $subOption) {
            if (\is_string($subOption)) {
                // array of relation names
                $this->load($subOption, $options);
            } else {
                // multiple relations or relation with addition load options
                $this->load($name, $subOption);
            }
        }

        return $this;
    }

    /**
     * With method is very similar to load() one, except it will always include related data to
     * parent query using INNER JOIN, this method can be applied only to ORM loaders and relations
     * using same database as parent record.
     *
     * Method generally used to filter data based on some relation condition. Attention, with()
     * method WILL NOT load relation data, it will only make it accessible in query.
     *
     * Conditions refer to a joined table by its relation path. The table is joined under a generated
     * SQL alias: the parent alias, "_" and the relation name, for example "user_posts_comments".
     * A generated alias longer than 63 bytes is cut and ends with a hash of the whole alias.
     * Set the alias with the "as" option when raw SQL or the "using" option has to name the table.
     *
     * Do not forget to set DISTINCT flag while including HAS_MANY and MANY_TO_MANY relations. In
     * other scenario you will not able to paginate data well.
     *
     * Examples:
     *
     *     // Find all users who have comments
     *     User::find()->with('comments');
     *
     *     // Find all users who have approved comments
     *     User::find()->with('comments')->where('comments.approved', true);
     *
     *     // Find all users who have posts which have approved comments
     *     User::find()->with('posts.comments')->where('posts.comments.approved', true);
     *
     *     // Custom SQL alias for post comments relation, conditions can use it as well
     *     User::find()->with('posts.comments', [
     *         'as' => 'comments'
     *     ])->where('comments.approved', true);
     *
     *     // The pivot table of a MANY_TO_MANY relation is reached with "@". Let's find all users with approved tags.
     *     User::find()->with('tags')->where('tags.@.approved', true);
     *
     *     // You can also use custom SQL alias for pivot table as well
     *     User::find()->with('tags', [
     *         'pivot' => ['as' => 'tags_connection']
     *     ])
     *     ->where('tags.@.approved', false);
     *
     *
     * You can safely combine with() and load() methods.
     *
     *     // Load all users with approved comments and pre-load all their comments
     *     User::find()
     *         ->with('comments')
     *         ->where('comments.approved', true)->load('comments');
     *
     * You can also use custom conditions in this case, let's find all users with approved
     * comments and pre-load such approved comments
     *
     *     User::find()
     *             ->with('comments')
     *             ->where('comments.approved', true)
     *             ->load('comments', [
     *                 'where' => ['{@}.approved' => true]
     *             ]);
     *
     * As you might notice previous construction will create 2 queries, however we can simplify
     * this construction to use already joined table as source of data for relation via "using" keyword.
     * It takes the SQL alias of the joined table, so set one with "as".
     *
     *     User::find()
     *         ->with('comments', ['as' => 'commentsR'])
     *         ->where('commentsR.approved', true)
     *         ->load('comments', ['using' => 'commentsR']);
     *
     * To use with() twice on the same relation, you can use `alias` option.
     *
     *     Country::find()
     *         // Find all translations
     *         ->with('translations', [ 'as' => 'trans'])
     *         ->load('translations', ['using' => 'trans'])
     *         // Second `with` for sorting only
     *         ->with('translations', [
     *             // Alias for SQL
     *             'as' => 'transEn',
     *             // Alias for ORM to not to overwrite previous `with`
     *              'alias' => 'translations-en',
     *              'method' => JoinableLoader::LEFT_JOIN,
     *              'where' => ['locale' => 'en'],
     *          ])
     *          ->orderBy('transEn.title', 'ASC');
     *
     * @return static<TEntity>
     *
     * @see load()
     */
    public function with(string|array $relation, array $options = []): self
    {
        if (\is_string($relation)) {
            $this->loader->loadRelation($relation, $options, true, false);

            return $this;
        }

        foreach ($relation as $name => $subOption) {
            if (\is_string($subOption)) {
                //Array of relation names
                $this->with($subOption, []);
            } else {
                //Multiple relations or relation with addition load options
                $this->with($name, $subOption);
            }
        }

        return $this;
    }

    /**
     * Find one entity or return null. Method provides the ability to configure custom query parameters.
     *
     * @return TEntity|null
     */
    public function fetchOne(?array $query = null): ?object
    {
        $select = clone $this;
        $query === null || $query === [] or $select->where($query);
        $data = $select->limit(1)->loadData();

        if (!isset($data[0])) {
            return null;
        }

        /** @var TEntity */
        return $this->entityFactory->make($this->loader->getTarget(), $data[0], Node::MANAGED, typecast: true);
    }

    /**
     * Fetch all records in a form of array.
     *
     * @return list<TEntity>
     */
    public function fetchAll(): iterable
    {
        $result = $this->loadData();
        $role = $this->loader->getTarget();
        // Each row is replaced by its entity in place: no second list, and no row outlives its entity.
        foreach ($result as &$row) {
            $row = $this->entityFactory->make(
                $row[LoaderInterface::ROLE_KEY] ?? $role,
                $row,
                Node::MANAGED,
                typecast: true,
            );
        }

        /** @var list<TEntity> */
        return $result;
    }

    /**
     * @return Iterator<TEntity>
     */
    #[\Override]
    public function getIterator(bool $findInHeap = false): Iterator
    {
        /** @var Iterator<TEntity> */
        return Iterator::createWithServices(
            $this->heap,
            $this->schema,
            $this->entityFactory,
            $this->loader->getTarget(),
            $this->loadData(),
            $findInHeap,
            typecast: true,
        );
    }

    /**
     * Stream entities from the database using a server-side cursor.
     *
     * The returned generator pulls rows lazily, hydrates them into entities, and
     * yields one entity at a time. Memory usage is bound by `$chunkSize` parents
     * plus the heap (which the caller is responsible for clearing between batches
     * via `$orm->getHeap()->clean()` if needed).
     *
     * Chunking happens at **parent boundaries**, not strict row counts. When a
     * relation is loaded inline and multiplies rows (HAS_MANY / MANY_TO_MANY), one
     * parent corresponds to several rows. A chunk is closed only when a new parent
     * PK appears in the stream, so a parent's full set of joined rows is never
     * split. A chunk may therefore contain more than `$chunkSize` rows when
     * children are present, but never more than `$chunkSize` distinct parents.
     *
     * For correctness with inline HAS_MANY / MANY_TO_MANY, rows of the same parent
     * must arrive contiguously. The cursor appends the root primary key to the
     * query's ORDER BY clause to guarantee this in the common case (no ORDER BY,
     * or ORDER BY on parent columns). If you order by a joined child column, the
     * scatter is not auto-fixed — order by parent columns instead.
     *
     * Requirements:
     * - The underlying driver must implement {@see \Cycle\Database\Driver\CursorInterface}
     *   (Postgres, SQLite, SQL Server). Other drivers throw a {@see \Cycle\Database\Exception\DriverException}.
     * - An active transaction is required on the underlying database before
     *   iteration starts.
     *
     * @param int<1, max> $chunkSize Maximum number of distinct parent entities
     *        per chunk. Controls when the ORM flushes the parser node and yields
     *        a batch of hydrated entities. This is **independent** of any
     *        DBAL-level chunk knob (e.g. Postgres `FETCH FORWARD N`), which is
     *        configured via `$options`.
     * @param CursorOptions $options Driver-specific cursor configuration forwarded
     *        to {@see \Cycle\Database\Database::cursor()}. Use driver-specific subclasses
     *        ({@see \Cycle\Database\Driver\Postgres\PostgresCursorOptions},
     *        {@see \Cycle\Database\Driver\SQLServer\SQLServerCursorOptions}) to tune
     *        Postgres FETCH FORWARD size, WITH HOLD, SQL Server cursor type, etc.
     *        Row fetch mode is forced to `FETCH_NUM` internally — the parser expects
     *        positional rows.
     *
     * Entity identity: if a yielded row corresponds to a PK already attached to the
     * heap, the same instance is returned. Fresh data from the current row is merged
     * into previously-unresolved relations ({@see Reference\ReferenceInterface})
     * via {@see EntityFactoryInterface::make()}.
     *
     * @return \Generator<int, TEntity>
     */
    public function cursor(int $chunkSize = 1000, CursorOptions $options = new CursorOptions()): \Generator
    {
        $query = $this->buildQuery();

        // Append root PK to ORDER BY so rows for the same parent stay contiguous
        // in the stream. PK is unique, so appending it never alters an existing
        // user-defined order — it only resolves ties.
        $pk = $this->loader->getPK();
        foreach ((array) $pk as $column) {
            $query->orderBy($column);
        }

        $database = $this->loader->getSource()->getDatabase();
        $role = $this->loader->getTarget();
        $loader = $this->loader;
        $extractPk = $this->buildPkExtractor();

        $rows = static function () use ($database, $query, $chunkSize, $loader, $extractPk, $options): \Generator {
            $node = $loader->createNode();
            $lastPk = null;
            $hasLast = false;
            $parentCount = 0;

            /** @var array $row */
            foreach ($database->cursor($query, $options, StatementInterface::FETCH_NUM) as $row) {
                $rowPk = $extractPk($row);

                if (!$hasLast || $rowPk !== $lastPk) {
                    if ($parentCount >= $chunkSize) {
                        // Current row starts a new parent; previous chunk is fully complete.
                        $loader->loadChildren($node, true);
                        $result = $node->getResult();
                        $node->destroy();
                        yield from $result;
                        $node = $loader->createNode();
                        $parentCount = 0;
                    }
                    $parentCount++;
                    $lastPk = $rowPk;
                    $hasLast = true;
                }

                $node->parseRow(0, $row);
            }

            if ($parentCount > 0) {
                $loader->loadChildren($node, true);
                $result = $node->getResult();
                $node->destroy();
                yield from $result;
            }
        };

        yield from Iterator::createWithServices(
            $this->heap,
            $this->schema,
            $this->entityFactory,
            $role,
            $rows(),
            // Hardcoded false — do NOT expose as a parameter. Iterator's findInHeap=true
            // takes a fast path that returns heap-attached entities untouched, skipping
            // the merge of fresh row data into previously-unresolved Reference relations.
            // For cursor streaming we always want the latest row to be merged in.
            findInHeap: false,
            typecast: true,
        );
    }

    /**
     * Load data tree from database and linked loaders in a form of array.
     *
     * @return array<array-key, array<non-empty-string, mixed>>
     */
    public function fetchData(bool $typecast = true): iterable
    {
        if (!$typecast) {
            return $this->loadData(false);
        }

        $mapper = $this->mapperProvider->getMapper($this->loader->getTarget());
        $result = $this->loadData(false);
        // Each row is replaced by its cast copy in place: no second list, and no row outlives its cast.
        foreach ($result as &$row) {
            $row = $mapper->cast($row);
        }

        return $result;
    }

    /**
     * Compiled SQL statement.
     */
    public function sqlStatement(): string
    {
        return $this->buildQuery()->sqlStatement();
    }

    /**
     * @return self<TEntity>
     */
    public function loadSubclasses(bool $load = true): self
    {
        $this->loader->setSubclassesLoading($load);
        return $this;
    }

    /**
     * Bypassing call to primary select query.
     */
    public function __call(string $name, array $arguments): mixed
    {
        $result = $this->builder->__call($name, $arguments);
        if ($result instanceof QueryBuilder) {
            return $this;
        }

        return $result;
    }

    /**
     * Cloning with loader tree cloning.
     *
     * @attention at this moment binded query parameters would't be cloned!
     */
    public function __clone()
    {
        $this->loader = clone $this->loader;
        $this->builder = new QueryBuilder($this->loader->getQuery(), $this->loader);
    }

    /**
     * Remove nested loaders and clean ORM link.
     */
    public function __destruct()
    {
        unset($this->loader, $this->builder);
    }

    /**
     * @param bool $addRole If true, the role name with the key `@role` will be added to the result set.
     * @return list<array<non-empty-string, mixed>>
     */
    protected function loadData(bool $addRole = true): array
    {
        $self = $this->addGroupByPK();
        $node = $self->loader->createNode();
        $self->loader->loadData($node, $addRole);
        $result = $node->getResult();
        $node->destroy();

        return $result;
    }

    /**
     * Build a closure that pulls the root primary key value out of a FETCH_NUM row
     * produced by the cursor query. For composite PKs, the values are joined with a
     * NUL separator into a single comparable string.
     *
     * @return \Closure(array): (int|string|float|null)
     */
    private function buildPkExtractor(): \Closure
    {
        $columnNames = $this->loader->getColumnNames();
        $pkFields = $this->loader->getPrimaryFields();

        $positions = [];
        foreach ($pkFields as $field) {
            $idx = \array_search($field, $columnNames, true);
            if ($idx === false) {
                throw new \LogicException(\sprintf(
                    'Cursor cannot locate primary key column `%s` among root loader columns [%s].',
                    $field,
                    \implode(', ', $columnNames),
                ));
            }
            $positions[] = $idx;
        }

        if (\count($positions) === 1) {
            $p = $positions[0];
            return static fn(array $row): int|string|float|null => $row[$p];
        }

        return static function (array $row) use ($positions): string {
            $parts = [];
            foreach ($positions as $i) {
                $parts[] = (string) $row[$i];
            }
            return \implode("\0", $parts);
        };
    }

    /**
     * @param list<non-empty-string> $pk
     * @param array<array-key, array|int|object|string> $args
     *
     * @return static<TEntity>
     */
    private function buildCompositePKQuery(array $pk, array $args): self
    {
        $prepared = [];
        foreach ($args as $index => $values) {
            $values = $values instanceof Parameter ? $values->getValue() : $values;
            if (!\is_array($values)) {
                throw new \InvalidArgumentException('Composite primary key must be defined using an array.');
            }
            if (\count($pk) !== \count($values)) {
                throw new \InvalidArgumentException(
                    \sprintf('Primary key should contain %d values.', \count($pk)),
                );
            }

            $isAssoc = !\array_is_list($values);
            foreach ($values as $key => $value) {
                if ($isAssoc && !\in_array($key, $pk, true)) {
                    throw new \InvalidArgumentException(\sprintf('Primary key `%s` not found.', $key));
                }

                $key = $isAssoc ? $key : $pk[$key];
                $prepared[$index][$key] = $value;
            }
        }

        $this->__call('where', [static function (QueryBuilder $q) use ($prepared): void {
            foreach ($prepared as $set) {
                $q->orWhere($set);
            }
        }]);

        return $this;
    }

    /**
     * Add group by for all primary keys if necessary.
     *
     * This is required to prevent duplicates in the result set when using LIMIT and OFFSET.
     *
     * @return static<TEntity> Original $this or cloned instance with group by added.
     */
    private function addGroupByPK(): self
    {
        if (!$this->allowGroupBy || $this->limit <= 1 && $this->offset === 0) {
            return $this;
        }

        // Check if there are no joins in the query
        if ($this->loader->getJoinedLoaders() === []) {
            // No joins, we can safely return the original instance
            return $this;
        }

        $self = clone $this;
        $self->loader->forceGroupBy();

        return $self;
    }
}
