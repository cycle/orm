<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\HasMany;

use Cycle\ORM\Mapper\ClasslessMapper;
use Cycle\ORM\Options;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * `Options::withResolveRelationsFromHeap()` leaves a lazy collection alone: the heap finds one child by the parent
 * key, but does not know whether it holds all of them.
 */
final class HasManyResolvedReferenceTest extends OrmTestCase
{
    #[Test]
    public function childInHeapDoesNotReplaceCollection(): void
    {
        $post = (new Select($this->orm, 'post'))->wherePK(1)->fetchOne();
        Assert::same($this->orm->getHeap()->find('post', ['user_id' => 1]), $post);

        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        Assert::instanceOf($this->orm->getHeap()->get($user)->getRelation('posts'), ReferenceInterface::class);
        Assert::count($user->posts, 2);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string']);
        $this->getDatabase()->table('user')->insertMultiple(['email'], [['first@world.com']]);
        $this->makeTable('post', ['id' => 'primary', 'user_id' => 'integer', 'title' => 'string']);
        $this->getDatabase()->table('post')->insertMultiple(['user_id', 'title'], [[1, 'first'], [1, 'second']]);

        $this->orm = $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email'],
                Schema::RELATIONS => [
                    'posts' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => 'post',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                ],
            ],
            'post' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'post',
                Schema::PRIMARY_KEY => 'id',
                Schema::FIND_BY_KEYS => ['user_id'],
                Schema::COLUMNS => ['id', 'user_id', 'title'],
                Schema::RELATIONS => [],
            ],
        ]));
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }
}
