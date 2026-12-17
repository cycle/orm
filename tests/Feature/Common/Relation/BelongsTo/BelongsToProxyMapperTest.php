<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\BelongsTo;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\Options;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\ORM\Tests\Fixtures\Profile;
use Cycle\ORM\Tests\Fixtures\User;
use Cycle\ORM\Transaction;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Expect;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

class BelongsToProxyMapperTest extends OrmTestCase
{
    #[Test]
    public function testFetchRelation(): void
    {
        $selector = new Select($this->orm, Profile::class);
        $selector->orderBy('profile.id');

        Assert::equals($selector->fetchData(), [
            [
                'id' => 1,
                'user_id' => 1,
                'image' => 'image.png',
            ],
            [
                'id' => 2,
                'user_id' => 2,
                'image' => 'second.png',
            ],
            [
                'id' => 3,
                'user_id' => null,
                'image' => 'third.png',
            ],
        ]);
    }

    #[Test]
    public function testFetchPromises(): void
    {
        $selector = new Select($this->orm, Profile::class);
        $selector->orderBy('profile.id');
        [$a, $b, $c] = $selector->fetchAll();

        $aData = $this->extractEntity($a);
        $bData = $this->extractEntity($b);

        Assert::instanceOf($aData['user'], ReferenceInterface::class);
        Assert::instanceOf($bData['user'], ReferenceInterface::class);
        Assert::instanceOf($a->user, User::class);
        Assert::null($b->user);
        Assert::null($c->user);

        $this->captureReadQueries();
        Assert::same($a->user, $a->user);
        Assert::null($b->user);
        $this->assertNumReads(0);

        Assert::equals($a->user->email, 'hello@world.com');
    }

    #[Test]
    public function testFetchPromisesFromHeap(): void
    {
        $selector = new Select($this->orm, Profile::class);
        $selector->orderBy('profile.id');
        [$a, $b, $c] = $selector->fetchAll();

        $aData = $this->extractEntity($a);
        $bData = $this->extractEntity($b);

        Assert::instanceOf($aData['user'], ReferenceInterface::class);
        Assert::instanceOf($bData['user'], ReferenceInterface::class);
        Assert::null($c->user);

        // warm up
        (new Select($this->orm, User::class))->fetchAll();

        $this->captureReadQueries();
        Assert::instanceOf($a->user, User::class);
        Assert::same($a->user, $a->user);
        $this->assertNumReads(0);
        // invalid object can't be cached
        $this->captureReadQueries();
        Assert::null($b->user);
        $this->assertNumReads(1);

        Assert::equals($a->user->email, 'hello@world.com');
    }

