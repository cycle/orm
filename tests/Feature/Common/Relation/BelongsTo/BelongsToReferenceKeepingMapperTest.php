<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\BelongsTo;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\ORM\Tests\Fixtures\ReferenceKeepingMapper;
use Cycle\Testing\ORM\Attribute\SkipHeapCheck;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A mapper resolves the parent from the heap while hydrating but keeps the reference in the entity.
 */
final class BelongsToReferenceKeepingMapperTest extends OrmTestCase
{
    #[Test]
    public function saveAfterLoadWritesNothing(): void
    {
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $this->captureWriteQueries();
        $this->save($profile);
        $this->assertNumWrites(0);

        Assert::same($this->orm->getHeap()->get($profile)->getRelation('user'), $user);
    }

    /**
     * The parent side moves the child, which still refers to its old parent: the parent side wins.
     * The child entity is left out of sync on purpose.
     */
    #[Test]
    #[SkipHeapCheck]
    public function moveByParentSide(): void
    {
        (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $second = (new Select($this->orm, 'user'))->wherePK(2)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $second->profile = $profile;
        $this->save($second);

        Assert::same($this->storedUserId(), 2);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string']);
        $this->getDatabase()->table('user')->insertMultiple(['email'], [['first@world.com'], ['second@world.com']]);
        $this->makeTable('profile', ['id' => 'primary', 'user_id' => 'integer,null', 'image' => 'string']);
        $this->getDatabase()->table('profile')->insertMultiple(['user_id', 'image'], [[1, 'image.png']]);

        $this->orm = $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email'],
                Schema::RELATIONS => [
                    'profile' => [
                        Relation::TYPE => Relation::HAS_ONE,
                        Relation::TARGET => 'profile',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                ],
            ],
            'profile' => [
                Schema::MAPPER => ReferenceKeepingMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'profile',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'image'],
                Schema::RELATIONS => [
                    'user' => [
                        Relation::TYPE => Relation::BELONGS_TO,
                        Relation::TARGET => 'user',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'user_id',
                            Relation::OUTER_KEY => 'id',
                        ],
                    ],
                ],
            ],
        ]));
    }

    private function storedUserId(): int
    {
        $orm = $this->orm->withHeap(new Heap());
        return (int) (new Select($orm, 'profile'))->wherePK(1)->fetchData()[0]['user_id'];
    }
}
