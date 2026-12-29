<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue416;

use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Ramsey\Uuid\Uuid;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * @link https://github.com/cycle/orm/issues/416
 */
final class CaseTest extends OrmTestCase
{
    #[Test]
    public function testSelect(): void
    {
        $uuid = Uuid::uuid7();
        $identity = new Entity\Identity($uuid);
        $profile = new Entity\Profile($uuid);
        $account = new Entity\Account($uuid, 'test@mail.com', \md5('password'));
        $identity->profile = $profile;
        $identity->account = $account;

        $this->save($identity);

        // Note: heap cleaning fixes this issue
        // $this->orm->getHeap()->clean();

        // Get entity
        (new Select($this->orm, Entity\Account::class))
            ->load('identity.profile')
            ->wherePK((string) $uuid)
            ->fetchOne();

        // There is no any exception like this:
        // [Cycle\ORM\Exception\MapperException]
        // Can't hydrate an entity because property and value types are incompatible.
        //
        // [TypeError]
        // Cannot assign Cycle\ORM\Reference\Reference to property
        // Cycle\ORM\Tests\Regression\Issue416\Entity\Profile::$identity of type
        // Cycle\ORM\Tests\Regression\Issue416\Entity\Identity
        Assert::true(true);

        // To avoid `Entity and State are not in sync` exception
        $this->orm->getHeap()->clean();
    }

    #[BeforeTest]
    public function setUp(): void
    {
        // Init DB
        $this->makeTables();

        $this->loadSchema(__DIR__ . '/schema.php');
    }

    private function makeTables(): void
    {
        $this->makeTable(Entity\Identity::ROLE, [
            'uuid' => 'string,primary',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime,nullable',
        ]);

        $this->makeTable(Entity\Account::ROLE, [
            'uuid' => 'string,primary',
            'email' => 'string',
            'password_hash' => 'string',
            'updated_at' => 'datetime',
        ]);
        $this->makeFK(
            Entity\Account::ROLE,
            'uuid',
            Entity\Identity::ROLE,
            'uuid',
            'NO ACTION',
            'NO ACTION',
        );

        $this->makeTable(Entity\Profile::ROLE, [
            'uuid' => 'string,primary',
            'updated_at' => 'datetime',
            'first_name' => 'string,nullable', // Oracle stores an empty string as NULL
            'last_name' => 'string,nullable',
        ]);
        $this->makeFK(
            Entity\Profile::ROLE,
            'uuid',
            Entity\Identity::ROLE,
            'uuid',
            'NO ACTION',
            'NO ACTION',
        );
    }
}
