<?php

declare(strict_types=1);

namespace Cycle\ORM\Benchmarks;

use Cycle\ORM\Benchmarks\Support\Environment;
use Cycle\ORM\Benchmarks\Support\User;
use Cycle\ORM\ORM;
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

    #[Expected(instructions: '152.4K', cycles: '234.7K', memory: '5.359KiB')]
    public function benchFindByPk(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->findByPK(500);
    }

    #[DataProvider('rows')]
    #[ExpectedFor('rows-10', instructions: '664.7K', cycles: '982.2K', memory: '9.156KiB')]
    #[ExpectedFor('rows-100', instructions: '6.020M', cycles: '8.768M', memory: '54.31KiB')]
    #[ExpectedFor('rows-1000', instructions: '59.66M', cycles: '86.69M', memory: '497.1KiB')]
    public function benchFindList(int $limit): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit($limit)->fetchAll();
    }

    /**
     * The rows of 100 users that are still in the heap from the previous call.
     */
    #[Expected(instructions: '2.510M', cycles: '3.051M', memory: '86.30KiB')]
    public function benchRefetchList(): void
    {
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchAll();
    }

    /**
     * 100 rows through the query layer without entities.
     */
    #[Expected(instructions: '2.246M', cycles: '2.548M', memory: '129.9KiB')]
    public function benchFetchData(): void
    {
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchData();
    }
}
