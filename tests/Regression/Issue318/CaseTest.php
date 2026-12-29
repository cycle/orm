<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue318;

use Cycle\Testing\ORM\OrmTestCase;
use Ramsey\Uuid\Uuid;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * @link https://github.com/cycle/orm/issues/318
 */
final class CaseTest extends OrmTestCase
{
    #[Test]
    public function testSelect(): void
    {
        $groupUuid = Uuid::uuid4();
        $userUuid = Uuid::uuid4();

        $this
            ->getDatabase()
            ->table('users')
            ->insertOne(['uuid' => $userUuid->toString(), 'login' => 'user_1']);
        $this
            ->getDatabase()
            ->table('groups')
            ->insertMultiple(['uuid', 'title'], [[$groupUuid->toString(), 'group_1']]);
        $this
            ->getDatabase()
            ->table('user_groups')
            ->insertMultiple(['user_uuid', 'group_uuid'], [[$userUuid->toString(), $groupUuid->toString()]]);

        $user = $this->orm->getRepository(Entity\User::class)
            ->findByPK($userUuid);
        $groups = $user->groups;

        Assert::equals($groups[0]->uuid, $groupUuid);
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
        // Make tables
        $this->makeTable('users', [
            'uuid' => 'string(36)',
            'login' => 'string',
        ], pk: ['uuid']);

        $this->makeTable('groups', [
            'uuid' => 'string(36)',
            'title' => 'string',
        ], pk: ['uuid']);

        // Two keys of 255 characters exceed the index key of Firebird with 8 KB pages.
        $this->makeTable('user_groups', [
            'user_uuid' => 'string(36)',
            'group_uuid' => 'string(36)',
        ], pk: ['user_uuid', 'group_uuid']);
    }
}
