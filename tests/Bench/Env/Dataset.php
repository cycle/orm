<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Env;

/**
 * The same schema and rows for every contender: 1000 users with 10 posts each.
 *
 * Post `n` belongs to user `ceil(n / 10)`, so the first 100 posts reference 10 users.
 */
final class Dataset
{
    public const USERS = 1000;
    public const POSTS_PER_USER = 10;
    public const DATE = '2026-01-01 12:00:00';

    private const DDL = [
        'CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL,
            age INTEGER NOT NULL,
            created_at TEXT NOT NULL
        )',
        'CREATE TABLE posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users (id),
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            created_at TEXT NOT NULL
        )',
        'CREATE INDEX posts_user_id ON posts (user_id)',
    ];

    /**
     * @param \Closure(string): mixed $execute Runs one SQL statement on the contender's own connection.
     */
    public static function load(\Closure $execute): void
    {
        foreach (self::DDL as $sql) {
            $execute($sql);
        }

        $date = self::DATE;
        foreach (\array_chunk(\range(1, self::USERS), 100) as $ids) {
            $execute('INSERT INTO users (id, name, email, age, created_at) VALUES ' . \implode(', ', \array_map(
                static fn(int $id): string => \sprintf("(%d, 'User %d', 'user%d@example.com', %d, '%s')", $id, $id, $id, 18 + $id % 50, $date),
                $ids,
            )));

            $posts = [];
            foreach ($ids as $id) {
                for ($i = 1; $i <= self::POSTS_PER_USER; ++$i) {
                    $posts[] = \sprintf("(%d, 'Post %d of user %d', '%s', '%s')", $id, $i, $id, \str_repeat('Lorem ipsum ', 20), $date);
                }
            }
            $execute('INSERT INTO posts (user_id, title, body, created_at) VALUES ' . \implode(', ', $posts));
        }
    }
}
