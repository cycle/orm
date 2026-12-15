<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\HasOne;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Reference\EmptyReference;
use Cycle\ORM\Reference\Reference;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * An eager-loaded HasOne whose child the heap cannot find by the parent keys: no `Schema::FIND_BY_KEYS`.
 */
final class HasOneEagerReferenceTest extends OrmTestCase
{
    #[Test]
    public function referenceOfSameChildStoresChildChanges(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();
        $profile = $user->profile;

        $profile->image = 'changed.png';
        $user->profile = $reference = new Reference('profile', ['user_id' => 1]);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, 1, 'changed.png']]);
        Assert::same($reference->getValue(), $profile);
    }

    #[Test]
    public function referenceOfSameChildQueriesNothing(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();

        $user->profile = new Reference('profile', ['user_id' => 1]);
        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    #[Test]
    public function referenceOfDetachedChildKeepsChild(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();
        $this->orm->getHeap()->detach($user->profile);

        $user->profile = new Reference('profile', ['user_id' => 1]);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, 1, 'image.png']]);
    }

    /**
     * A scope with other keys than the parent keys does not say it is the same child, even when it finds it.
     */
    #[Test]
    public function referenceWithOtherScopeIsLoaded(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();
        $profile = $user->profile;

        $user->profile = $reference = new Reference('profile', ['user_id' => 1, 'image' => 'image.png']);
        $this->captureReadQueries();
        $this->save($user);
        $this->assertNumReads(1);

        Assert::same($reference->getValue(), $profile);
        Assert::same($this->storedProfiles(), [[1, 1, 'image.png']]);
    }

    #[Test]
    public function emptyReferenceRemovesChild(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();

        $user->profile = new EmptyReference('profile', null);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png']]);
    }

    #[Test]
    public function referenceResolvedToNullRemovesChild(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();

        $reference = new Reference('profile', ['user_id' => 1]);
        $reference->setValue(null);
        $user->profile = $reference;
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png']]);
    }

    #[Test]
    public function referenceResolvedToAnotherChildReplacesChild(): void
    {
        $user = (new Select($this->orm, 'user'))->load('profile')->wherePK(1)->fetchOne();

        $reference = new Reference('profile', ['user_id' => 1]);
        $reference->setValue($this->orm->make('profile', ['image' => 'new.png']));
        $user->profile = $reference;
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null, 'image.png'], [2, 1, 'new.png']]);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string']);
        $this->getDatabase()->table('user')->insertMultiple(['email'], [['first@world.com']]);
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
                Schema::RELATIONS => [],
            ],
        ]));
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
