<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\ORM;

use Cycle\ORM\Mapper\ClasslessMapper;
use Cycle\ORM\Mapper\DisposingMapperInterface;
use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Options;
use Cycle\ORM\ORM;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\ORM\Tests\Fixtures\Profile;
use Cycle\ORM\Tests\Fixtures\User;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A user and its profile link each other once loaded: {@see Options::withDisposeOnHeapClean()} unsets both links.
 */
final class DisposeOnHeapCleanTest extends OrmTestCase
{
    #[Test]
    public function cleanUnsetsRelationsOfProxyEntities(): void
    {
        $this->useMapper(Mapper::class, dispose: true);
        [$user, $profile] = $this->loadPair();

        $this->orm->getHeap()->clean();

        Assert::false((new \ReflectionProperty(User::class, 'profile'))->isInitialized($user));
        Assert::false((new \ReflectionProperty(Profile::class, 'user'))->isInitialized($profile));
        Assert::same($profile->image, 'image.png');
    }

    #[Test]
    public function cleanUnsetsRelationsOfStdEntities(): void
    {
        $this->useMapper(StdMapper::class, dispose: true);
        [$user, $profile] = $this->loadPair();

        $this->orm->getHeap()->clean();

        Assert::false(\property_exists($user, 'profile'));
        Assert::false(\property_exists($profile, 'user'));
        Assert::same($profile->image, 'image.png');
    }

    #[Test]
    public function cleanUnsetsRelationsOfClasslessEntities(): void
    {
        $this->useMapper(ClasslessMapper::class, dispose: true);
        [$user, $profile] = $this->loadPair();

        $this->orm->getHeap()->clean();

        Assert::false((new \ReflectionProperty($user, 'profile'))->isInitialized($user));
        Assert::false((new \ReflectionProperty($profile, 'user'))->isInitialized($profile));
        Assert::same($profile->image, 'image.png');
    }

    /**
     * @param class-string $mapper
     */
    #[Test]
    #[DataSet([Mapper::class], 'proxy')]
    #[DataSet([StdMapper::class], 'std')]
    #[DataSet([ClasslessMapper::class], 'classless')]
    public function cleanFreesLinkedEntitiesWithoutGarbageCollector(string $mapper): void
    {
        $this->useMapper($mapper, dispose: true);
        [$user, $profile] = $this->loadPair();
        $weakUser = \WeakReference::create($user);
        $weakProfile = \WeakReference::create($profile);
        unset($user, $profile);

        \gc_disable();
        try {
            $this->orm->getHeap()->clean();

            Assert::null($weakUser->get());
            Assert::null($weakProfile->get());
        } finally {
            \gc_enable();
        }
    }

    #[Test]
    public function cleanDropsReferenceOfLazyRelation(): void
    {
        $this->useMapper(Mapper::class, dispose: true);
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();

        $this->orm->getHeap()->clean();

        $this->captureReadQueries();
        try {
            $profile->user;
            Assert::fail('The relation is read from a disposed entity.');
        } catch (\Error $e) {
            Assert::string($e->getMessage())->contains('must not be accessed before initialization');
        }
        $this->assertNumReads(0);
    }

    /**
     * An entity can be in the heaps of two ORMs, and each of them disposes of it.
     *
     * @param class-string $mapper
     */
    #[Test]
    #[DataSet([Mapper::class], 'proxy')]
    #[DataSet([StdMapper::class], 'std')]
    #[DataSet([ClasslessMapper::class], 'classless')]
    public function entityIsDisposedOfTwice(string $mapper): void
    {
        $this->useMapper($mapper, dispose: true);
        [, $profile] = $this->loadPair();
        $disposer = $this->orm->getMapper('profile');
        \assert($disposer instanceof DisposingMapperInterface);

        $disposer->dispose($profile);
        $disposer->dispose($profile);

        Assert::same($profile->image, 'image.png');
    }

    #[Test]
    public function cleanUnsetsPrivateRelation(): void
    {
        $this->useMapper(Mapper::class, dispose: true);
        $user = (new Select($this->orm, 'user'))->load('privateRelation')->wherePK(1)->fetchOne();
        $property = new \ReflectionProperty(User::class, 'privateRelation');
        Assert::true($property->isInitialized($user));

        $this->orm->getHeap()->clean();

        Assert::false($property->isInitialized($user));
    }

    /**
     * An entity the user made is of the entity class itself, not of its proxy.
     *
     * @param class-string $mapper
     */
    #[Test]
    #[DataSet([Mapper::class], 'proxy')]
    #[DataSet([ClasslessMapper::class], 'classless')]
    public function cleanUnsetsRelationsOfEntityMadeByUser(string $mapper): void
    {
        $this->useMapper($mapper, dispose: true);
        $user = new User();
        $user->email = 'new@world.com';
        $user->balance = 1;
        $user->profile = new LinkedProfile();
        $user->profile->image = 'new.png';
        $this->save($user);

        $this->orm->getHeap()->clean();

        Assert::false((new \ReflectionProperty(User::class, 'profile'))->isInitialized($user));
        Assert::false(\property_exists($user, '__cycle_orm_rel_data'));
        Assert::same($user->email, 'new@world.com');
    }

