<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\HasOne;

use Cycle\ORM\Exception\RelationException;
use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Options;
use Cycle\ORM\Reference\EmptyReference;
use Cycle\ORM\Reference\Reference;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Expect;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A lazy HasOne whose child is already in the heap: the child is taken from the heap before hydrating,
 * so the entity and the node hold it as after eager loading, and no reference is kept.
 */
final class HasOneResolvedReferenceTest extends OrmTestCase
{
    #[Test]
    public function nodeKeepsChildResolvedFromHeap(): void
    {
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        Assert::same($user->profile, $profile);
        Assert::same($this->orm->getHeap()->get($user)->getRelation('profile'), $profile);
    }

    #[Test]
    public function saveAfterLoadQueriesNothing(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    /**
     * The node holds the child entity, not a reference, so `HasOne::prepare()` compares the scope of the reference
     * assigned with the parent keys and looks the child up in the heap only.
     */
    #[Test]
    public function referenceOfSameChildQueriesNothing(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->profile = new Reference('profile', ['user_id' => 1]);
        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    #[Test]
    public function referenceOfDetachedChildQueriesNothing(): void
    {
        $profile = (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $this->orm->getHeap()->detach($profile);

        $user->profile = new Reference('profile', ['user_id' => 1]);
        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);

        Assert::same($this->storedProfiles(), [[1, 1, 'image.png']]);
    }

    #[Test]
    public function changeChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->profile->image = 'changed.png';
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumWrites(1);

        Assert::same($this->storedProfiles(), [[1, 1, 'changed.png']]);
    }

    #[Test]
    public function replaceChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $profile = $this->orm->make('profile', ['image' => 'new.png']);
        $user->profile = $profile;
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png'], [2, 1, 'new.png']]);
        Assert::same($this->orm->getHeap()->get($user)->getRelation('profile'), $profile);
    }

    #[Test]
    public function removeChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->profile = null;
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png']]);
    }

    #[Test]
    public function emptyReferenceRemovesChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->profile = new EmptyReference('profile', null);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png']]);
    }

    #[Test]
    public function referenceResolvedToNullRemovesChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $reference = new Reference('profile', ['user_id' => 1]);
        $reference->setValue(null);
        $user->profile = $reference;
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png']]);
    }

    #[Test]
    public function referenceResolvedToAnotherChildReplacesChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $reference = new Reference('profile', ['user_id' => 1]);
        $reference->setValue($this->orm->make('profile', ['image' => 'new.png']));
        $user->profile = $reference;
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png'], [2, 1, 'new.png']]);
    }

    /**
     * Only the scope of a reference to the target role says that it points to the same child.
     */
    #[Test]
    public function referenceToAnotherRoleIsRejected(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->profile = new Reference('profile:copy', ['user_id' => 1]);

        Expect::exception(RelationException::class);
        $this->save($user);
    }

    #[Test]
    public function referenceWithNullKeyOfParentWithZeroKeyLoadsChild(): void
    {
        $this->getDatabase()->table('user')->insertOne(['id' => 0, 'email' => 'zero@world.com']);
        $this->getDatabase()->table('profile')->insertOne(['user_id' => 0, 'image' => 'zero.png']);
        (new Select($this->orm, 'profile'))->where('user_id', 0)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(0)->fetchOne();

        $user->profile = new Reference('profile', ['user_id' => null]);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, 1, 'image.png'], [2, null, 'zero.png']]);
    }

    #[Test]
    public function emptyReferenceRemovesEagerLoadedChild(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();

        $user->profile = new EmptyReference('profile', null);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png']]);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        // Not an identity column: a parent with key 0 is inserted, which MySQL and SQL Server refuse for one.
        $this->makeTable('user', ['id' => 'integer', 'email' => 'string'], pk: ['id']);
        $this->getDatabase()->table('user')->insertMultiple(['id', 'email'], [[1, 'first@world.com']]);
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
                Schema::FIND_BY_KEYS => ['user_id'],
                Schema::COLUMNS => ['id', 'user_id', 'image'],
                Schema::RELATIONS => [],
            ],
            'profile:copy' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'profile',
                Schema::PRIMARY_KEY => 'id',
                Schema::FIND_BY_KEYS => ['user_id'],
                Schema::COLUMNS => ['id', 'user_id', 'image'],
                Schema::RELATIONS => [],
            ],
        ]));
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }

    /**
     * @return list<array{int, int|null, string}>
     */
    private function storedProfiles(): array
    {
        $rows = (new Select($this->orm->withHeap(new Heap()), 'profile'))->orderBy('id')->fetchData();
        return \array_map(
            static fn(array $row): array => [
                (int) $row['id'],
                $row['user_id'] === null ? null : (int) $row['user_id'],
                $row['image'],
            ],
            $rows,
        );
    }
}
