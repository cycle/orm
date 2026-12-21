<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench;

use Cycle\ORM\ORM;
use Cycle\ORM\Tests\Bench\Support\Environment;
use Cycle\ORM\Tests\Bench\Support\User;
use Tally\Attribute\Before;
use Tally\Attribute\DataProvider;
use Tally\Attribute\Expected;
use Tally\Attribute\ExpectedFor;
use Tally\Attribute\Warmup;

/**
 * Reading entities without relations. Unless said otherwise, a call starts from an empty heap.
 */
#[Warmup(1)]
final class ReadBench
{
    private ORM $orm;

    /**
     * @return iterable<string, array{int}>
     */
    public static function rows(): iterable
    {
        yield 'rows-10' => [10];
        yield 'rows-100' => [100];
        yield 'rows-1000' => [1000];
    }

    #[Before]
    public function boot(): void
    {
        $this->orm = Environment::orm();
    }

    #[Expected(instructions: '144.3K', cycles: '220.7K', memory: '5.328KiB')]
    public function benchFindByPk(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->findByPK(500);
    }

    #[DataProvider('rows')]
    #[ExpectedFor('rows-10', instructions: '650.7K', cycles: '954.8K', memory: '4.273KiB')]
    #[ExpectedFor('rows-100', instructions: '5.914M', cycles: '8.539M', memory: '9.273KiB')]
    #[ExpectedFor('rows-1000', instructions: '58.64M', cycles: '84.33M', memory: '54.90KiB')]
    public function benchFindList(int $limit): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit($limit)->fetchAll();
    }

    /**
     * The rows of 100 users that are still in the heap from the previous call.
     */
    #[Expected(instructions: '2.443M', cycles: '2.907M', memory: '86.30KiB')]
    public function benchRefetchList(): void
    {
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchAll();
    }

    /**
     * 100 rows through the query layer without entities.
     */
    #[Expected(instructions: '2.249M', cycles: '2.519M', memory: '86.30KiB')]
    public function benchFetchData(): void
    {
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchData();
    }
}
