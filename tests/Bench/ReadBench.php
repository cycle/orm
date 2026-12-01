<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench;

use Cycle\ORM\Tests\Bench\Env\CycleEnv;
use Cycle\ORM\Tests\Bench\Env\DoctrineEnv;
use Cycle\ORM\Tests\Bench\Env\PdoEnv;
use Cycle\ORM\Tests\Bench\Fixture\Cycle;
use Cycle\ORM\Tests\Bench\Fixture\Doctrine;
use Testo\Bench;

/**
 * Reading entities without relations. Every call starts from an empty identity map,
 * so each row is really hydrated.
 */
final class ReadBench
{
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'findByPkDoctrine'],
            'pdo' => [self::class, 'findByPkPdo'],
        ],
        arguments: [500],
        calls: 2000,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function findByPk(int $id): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $orm->getRepository(Cycle\User::class)->findByPK($id);
    }

    public static function findByPkDoctrine(int $id): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $em->find(Doctrine\User::class, $id);
    }

    public static function findByPkPdo(int $id): void
    {
        $statement = PdoEnv::statement('SELECT * FROM users WHERE id = ?');
        $statement->execute([$id]);
        PdoEnv::user($statement->fetch());
    }

    #[Bench(
        callables: [
            'doctrine' => [self::class, 'findListDoctrine'],
            'pdo' => [self::class, 'findListPdo'],
        ],
        arguments: [10],
        calls: 1000,
        iterations: 10,
        tolerance: \INF,
    )]
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'findListDoctrine'],
            'pdo' => [self::class, 'findListPdo'],
        ],
        arguments: [100],
        calls: 200,
        iterations: 10,
        tolerance: \INF,
    )]
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'findListDoctrine'],
            'pdo' => [self::class, 'findListPdo'],
        ],
        arguments: [1000],
        calls: 20,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function findList(int $limit): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $orm->getRepository(Cycle\User::class)->select()->orderBy('id')->limit($limit)->fetchAll();
    }

    public static function findListDoctrine(int $limit): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $em->createQuery('SELECT u FROM ' . Doctrine\User::class . ' u ORDER BY u.id')
            ->setMaxResults($limit)
            ->getResult();
    }

    public static function findListPdo(int $limit): void
    {
        $statement = PdoEnv::statement('SELECT * FROM users ORDER BY id LIMIT ?');
        $statement->execute([$limit]);
        \array_map(PdoEnv::user(...), $statement->fetchAll());
    }

    /**
     * The same 100 rows fetched again while the entities are still in the identity map.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'refetchListDoctrine'],
        ],
        arguments: [100],
        calls: 200,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function refetchList(int $limit): void
    {
        CycleEnv::orm()->getRepository(Cycle\User::class)->select()->orderBy('id')->limit($limit)->fetchAll();
    }

    public static function refetchListDoctrine(int $limit): void
    {
        DoctrineEnv::em()->createQuery('SELECT u FROM ' . Doctrine\User::class . ' u ORDER BY u.id')
            ->setMaxResults($limit)
            ->getResult();
    }

    /**
     * Rows through the ORM query layer without entities: Cycle `fetchData()`, Doctrine `getArrayResult()`.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'fetchArraysDoctrine'],
            'pdo' => [self::class, 'fetchArraysPdo'],
        ],
        arguments: [100],
        calls: 200,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function fetchArrays(int $limit): void
    {
        CycleEnv::orm()->getRepository(Cycle\User::class)->select()->orderBy('id')->limit($limit)->fetchData();
    }

    public static function fetchArraysDoctrine(int $limit): void
    {
        DoctrineEnv::em()->createQuery('SELECT u FROM ' . Doctrine\User::class . ' u ORDER BY u.id')
            ->setMaxResults($limit)
            ->getArrayResult();
    }

    public static function fetchArraysPdo(int $limit): void
    {
        $statement = PdoEnv::statement('SELECT * FROM users ORDER BY id LIMIT ?');
        $statement->execute([$limit]);
        $statement->fetchAll();
    }
}
