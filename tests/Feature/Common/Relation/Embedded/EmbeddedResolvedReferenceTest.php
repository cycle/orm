<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\Embedded;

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
 * A lazy embedding already in the heap: the embedding is taken from the heap before hydrating,
 * so the entity and the node hold it as after eager loading, and no reference is kept.
 */
final class EmbeddedResolvedReferenceTest extends OrmTestCase
{
    #[Test]
    public function nodeKeepsEmbeddingResolvedFromHeap(): void
    {
        $credentials = (new Select($this->orm, 'user:credentials'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        Assert::same($user->credentials, $credentials);
        Assert::same($this->orm->getHeap()->get($user)->getRelation('credentials'), $credentials);
    }

    #[Test]
    public function saveAfterLoadQueriesNothing(): void
    {
        (new Select($this->orm, 'user:credentials'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    #[Test]
    public function changeEmbedding(): void
    {
        (new Select($this->orm, 'user:credentials'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->credentials->username = 'changed';
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumWrites(1);

        Assert::same($this->storedCredentials(), ['changed', 'pass1']);
    }

    #[Test]
    public function replaceEmbedding(): void
    {
        (new Select($this->orm, 'user:credentials'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->credentials = $this->orm->make('user:credentials', ['username' => 'new', 'password' => 'secret']);
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumWrites(1);

        Assert::same($this->storedCredentials(), ['new', 'secret']);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', [
            'id' => 'primary',
            'email' => 'string',
            'creds_username' => 'string',
            'creds_password' => 'string',
        ]);
        $this->getDatabase()->table('user')->insertMultiple(
            ['email', 'creds_username', 'creds_password'],
            [['first@world.com', 'user1', 'pass1']],
        );

        $this->orm = $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email'],
                Schema::RELATIONS => [
                    'credentials' => [
                        Relation::TYPE => Relation::EMBEDDED,
                        Relation::TARGET => 'user:credentials',
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [],
                    ],
                ],
            ],
            'user:credentials' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id' => 'id', 'username' => 'creds_username', 'password' => 'creds_password'],
                Schema::RELATIONS => [],
            ],
        ]));
        $this->orm = $this->orm->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }

    /**
     * @return array{string, string}
     */
    private function storedCredentials(): array
    {
        $row = $this->getDatabase()->table('user')->select('creds_username', 'creds_password')
            ->where('id', 1)->fetchAll()[0];
        return [$row['creds_username'], $row['creds_password']];
    }
}
