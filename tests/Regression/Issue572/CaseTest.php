<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue572;

use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * Readonly fields are hydrated once, from the scope of the declaring class, and keep their values afterwards.
 *
 * @link https://github.com/cycle/orm/issues/572
 */
final class CaseTest extends OrmTestCase
{
    #[Test]
    public function newEntityWithReadonlyFieldsIsSaved(): void
    {
        $account = new Entity\Account('alice', 'alice@example.com');

        $this->save($account);

        Assert::same($account->id, 1);
        Assert::same($this->getDatabase()->table('account')->select('name', 'email')->fetchAll(), [
            ['name' => 'alice', 'email' => 'alice@example.com'],
        ]);
    }

    #[Test]
    public function readonlyFieldsOfLoadedEntityAreHydrated(): void
    {
        $this->insertAccount();

        $account = $this->fetchAccount();

        Assert::same($account->name, 'bob');
        Assert::same($account->email(), 'bob@example.com');
    }

    #[Test]
    public function loadedEntityWithReadonlyFieldsIsUpdated(): void
    {
        $this->insertAccount();
        $account = $this->fetchAccount();
        $account->status = 'active';

        $this->captureWriteQueries();
        $this->save($account);

        $this->assertNumWrites(1);
        Assert::same($this->getDatabase()->table('account')->select('status')->fetchAll(), [
            ['status' => 'active'],
        ]);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable(Entity\Account::ROLE, [
            'id' => 'primary',
            'name' => 'string',
            'email' => 'string',
            'status' => 'string',
        ]);

        $this->loadSchema(__DIR__ . '/schema.php');
    }

    private function insertAccount(): void
    {
        $this->getDatabase()->table('account')->insertOne([
            'name' => 'bob',
            'email' => 'bob@example.com',
            'status' => 'new',
        ]);
    }

    private function fetchAccount(): Entity\Account
    {
        $account = (new Select($this->orm, Entity\Account::class))->wherePK(1)->fetchOne();
        \assert($account instanceof Entity\Account);

        return $account;
    }
}
