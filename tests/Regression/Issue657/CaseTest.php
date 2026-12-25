<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue657;

use Cycle\ORM\Select;
use Cycle\ORM\Service\IndexProviderInterface;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * An embedded role has no primary key: loading it must not use `null` as an array offset,
 * which PHP 8.5 deprecates.
 */
final class CaseTest extends OrmTestCase
{
    #[Test]
    public function testEmbeddedRoleHasNoNullIndex(): void
    {
        $indexes = $this->orm->getService(IndexProviderInterface::class)->getIndexes(Entity\Address::ROLE);

        Assert::same($indexes, []);
    }

    #[Test]
    public function testLoadingEmbeddedUsesNoNullOffset(): void
    {
        $orders = $this->collectNullOffsets(
            fn(): array => (new Select($this->orm, Entity\Order::class))->orderBy('id')->fetchAll(),
        );

        Assert::count($orders, 2);
        Assert::same($orders[0]->address->city, 'Moscow');
        Assert::same($orders[1]->address->zip, '190000');
    }

    #[Test]
    public function testSavingEmbeddedUsesNoNullOffset(): void
    {
        $order = (new Select($this->orm, Entity\Order::class))->wherePK(1)->fetchOne();
        $order->address->city = 'Kazan';

        $this->collectNullOffsets(fn() => $this->save($order));

        $city = $this->getDatabase()->table('orders')->select('city')->where('id', 1)->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same($city, ['Kazan']);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('orders', [
            'id' => 'primary',
            'city' => 'string',
            'zip' => 'string',
        ]);
        $this->getDatabase()->table('orders')->insertMultiple(
            ['city', 'zip'],
            [
                ['Moscow', '101000'],
                ['Saint Petersburg', '190000'],
            ],
        );

        $this->loadSchema(__DIR__ . '/schema.php');
    }

    /**
     * Runs the callback and fails on any `null` used as an array offset, which PHP 8.5 deprecates.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function collectNullOffsets(callable $callback): mixed
    {
        $offsets = [];
        \set_error_handler(static function (int $no, string $message, string $file, int $line) use (&$offsets): bool {
            if (!\str_starts_with($message, 'Using null as')) {
                return false;
            }
            $offsets[] = \basename($file) . ':' . $line;
            return true;
        }, \E_DEPRECATED);

        try {
            $result = $callback();
        } finally {
            \restore_error_handler();
        }

        Assert::same($offsets, []);
        return $result;
    }
}
