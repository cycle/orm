<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Support;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\SQLite\MemoryConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager;
use Cycle\ORM\Factory;
use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\ORM;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;

/**
 * An ORM over an in-memory SQLite database with 1000 users of 10 posts each.
 *
 * Post `n` belongs to user `ceil(n / 10)`, so the first 100 posts reference 10 users.
 * Each of the 100 articles has 5 of the first 50 tags; article 101 has all 200 tags. Tags hang on articles, not
 * on posts, so the scenarios of posts load the same relations as before the tags.
 */
final class Environment
{
    public const USERS = 1000;
    public const POSTS_PER_USER = 10;
    public const DATE = '2026-01-01 12:00:00';
    public const TAGS = 200;
    public const TAGS_PER_ARTICLE = 5;
    public const ARTICLE_WITH_ALL_TAGS = 101;

    public static function orm(): ORM
    {
        $dbal = new DatabaseManager(new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => new SQLiteDriverConfig(new MemoryConnectionConfig())],
        ]));
        self::seed($dbal->database());

        $orm = new ORM(new Factory($dbal), new Schema([
            User::class => [
                Schema::ROLE => 'user',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'users',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'name', 'email', 'age', 'createdAt' => 'created_at'],
                Schema::TYPECAST => ['id' => 'int', 'age' => 'int', 'createdAt' => 'datetime'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'posts' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => Post::class,
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'userId',
                        ],
                    ],
                ],
            ],
            Post::class => [
                Schema::ROLE => 'post',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'posts',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'userId' => 'user_id', 'title', 'body', 'createdAt' => 'created_at'],
                Schema::TYPECAST => ['id' => 'int', 'userId' => 'int', 'createdAt' => 'datetime'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'author' => [
                        Relation::TYPE => Relation::BELONGS_TO,
                        Relation::TARGET => User::class,
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => false,
                            Relation::INNER_KEY => 'userId',
                            Relation::OUTER_KEY => 'id',
                        ],
                    ],
                ],
            ],
            Article::class => [
                Schema::ROLE => 'article',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'articles',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'title'],
                Schema::TYPECAST => ['id' => 'int'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'tags' => [
                        Relation::TYPE => Relation::MANY_TO_MANY,
                        Relation::TARGET => Tag::class,
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::THROUGH_ENTITY => ArticleTag::class,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'id',
                            Relation::THROUGH_INNER_KEY => 'articleId',
                            Relation::THROUGH_OUTER_KEY => 'tagId',
                        ],
                    ],
                ],
            ],
            Tag::class => [
                Schema::ROLE => 'tag',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'tags',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'name'],
                Schema::TYPECAST => ['id' => 'int'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [],
            ],
            ArticleTag::class => [
                Schema::ROLE => 'article_tag',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'article_tags',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'articleId' => 'article_id', 'tagId' => 'tag_id'],
                Schema::TYPECAST => ['id' => 'int', 'articleId' => 'int', 'tagId' => 'int'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [],
            ],
        ]));
        $orm->prepareServices();

        return $orm;
    }

    public static function newUser(int $i): User
    {
        $user = new User();
        $user->name = "New user {$i}";
        $user->email = "new{$i}@example.com";
        $user->age = 30;
        $user->createdAt = new \DateTimeImmutable(self::DATE);

        return $user;
    }

    public static function newPost(User $author, int $i): Post
    {
        $post = new Post();
        $post->title = "New post {$i}";
        $post->body = \str_repeat('Lorem ipsum ', 20);
        $post->createdAt = new \DateTimeImmutable(self::DATE);
        $post->author = $author;

        return $post;
    }

    private static function seed(DatabaseInterface $db): void
    {
        $db->execute('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL,
            age INTEGER NOT NULL,
            created_at TEXT NOT NULL
        )');
        $db->execute('CREATE TABLE posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users (id),
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            created_at TEXT NOT NULL
        )');
        $db->execute('CREATE INDEX posts_user_id ON posts (user_id)');

        $date = self::DATE;
        foreach (\array_chunk(\range(1, self::USERS), 100) as $ids) {
            $db->execute('INSERT INTO users (id, name, email, age, created_at) VALUES ' . \implode(', ', \array_map(
                static fn(int $id): string => \sprintf("(%d, 'User %d', 'user%d@example.com', %d, '%s')", $id, $id, $id, 18 + $id % 50, $date),
                $ids,
            )));

            $posts = [];
            foreach ($ids as $id) {
                for ($i = 1; $i <= self::POSTS_PER_USER; ++$i) {
                    $posts[] = \sprintf("(%d, 'Post %d of user %d', '%s', '%s')", $id, $i, $id, \str_repeat('Lorem ipsum ', 20), $date);
                }
            }
            $db->execute('INSERT INTO posts (user_id, title, body, created_at) VALUES ' . \implode(', ', $posts));
        }

        $db->execute('CREATE TABLE articles (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL)');
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
        $db->execute('CREATE TABLE article_tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            article_id INTEGER NOT NULL REFERENCES articles (id),
            tag_id INTEGER NOT NULL REFERENCES tags (id)
        )');
        $db->execute('CREATE INDEX article_tags_article_id ON article_tags (article_id)');
        $db->execute('INSERT INTO articles (id, title) VALUES ' . \implode(', ', \array_map(
            static fn(int $id): string => \sprintf("(%d, 'Article %d')", $id, $id),
            \range(1, self::ARTICLE_WITH_ALL_TAGS),
        )));
        $db->execute('INSERT INTO tags (id, name) VALUES ' . \implode(', ', \array_map(
            static fn(int $id): string => \sprintf("(%d, 'Tag %d')", $id, $id),
            \range(1, self::TAGS),
        )));

        $links = [];
        for ($article = 1; $article < self::ARTICLE_WITH_ALL_TAGS; ++$article) {
            for ($i = 0; $i < self::TAGS_PER_ARTICLE; ++$i) {
                $links[] = \sprintf('(%d, %d)', $article, ($article * 7 + $i * 11) % 50 + 1);
            }
        }
        for ($tag = 1; $tag <= self::TAGS; ++$tag) {
            $links[] = \sprintf('(%d, %d)', self::ARTICLE_WITH_ALL_TAGS, $tag);
        }
        $db->execute('INSERT INTO article_tags (article_id, tag_id) VALUES ' . \implode(', ', $links));
    }
}
