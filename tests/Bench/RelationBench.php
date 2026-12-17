<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench;

use Cycle\ORM\Select;
use Cycle\ORM\Tests\Bench\Env\CycleEnv;
use Cycle\ORM\Tests\Bench\Env\DoctrineEnv;
use Cycle\ORM\Tests\Bench\Env\PdoEnv;
use Cycle\ORM\Tests\Bench\Fixture\Cycle;
use Cycle\ORM\Tests\Bench\Fixture\Doctrine;
use Testo\Bench;

/**
 * Reading entities together with their relations. Every call starts from an empty identity map.
 */
final class RelationBench
{
    /**
     * 100 posts with their authors in one JOIN query.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'belongsToEagerDoctrine'],
            'pdo' => [self::class, 'belongsToEagerPdo'],
        ],
        arguments: [100],
        calls: 100,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function belongsToEager(int $limit): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $orm->getRepository(Cycle\Post::class)->select()
            ->load('author', ['method' => Select::SINGLE_QUERY])
            ->orderBy('id')
            ->limit($limit)
            ->fetchAll();
    }

    public static function belongsToEagerDoctrine(int $limit): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $em->createQuery('SELECT p, a FROM ' . Doctrine\Post::class . ' p JOIN p.author a ORDER BY p.id')
            ->setMaxResults($limit)
            ->getResult();
    }

    public static function belongsToEagerPdo(int $limit): void
    {
        $statement = PdoEnv::statement(
            'SELECT p.*, u.name AS u_name, u.email AS u_email, u.age AS u_age, u.created_at AS u_created_at
            FROM posts p JOIN users u ON u.id = p.user_id ORDER BY p.id LIMIT ?',
        );
        $statement->execute([$limit]);
        $users = [];
        foreach ($statement->fetchAll() as $row) {
            $post = PdoEnv::post($row);
            $post->author = $users[$post->userId] ??= PdoEnv::user([
                'id' => $row['user_id'],
                'name' => $row['u_name'],
                'email' => $row['u_email'],
                'age' => $row['u_age'],
                'created_at' => $row['u_created_at'],
            ]);
        }
    }

    /**
     * 20 users with all their posts (200 posts). Each ORM in its idiomatic way:
     * Cycle loads the collection with a second query, Doctrine fetch-joins it.
     */
    #[Bench(
        callables: [
            'cycle (join)' => [self::class, 'hasManyEagerCycleJoin'],
            'doctrine' => [self::class, 'hasManyEagerDoctrine'],
            'pdo' => [self::class, 'hasManyEagerPdo'],
        ],
        arguments: [20],
        calls: 50,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function hasManyEager(int $users): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $orm->getRepository(Cycle\User::class)->select()
            ->load('posts')
            ->where('id', '<=', $users)
            ->fetchAll();
    }

    public static function hasManyEagerCycleJoin(int $users): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $orm->getRepository(Cycle\User::class)->select()
            ->load('posts', ['method' => Select::SINGLE_QUERY])
            ->where('id', '<=', $users)
            ->fetchAll();
    }

    public static function hasManyEagerDoctrine(int $users): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $em->createQuery('SELECT u, p FROM ' . Doctrine\User::class . ' u JOIN u.posts p WHERE u.id <= :users')
            ->setParameter('users', $users)
            ->getResult();
    }

    public static function hasManyEagerPdo(int $users): void
    {
        $statement = PdoEnv::statement('SELECT * FROM users WHERE id <= ?');
        $statement->execute([$users]);
        $byId = [];
        foreach ($statement->fetchAll() as $row) {
            $user = PdoEnv::user($row);
            $byId[$user->id] = $user;
        }

        $statement = PdoEnv::statement('SELECT * FROM posts WHERE user_id <= ?');
        $statement->execute([$users]);
        foreach ($statement->fetchAll() as $row) {
            $post = PdoEnv::post($row);
            $post->author = $byId[$post->userId];
            $byId[$post->userId]->posts[] = $post;
        }
    }

    /**
     * 100 posts, then each author is read through a lazy reference: 10 distinct users loaded on demand.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'belongsToLazyDoctrine'],
            'pdo' => [self::class, 'belongsToLazyPdo'],
        ],
        arguments: [100],
        calls: 100,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function belongsToLazy(int $limit): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $posts = $orm->getRepository(Cycle\Post::class)->select()->orderBy('id')->limit($limit)->fetchAll();
        foreach ($posts as $post) {
            $post->author->name;
        }
    }

    public static function belongsToLazyDoctrine(int $limit): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $posts = $em->createQuery('SELECT p FROM ' . Doctrine\Post::class . ' p ORDER BY p.id')
            ->setMaxResults($limit)
            ->getResult();
        foreach ($posts as $post) {
            $post->author->name;
        }
    }

    public static function belongsToLazyPdo(int $limit): void
    {
        $statement = PdoEnv::statement('SELECT * FROM posts ORDER BY id LIMIT ?');
        $statement->execute([$limit]);
        $users = [];
        foreach ($statement->fetchAll() as $row) {
            $post = PdoEnv::post($row);
            if (!isset($users[$post->userId])) {
                $user = PdoEnv::statement('SELECT * FROM users WHERE id = ?');
                $user->execute([$post->userId]);
                $users[$post->userId] = PdoEnv::user($user->fetch());
            }
            $post->author = $users[$post->userId];
            $post->author->name;
        }
    }
}
