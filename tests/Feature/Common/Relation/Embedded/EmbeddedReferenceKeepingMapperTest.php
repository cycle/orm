<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\Embedded;

use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\ORM\Tests\Fixtures\ReferenceKeepingMapper;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * A mapper resolves the embedding from the heap while hydrating but keeps the reference in the entity.
 */
final class EmbeddedReferenceKeepingMapperTest extends OrmTestCase
{
    #[Test]
    public function saveAfterLoadWritesNothing(): void
    {
        $credentials = (new Select($this->orm, 'user:credentials'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumWrites(0);

        Assert::same($this->orm->getHeap()->get($user)->getRelation('credentials'), $credentials);
    }

    #[Test]
    public function changeEmbedding(): void
    {
        (new Select($this->orm, 'user:credentials'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $user->credentials->getValue()->username = 'changed';
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumWrites(1);

        $row = $this->getDatabase()->table('user')->select('creds_username')->where('id', 1)->fetchAll()[0];
        Assert::same($row['creds_username'], 'changed');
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
                Schema::MAPPER => ReferenceKeepingMapper::class,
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
    }
}