    /**
     * A lazy reference is resolved when read: the heap of that moment counts, not the one at load time.
     */
    #[Test]
    public function testPromiseResolvedAfterHeapCleanIsAttached(): void
    {
        $user = (new Select($this->orm, User::class))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, Profile::class))->wherePK(1)->fetchOne();
        $this->orm->getHeap()->clean();

        $related = $profile->user;
        Assert::notSame($related, $user);

        $related->email = 'updated@world.com';
        $this->captureWriteQueries();
        $this->save($related);
        $this->assertNumWrites(1);
    }

    /**
     * A parent already in the heap at load time is set at once, as eager loading sets it, so reading it needs
     * no query.
     */
    #[Test]
    public function testParentInHeapIsSetAtLoad(): void
    {
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
        $user = (new Select($this->orm, User::class))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, Profile::class))->wherePK(1)->fetchOne();

        $this->captureReadQueries();
        Assert::same($profile->user, $user);
        $this->assertNumReads(0);
        Assert::same($this->orm->getHeap()->get($profile)->getRelation('user'), $user);
    }

    #[Test]
    public function testHeapCleanUnsetsRelations(): void
    {
        $this->orm = $this->orm->with(options: (new Options())
            ->withResolveRelationsFromHeap(true)
            ->withDisposeOnHeapClean(true));
        (new Select($this->orm, User::class))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, Profile::class))->wherePK(1)->fetchOne();

        $this->orm->getHeap()->clean();

        Assert::false((new \ReflectionProperty(Profile::class, 'user'))->isInitialized($profile));
        Expect::exception(\Error::class);
        $profile->user;
    }

    /**
     * A heap cloned for another ORM starts empty: the entities of the original keep their relations.
     */
    #[Test]
    public function testOrmWithKeepsRelationsOfOriginalHeap(): void
    {
        $options = (new Options())->withResolveRelationsFromHeap(true)->withDisposeOnHeapClean(true);
        $this->orm = $this->orm->with(options: $options);
        $user = (new Select($this->orm, User::class))->wherePK(1)->fetchOne();
        $profile = (new Select($this->orm, Profile::class))->wherePK(1)->fetchOne();

        $this->orm->with(options: $options);

        Assert::same($profile->user, $user);
        Assert::same($this->orm->getHeap()->get($profile)->getRelation('user'), $user);
    }

    #[Test]
    public function testNoWriteOperations(): void
    {
        $selector = new Select($this->orm, Profile::class);
        $p = $selector->wherePK(1)->fetchOne();

        $this->captureWriteQueries();
        $tr = new Transaction($this->orm);
        $tr->persist($p);
        $tr->run();
        $this->assertNumWrites(0);
    }

    #[Test]
    public function testAssignPromiseAsRelation(): void
    {
        $selector = new Select($this->orm, Profile::class);
        $p = $selector->wherePK(1)->fetchOne();

        $pData = $this->extractEntity($p);
        Assert::instanceOf($pData['user'], ReferenceInterface::class);

        $np = new Profile();
        $np->image = 'new image';

        $this->captureReadQueries();
        $np->user = $pData['user'];
        $this->assertNumReads(0);

        $this->captureWriteQueries();
        $this->captureReadQueries();
        $this->save($np);
        $this->assertNumWrites(1);
        $this->assertNumReads(0);

        $p = (new Select($this->orm->withHeap(new Heap()), Profile::class))->wherePK(4)->fetchOne();

        Assert::instanceOf($p->user, User::class);
        Assert::equals($p->user->email, 'hello@world.com');
    }

    #[Test]
    public function testEditPromised(): void
    {
        $p = (new Select($this->orm, Profile::class))
            ->wherePK(1)->fetchOne();
        $p->user->balance = 400;

        $this->captureWriteQueries();
        $this->captureReadQueries();
        $this->save($p);
        $this->assertNumWrites(1);
        $this->assertNumReads(0);

        $p = (new Select($this->orm->withHeap(new Heap()), Profile::class))
            ->wherePK(1)->fetchOne();

        Assert::same((int) $p->user->balance, 400);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', [
            'id' => 'primary',
            'email' => 'string',
            'balance' => 'float',
        ]);

        $this->makeTable('profile', [
            'id' => 'primary',
            'user_id' => 'integer,null',
            'image' => 'string',
        ]);

        $this->makeTable('nested', [
            'id' => 'primary',
            'profile_id' => 'integer',
            'label' => 'string',
        ]);

        $this->makeFK('nested', 'profile_id', 'profile', 'id');

        $this->getDatabase()->table('user')->insertMultiple(
            ['email', 'balance'],
            [
                ['hello@world.com', 100],
            ],
        );

        $this->getDatabase()->table('profile')->insertMultiple(
            ['user_id', 'image'],
            [
                [1, 'image.png'],
                [2, 'second.png'],
                [null, 'third.png'],
            ],
        );

        $this->getDatabase()->table('nested')->insertMultiple(
            ['profile_id', 'label'],
            [
                [1, 'nested-label'],
            ],
        );

        $this->orm = $this->withSchema(new Schema([
            User::class => [
                Schema::ROLE => 'user',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email', 'balance'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [],
            ],
            Profile::class => [
                Schema::ROLE => 'profile',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'profile',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'image'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'user' => [
                        Relation::TYPE => Relation::BELONGS_TO,
                        Relation::TARGET => User::class,
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'user_id',
                            Relation::OUTER_KEY => 'id',
                            Relation::NULLABLE => true,
                        ],
                    ],
                ],
            ],
        ]));
    }
}
