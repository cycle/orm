<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\HasMany;

use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Reference\Reference;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A reference assigned to a lazy HasMany is the same collection when its scope matches, whatever the key types:
 * SQL Server returns keys as strings, unlike a reference built by hand.
 */
final class HasManyReferenceScopeTest extends OrmTestCase
{
    #[Test]
    public function referenceWithStringKeyQueriesNothing(): void
    {
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->comments = new Reference('comment', ['user_id' => '1']);
        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string']);
        $this->getDatabase()->table('user')->insertMultiple(['email'], [['first@world.com']]);
        $this->makeTable('comment', ['id' => 'primary', 'user_id' => 'integer', 'message' => 'string']);
        $this->getDatabase()->table('comment')->insertMultiple(['user_id', 'message'], [[1, 'first'], [1, 'second']]);

        $this->orm = $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email'],
                Schema::RELATIONS => [
                    'comments' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => 'comment',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                ],
            ],
            'comment' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comment',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'message'],
                Schema::RELATIONS => [],
            ],
        ]));
    }
}
