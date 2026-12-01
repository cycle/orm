<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Service;

use Cycle\ORM\Heap\Node;
use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Tests\Fixtures\Comment;
use Cycle\ORM\Tests\Fixtures\CompositePK;
use Cycle\ORM\Tests\Fixtures\User;
use Cycle\Testing\ORM\Memory;
use Testo\Assert;
use Testo\Test;

#[Test]
final class EntityFactoryTest
{
    private static int $casts = 0;

    public static function castBalance(mixed $value): float
    {
        ++self::$casts;
        return (float) $value;
    }

    public function loadedEntityIsTakenFromHeapByCompositeKey(): void
    {
        $orm = $this->compositeOrm();
        $entity = $orm->make('composite', ['key1' => 1, 'key2' => 2, 'key3' => 3], Node::MANAGED);

        Assert::same($orm->make('composite', ['key1' => 1, 'key2' => 2], Node::MANAGED), $entity);
    }

    public function partialCompositeKeyMakesNewEntity(): void
    {
        $orm = $this->compositeOrm();
        $entity = $orm->make('composite', ['key1' => 1, 'key2' => 2, 'key3' => 3], Node::MANAGED);

        $other = $orm->make('composite', ['key1' => 1, 'key3' => 4], Node::MANAGED);

        Assert::notSame($other, $entity);
        Assert::same($other->key3, 4);
        Assert::null($other->key2);
    }

    public function loadedEntityIsNotTypecastAgain(): void
    {
        $orm = $this->userOrm();
        self::$casts = 0;
        $user = $orm->make('user', ['id' => 1, 'email' => 'a@example.com', 'balance' => '10'], Node::MANAGED, true);

        $again = $orm->make('user', ['id' => 1, 'email' => 'b@example.com', 'balance' => '20'], Node::MANAGED, true);

        Assert::same($again, $user);
        Assert::same(self::$casts, 1);
        Assert::same($user->email, 'a@example.com');
        Assert::same($user->balance, 10.0);
    }

    public function unresolvedRelationOfLoadedEntityTakesNewData(): void
    {
        $orm = $this->userOrm();
        $user = $orm->make('user', ['id' => 1, 'email' => 'a@example.com', 'balance' => '10'], Node::MANAGED, true);

        $orm->make('user', [
            'id' => 1,
            'email' => 'a@example.com',
            'balance' => '10',
            'comments' => [['id' => 1, 'user_id' => 1, 'message' => 'first']],
        ], Node::MANAGED, true);

        Assert::count($user->comments, 1);
        Assert::same($user->comments[0]->message, 'first');
    }

    private function compositeOrm(): ORMInterface
    {
        return Memory::orm(new Schema([
            'composite' => [
                Schema::ENTITY => CompositePK::class,
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'composite',
                Schema::PRIMARY_KEY => ['key1', 'key2'],
                Schema::COLUMNS => ['key1', 'key2', 'key3'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [],
            ],
        ]));
    }

    private function userOrm(): ORMInterface
    {
        return Memory::orm(new Schema([
            'user' => [
                Schema::ENTITY => User::class,
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email', 'balance'],
                Schema::TYPECAST => ['id' => 'int', 'balance' => [self::class, 'castBalance']],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'comments' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => 'comment',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                ],
            ],
            'comment' => [
                Schema::ENTITY => Comment::class,
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comment',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'message'],
                Schema::TYPECAST => ['id' => 'int', 'user_id' => 'int'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [],
            ],
        ]));
    }
}
