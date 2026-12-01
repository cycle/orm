<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench;

use Cycle\ORM\EntityManager;
use Cycle\ORM\Tests\Bench\Env\CycleEnv;
use Cycle\ORM\Tests\Bench\Env\Dataset;
use Cycle\ORM\Tests\Bench\Env\DoctrineEnv;
use Cycle\ORM\Tests\Bench\Env\PdoEnv;
use Cycle\ORM\Tests\Bench\Fixture\Cycle;
use Cycle\ORM\Tests\Bench\Fixture\Doctrine;
use Testo\Bench;

/**
 * Unit of work: persist, change, delete and flush. Each call runs inside an outer transaction that is
 * rolled back, so the dataset stays the same; the ORM's own transaction becomes a savepoint.
 */
final class WriteBench
{
    /**
     * N new users, no relations.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'insertDoctrine'],
            'pdo' => [self::class, 'insertPdo'],
        ],
        arguments: [100],
        calls: 50,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function insert(int $count): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $db = CycleEnv::db();
        $db->begin();
        $em = new EntityManager($orm);
        for ($i = 0; $i < $count; ++$i) {
            $user = new Cycle\User();
            self::fillUser($user, $i);
            $em->persist($user);
        }
        $em->run();
        $db->rollback();
    }

    public static function insertDoctrine(int $count): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $connection = $em->getConnection();
        $connection->beginTransaction();
        for ($i = 0; $i < $count; ++$i) {
            $user = new Doctrine\User();
            self::fillUser($user, $i);
            $em->persist($user);
        }
        $em->flush();
        $connection->rollBack();
    }

    public static function insertPdo(int $count): void
    {
        $pdo = PdoEnv::pdo();
        $pdo->beginTransaction();
        $statement = PdoEnv::statement('INSERT INTO users (name, email, age, created_at) VALUES (?, ?, ?, ?)');
        for ($i = 0; $i < $count; ++$i) {
            $user = new Cycle\User();
            self::fillUser($user, $i);
            $statement->execute([$user->name, $user->email, $user->age, $user->createdAt->format('Y-m-d H:i:s')]);
            $user->id = (int) $pdo->lastInsertId();
        }
        $pdo->rollBack();
    }

    /**
     * 20 new users with 5 posts each, saved by cascade from the users.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'insertGraphDoctrine'],
            'pdo' => [self::class, 'insertGraphPdo'],
        ],
        arguments: [20, 5],
        calls: 50,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function insertGraph(int $users, int $posts): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $db = CycleEnv::db();
        $db->begin();
        $em = new EntityManager($orm);
        for ($i = 0; $i < $users; ++$i) {
            $user = new Cycle\User();
            self::fillUser($user, $i);
            for ($j = 0; $j < $posts; ++$j) {
                $post = new Cycle\Post();
                self::fillPost($post, $j);
                $post->author = $user;
                $user->posts[] = $post;
            }
            $em->persist($user);
        }
        $em->run();
        $db->rollback();
    }

    public static function insertGraphDoctrine(int $users, int $posts): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $connection = $em->getConnection();
        $connection->beginTransaction();
        for ($i = 0; $i < $users; ++$i) {
            $user = new Doctrine\User();
            self::fillUser($user, $i);
            for ($j = 0; $j < $posts; ++$j) {
                $post = new Doctrine\Post();
                self::fillPost($post, $j);
                $post->author = $user;
                $user->posts->add($post);
            }
            $em->persist($user);
        }
        $em->flush();
        $connection->rollBack();
    }

    public static function insertGraphPdo(int $users, int $posts): void
    {
        $pdo = PdoEnv::pdo();
        $pdo->beginTransaction();
        $insertUser = PdoEnv::statement('INSERT INTO users (name, email, age, created_at) VALUES (?, ?, ?, ?)');
        $insertPost = PdoEnv::statement('INSERT INTO posts (user_id, title, body, created_at) VALUES (?, ?, ?, ?)');
        for ($i = 0; $i < $users; ++$i) {
            $user = new Cycle\User();
            self::fillUser($user, $i);
            $insertUser->execute([$user->name, $user->email, $user->age, $user->createdAt->format('Y-m-d H:i:s')]);
            $user->id = (int) $pdo->lastInsertId();
            for ($j = 0; $j < $posts; ++$j) {
                $post = new Cycle\Post();
                self::fillPost($post, $j);
                $post->author = $user;
                $insertPost->execute([$user->id, $post->title, $post->body, $post->createdAt->format('Y-m-d H:i:s')]);
                $post->id = (int) $pdo->lastInsertId();
                $user->posts[] = $post;
            }
        }
        $pdo->rollBack();
    }

    /**
     * Load 100 users, change one field of each, flush: change tracking plus 100 UPDATE statements.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'updateDoctrine'],
            'pdo' => [self::class, 'updatePdo'],
        ],
        arguments: [100],
        calls: 50,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function update(int $count): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $db = CycleEnv::db();
        $db->begin();
        $em = new EntityManager($orm);
        foreach ($orm->getRepository(Cycle\User::class)->select()->orderBy('id')->limit($count)->fetchAll() as $user) {
            $user->name .= ' (edited)';
            $em->persist($user);
        }
        $em->run();
        $db->rollback();
    }

    public static function updateDoctrine(int $count): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $connection = $em->getConnection();
        $connection->beginTransaction();
        $users = $em->createQuery('SELECT u FROM ' . Doctrine\User::class . ' u ORDER BY u.id')
            ->setMaxResults($count)
            ->getResult();
        foreach ($users as $user) {
            $user->name .= ' (edited)';
        }
        $em->flush();
        $connection->rollBack();
    }

    public static function updatePdo(int $count): void
    {
        $pdo = PdoEnv::pdo();
        $pdo->beginTransaction();
        $select = PdoEnv::statement('SELECT * FROM users ORDER BY id LIMIT ?');
        $select->execute([$count]);
        $update = PdoEnv::statement('UPDATE users SET name = ? WHERE id = ?');
        foreach ($select->fetchAll() as $row) {
            $user = PdoEnv::user($row);
            $user->name .= ' (edited)';
            $update->execute([$user->name, $user->id]);
        }
        $pdo->rollBack();
    }

    /**
     * Load 100 posts and delete them one by one.
     */
    #[Bench(
        callables: [
            'doctrine' => [self::class, 'deleteDoctrine'],
            'pdo' => [self::class, 'deletePdo'],
        ],
        arguments: [100],
        calls: 50,
        iterations: 10,
        tolerance: \INF,
    )]
    public static function delete(int $count): void
    {
        $orm = CycleEnv::orm();
        $orm->getHeap()->clean();
        $db = CycleEnv::db();
        $db->begin();
        $em = new EntityManager($orm);
        foreach ($orm->getRepository(Cycle\Post::class)->select()->orderBy('id')->limit($count)->fetchAll() as $post) {
            $em->delete($post);
        }
        $em->run();
        $db->rollback();
    }

    public static function deleteDoctrine(int $count): void
    {
        $em = DoctrineEnv::em();
        $em->clear();
        $connection = $em->getConnection();
        $connection->beginTransaction();
        $posts = $em->createQuery('SELECT p FROM ' . Doctrine\Post::class . ' p ORDER BY p.id')
            ->setMaxResults($count)
            ->getResult();
        foreach ($posts as $post) {
            $em->remove($post);
        }
        $em->flush();
        $connection->rollBack();
    }

    public static function deletePdo(int $count): void
    {
        $pdo = PdoEnv::pdo();
        $pdo->beginTransaction();
        $select = PdoEnv::statement('SELECT * FROM posts ORDER BY id LIMIT ?');
        $select->execute([$count]);
        $delete = PdoEnv::statement('DELETE FROM posts WHERE id = ?');
        foreach ($select->fetchAll() as $row) {
            $delete->execute([PdoEnv::post($row)->id]);
        }
        $pdo->rollBack();
    }

    private static function fillUser(Cycle\User|Doctrine\User $user, int $i): void
    {
        $user->name = "New user {$i}";
        $user->email = "new{$i}@example.com";
        $user->age = 30;
        $user->createdAt = new \DateTimeImmutable(Dataset::DATE);
    }

    private static function fillPost(Cycle\Post|Doctrine\Post $post, int $j): void
    {
        $post->title = "New post {$j}";
        $post->body = \str_repeat('Lorem ipsum ', 20);
        $post->createdAt = new \DateTimeImmutable(Dataset::DATE);
    }
}
