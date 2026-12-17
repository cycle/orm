<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Env;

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
use Cycle\ORM\Tests\Bench\Fixture\Cycle\Post;
use Cycle\ORM\Tests\Bench\Fixture\Cycle\User;

final class CycleEnv
{
    private static ?ORM $orm = null;

    public static function orm(): ORM
    {
        return self::$orm ??= self::create();
    }

    public static function db(): DatabaseInterface
    {
        return self::orm()->getSource(User::class)->getDatabase();
    }

    private static function create(): ORM
    {
        $dbal = new DatabaseManager(new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => new SQLiteDriverConfig(new MemoryConnectionConfig())],
        ]));
        $db = $dbal->database();
        Dataset::load(static fn(string $sql): int => $db->execute($sql));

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
        ]));
        $orm->prepareServices();

        return $orm;
    }
}
