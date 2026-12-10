<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Env;

use Cycle\ORM\Tests\Bench\Fixture\Cycle\Post;
use Cycle\ORM\Tests\Bench\Fixture\Cycle\User;

/**
 * Hand-written PDO code mapping rows onto plain objects: the floor no ORM can go below.
 */
final class PdoEnv
{
    private static ?\PDO $pdo = null;

    /** @var array<string, \PDOStatement> */
    private static array $statements = [];

    public static function pdo(): \PDO
    {
        return self::$pdo ??= self::create();
    }

    /**
     * A prepared statement, reused like an ORM reuses its own.
     */
    public static function statement(string $sql): \PDOStatement
    {
        return self::$statements[$sql] ??= self::pdo()->prepare($sql);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function user(array $row): User
    {
        $user = new User();
        $user->id = (int) $row['id'];
        $user->name = $row['name'];
        $user->email = $row['email'];
        $user->age = (int) $row['age'];
        $user->createdAt = new \DateTimeImmutable($row['created_at']);

        return $user;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function post(array $row): Post
    {
        $post = new Post();
        $post->id = (int) $row['id'];
        $post->userId = (int) $row['user_id'];
        $post->title = $row['title'];
        $post->body = $row['body'];
        $post->createdAt = new \DateTimeImmutable($row['created_at']);

        return $post;
    }

    private static function create(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:', options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        Dataset::load(static fn(string $sql): int|false => $pdo->exec($sql));

        return $pdo;
    }
}
