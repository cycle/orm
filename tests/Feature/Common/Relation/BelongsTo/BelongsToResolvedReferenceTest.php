<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\BelongsTo;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Options;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A lazy BelongsTo whose parent is already in the heap: the parent is taken from the heap before hydrating,
 * so the entity and the node hold it as after eager loading, and no reference is kept.
 */
final class BelongsToResolvedReferenceTest extends OrmTestCase
{
    #[Test]
    public function nodeKeepsParentResolvedFromHeap(): void
    {
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        Assert::same($profile->user, $user);
        Assert::same($this->orm->getHeap()->get($profile)->getRelation('user'), $user);
    }

    #[Test]
    public function saveAfterLoadWritesNothing(): void
    {
        (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $this->captureWriteQueries();
        $this->save($profile);
        $this->assertNumWrites(0);
    }

    #[Test]
    public function changeParent(): void
    {
        (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $second = (new Select($this->orm, 'user'))->wherePK(2)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $profile->user = $second;
        $this->captureWriteQueries();
        $this->save($profile);
        $this->assertNumWrites(1);

        Assert::same($this->storedUserId(), 2);
    }

    #[Test]
    public function parentSetBackBeforeSaveKeepsOriginal(): void
    {
        $first = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $second = (new Select($this->orm, 'user'))->wherePK(2)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $profile->user = $second;
        $profile->user = $first;
        $this->captureWriteQueries();
        $this->save($profile);
        $this->assertNumWrites(0);

        Assert::same($this->storedUserId(), 1);
    }

    #[Test]
    public function moveByBothSides(): void
    {
        (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $second = (new Select($this->orm, 'user'))->wherePK(2)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $second->profile = $profile;
        $profile->user = $second;
        $this->save($second);

        Assert::same($this->storedUserId(), 2);
        Assert::same($this->orm->getHeap()->get($profile)->getRelation('user'), $second);
    }

    /**
     * The parent and the child link each other once both are loaded: the clean unsets those links on both sides.
     */
    #[Test]
    public function heapCleanUnsetsRelationsOfBothSides(): void
    {
        $this->orm = $this->orm->with(options: (new Options())
            ->withResolveRelationsFromHeap(true)
            ->withDisposeOnHeapClean(true));
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $this->orm->getHeap()->clean();

        Assert::false(\property_exists($profile, 'user'));
        Assert::false(\property_exists($user, 'profile'));
        Assert::same($profile->image, 'image.png');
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
                Schema::MAPPER => StdMapper::class,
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
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }

    private function storedUserId(): int
    {
        $orm = $this->orm->withHeap(new Heap());
        return (int) (new Select($orm, 'profile'))->wherePK(1)->fetchData()[0]['user_id'];
    }
}
