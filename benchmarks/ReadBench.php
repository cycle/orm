<?php

declare(strict_types=1);

namespace Cycle\ORM\Benchmarks;

use Cycle\ORM\Benchmarks\Support\Environment;
use Cycle\ORM\Benchmarks\Support\User;
use Cycle\ORM\ORM;
use Tally\Attribute\Before;
use Tally\Attribute\DataProvider;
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

    public function benchFindByPk(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->findByPK(500);
    }

    #[DataProvider('rows')]
    public function benchFindList(int $limit): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit($limit)->fetchAll();
    }

    /**
     * The rows of 100 users that are still in the heap from the previous call.
     */
    public function benchRefetchList(): void
    {
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchAll();
    }

    /**
     * 100 rows through the query layer without entities.
     */
    public function benchFetchData(): void
    {
        $this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchData();
    }
}
