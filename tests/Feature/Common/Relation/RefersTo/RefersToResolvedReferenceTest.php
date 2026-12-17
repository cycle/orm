<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\RefersTo;

use Cycle\ORM\Mapper\ClasslessMapper;
use Cycle\ORM\Options;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A lazy RefersTo whose target is already in the heap: the target is taken from the heap before hydrating,
 * so the entity and the node hold it as after eager loading, and no reference is kept.
 */
final class RefersToResolvedReferenceTest extends OrmTestCase
{
    #[Test]
    public function nodeKeepsTargetResolvedFromHeap(): void
    {
        $comment = (new Select($this->orm, 'comment'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        Assert::same($this->orm->getHeap()->get($user)->getRelation('lastComment'), $comment);
        Assert::same($user->lastComment, $comment);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'comment_id' => 'integer,null']);
        $this->getDatabase()->table('user')->insertMultiple(['comment_id'], [[1]]);
        $this->makeTable('comment', ['id' => 'primary', 'message' => 'string']);
        $this->getDatabase()->table('comment')->insertMultiple(['message'], [['first']]);

        $this->orm = $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'comment_id'],
                Schema::RELATIONS => [
                    'lastComment' => [
                        Relation::TYPE => Relation::REFERS_TO,
                        Relation::TARGET => 'comment',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'comment_id',
                            Relation::OUTER_KEY => 'id',
                        ],
                    ],
                ],
            ],
            'comment' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comment',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'message'],
                Schema::RELATIONS => [],
            ],
        ]));
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }
}
