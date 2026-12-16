<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\HasOne;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Options;
use Cycle\ORM\Reference\Reference;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A lazy HasOne with a string parent key, whose child is taken from the heap before hydrating.
 */
final class HasOneStringKeyResolvedReferenceTest extends OrmTestCase
{
    /**
     * `'1e2'` and `'100'` are equal as numbers but are different keys.
     */
    #[Test]
    public function referenceOfNumericallyEqualKeyMovesChild(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK('100')->fetchOne();

        $user->profile = new Reference('profile', ['user_code' => '1e2']);
        $this->save($user);

        Assert::same($this->storedProfiles(), [[1, null], [2, '100']]);
    }

    #[Test]
    public function referenceOfSameKeyQueriesNothing(): void
    {
        (new Select($this->orm, 'profile'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK('100')->fetchOne();

        $user->profile = new Reference('profile', ['user_code' => '100']);
        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['code' => 'string', 'email' => 'string'], pk: ['code']);
        $this->getDatabase()->table('user')->insertMultiple(
            ['code', 'email'],
            [['100', 'first@world.com'], ['1e2', 'second@world.com']],
        );
        $this->makeTable('profile', ['id' => 'primary', 'user_code' => 'string,null', 'image' => 'string']);
        $this->getDatabase()->table('profile')->insertMultiple(
            ['user_code', 'image'],
            [['100', 'first.png'], ['1e2', 'second.png']],
        );

        $this->orm = $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'code',
                Schema::COLUMNS => ['code', 'email'],
                Schema::RELATIONS => [
                    'profile' => [
                        Relation::TYPE => Relation::HAS_ONE,
                        Relation::TARGET => 'profile',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'code',
                            Relation::OUTER_KEY => 'user_code',
                        ],
                    ],
                ],
            ],
            'profile' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'profile',
                Schema::PRIMARY_KEY => 'id',
                Schema::FIND_BY_KEYS => ['user_code'],
                Schema::COLUMNS => ['id', 'user_code', 'image'],
                Schema::RELATIONS => [],
            ],
        ]));
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }

    /**
     * @return list<array{int, string|null}>
     */
    private function storedProfiles(): array
    {
        $rows = (new Select($this->orm->withHeap(new Heap()), 'profile'))->orderBy('id')->fetchData();
        return \array_map(
            static fn(array $row): array => [(int) $row['id'], $row['user_code']],
            $rows,
        );
    }
}