    #[Test]
    public function relationsStayWithoutOption(): void
    {
        $this->useMapper(Mapper::class, dispose: false);
        [$user, $profile] = $this->loadPair();

        $this->orm->getHeap()->clean();

        Assert::same($user->profile, $profile);
        Assert::same($profile->user, $user);
    }

    /**
     * A heap cloned for another ORM starts empty: the entities of the original keep their relations.
     */
    #[Test]
    public function anotherOrmKeepsRelationsOfOriginalHeap(): void
    {
        $this->useMapper(Mapper::class, dispose: true);
        [$user, $profile] = $this->loadPair();

        $this->orm->with();
        clone $this->orm;

        Assert::same($user->profile, $profile);
        Assert::same($profile->user, $user);
        Assert::true($this->orm->getHeap()->has($user));
    }

    /**
     * The other ORM gets a copy of the heap: the original keeps its entities and its clean hook.
     */
    #[Test]
    public function anotherOrmDoesNotTakeHeapOfOriginal(): void
    {
        $this->useMapper(StdMapper::class, dispose: true);
        [$user, $profile] = $this->loadPair();
        $heap = $this->orm->getHeap();

        $orm = $this->orm->with(heap: $heap, options: new Options());

        Assert::notSame($orm->getHeap(), $heap);
        Assert::true($heap->has($user));
        Assert::same($user->profile, $profile);

        $heap->clean();
        Assert::false(\property_exists($user, 'profile'));
    }

    #[Test]
    public function ormDestroyUnsetsRelations(): void
    {
        $this->useMapper(StdMapper::class, dispose: true);
        [$user, $profile] = $this->loadPair();
        $orm = $this->orm->with();
        \assert($orm instanceof ORM);
        $other = (new Select($orm, 'user'))->load('profile.user')->wherePK(1)->fetchOne();

        $orm->destroy();

        Assert::false(\property_exists($other, 'profile'));
        Assert::same($user->profile, $profile);
    }

    /**
     * An entity the user keeps after the ORM is gone does not hold the mappers, and the database through them.
     *
     * @param class-string $mapperClass
     */
    #[Test]
    #[DataSet([Mapper::class], 'proxy')]
    #[DataSet([StdMapper::class], 'std')]
    #[DataSet([ClasslessMapper::class], 'classless')]
    public function keptEntityHoldsNoMapperAfterOrmDestroy(string $mapperClass): void
    {
        $this->useMapper($mapperClass, dispose: true);
        $orm = $this->orm->with();
        \assert($orm instanceof ORM);
        $user = (new Select($orm, 'user'))->load('profile.user')->wherePK(1)->fetchOne();
        $mapper = \WeakReference::create($orm->getMapper('profile'));

        $orm->destroy();
        unset($orm);
        \gc_collect_cycles();

        // Not `Assert::null()`: on a failure it would render the whole ORM and run out of memory.
        Assert::true($mapper->get() === null);
        Assert::same($user->email, 'hello@world.com');
    }

    #[BeforeTest]
    public function createTables(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string', 'balance' => 'float']);
        $this->getDatabase()->table('user')->insertMultiple(['email', 'balance'], [['hello@world.com', 100]]);
        $this->makeTable('profile', ['id' => 'primary', 'user_id' => 'integer', 'image' => 'string']);
        $this->getDatabase()->table('profile')->insertMultiple(['user_id', 'image'], [[1, 'image.png']]);
    }

    /**
     * @return array{object, object} The user and its profile, linked to each other.
     */
    private function loadPair(): array
    {
        $user = (new Select($this->orm, 'user'))->load('profile.user')->wherePK(1)->fetchOne();
        // Not `Assert::same()`: the assertion history would keep the entity alive.
        Assert::true($user->profile->user === $user);

        return [$user, $user->profile];
    }

    /**
     * @param class-string $mapper
     */
    private function useMapper(string $mapper, bool $dispose): void
    {
        $entity = static fn(string $class): array => $mapper === StdMapper::class ? [] : [Schema::ENTITY => $class];

        $this->orm = $this->withSchema(new Schema([
            'user' => $entity(User::class) + [
                Schema::MAPPER => $mapper,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email', 'balance'],
                Schema::RELATIONS => [
                    'profile' => [
                        Relation::TYPE => Relation::HAS_ONE,
                        Relation::TARGET => 'profile',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                    'privateRelation' => [
                        Relation::TYPE => Relation::HAS_ONE,
                        Relation::TARGET => 'profile',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                ],
            ],
            'profile' => $entity(LinkedProfile::class) + [
                Schema::MAPPER => $mapper,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'profile',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'image'],
                Schema::RELATIONS => [
                    'user' => [
                        Relation::TYPE => Relation::BELONGS_TO,
                        Relation::TARGET => 'user',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'user_id',
                            Relation::OUTER_KEY => 'id',
                        ],
                    ],
                ],
            ],
        ]))->with(options: (new Options())->withDisposeOnHeapClean($dispose));
    }
}

/**
 * Declares its foreign key: the ORM catches an exception for an undeclared property, and Xdebug in the develop mode
 * keeps the entity alive with it.
 */
class LinkedProfile extends Profile
{
    public $user_id;
}
