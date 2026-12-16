<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit;

use Cycle\ORM\Exception\SchemaException;
use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Tests\Fixtures\Profile;
use Cycle\ORM\Tests\Fixtures\User;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

#[Test]
final class SchemaTest
{
    public function testSchema(): void
    {
        $schema = new Schema([
            User::class => [
                SchemaInterface::ENTITY => 'value',
                SchemaInterface::ROLE => 'user',
            ],
        ]);

        Assert::same($schema->define(User::class, SchemaInterface::ENTITY), 'value');
    }

    public function testEntity(): void
    {
        $schema = new Schema([
            'user' => [
                SchemaInterface::ENTITY => User::class,
            ],
        ]);

        Assert::same($schema->define('user', SchemaInterface::ENTITY), User::class);
        Assert::same($schema->define(User::class, SchemaInterface::ENTITY), User::class);
    }

    public function testSchemaException(): void
    {
        Expect::exception(SchemaException::class);

        $schema = new Schema([
            User::class => [
                SchemaInterface::ENTITY => 'value',
            ],
        ]);

        $schema->define(Profile::class, SchemaInterface::ENTITY);
    }

    public function undefinedRoleIsRejected(): void
    {
        $schema = new Schema(['user' => [SchemaInterface::ENTITY => User::class]]);

        Expect::exception(SchemaException::class)->withMessage('Undefined schema `profile`, not found.');

        $schema->define('profile', SchemaInterface::TABLE);
    }

    public function roleWithoutRelationsHasNoRelationNames(): void
    {
        $schema = new Schema(['user' => [SchemaInterface::ENTITY => User::class]]);

        Assert::same($schema->getRelations('user'), []);
    }

    public function exportedSchemaIsRestored(): void
    {
        $schema = new Schema([
            User::class => [
                SchemaInterface::ENTITY => User::class,
                SchemaInterface::ROLE => 'user',
                SchemaInterface::TABLE => 'users',
            ],
        ]);

        $restored = eval('return ' . \var_export($schema, true) . ';');

        Assert::instanceOf($restored, Schema::class);
        Assert::same($restored->define(User::class, SchemaInterface::TABLE), 'users');
        Assert::same($restored->toArray(), $schema->toArray());
    }

    public function exportedSchemaKeepsInheritedRoles(): void
    {
        $schema = new Schema([
            'person' => [SchemaInterface::ENTITY => 'person'],
            'employee' => [SchemaInterface::ENTITY => 'employee', SchemaInterface::PARENT => 'person'],
            'manager' => [SchemaInterface::ENTITY => 'manager', SchemaInterface::PARENT => 'employee'],
        ]);

        $restored = eval('return ' . \var_export($schema, true) . ';');

        Assert::same($restored->getInheritedRoles('person'), ['employee' => ['manager' => []]]);
        Assert::same($restored->getInheritedRoles('employee'), ['manager' => []]);
    }

    public function exportedSchemaKeepsTheClassOfSingleTableChild(): void
    {
        $schema = new Schema([
            'user' => [
                SchemaInterface::ENTITY => User::class,
                SchemaInterface::CHILDREN => ['profile' => Profile::class],
            ],
            'profile' => [SchemaInterface::ENTITY => Profile::class],
        ]);

        $restored = eval('return ' . \var_export($schema, true) . ';');

        Assert::same($schema->define('profile', SchemaInterface::ENTITY), Profile::class);
        Assert::same($restored->define('profile', SchemaInterface::ENTITY), Profile::class);
    }

    public function testSchemaNull(): void
    {
        $schema = new Schema([
            User::class => [
                SchemaInterface::ENTITY => 'value',
                SchemaInterface::ROLE => 'user',
            ],
        ]);

        Assert::null($schema->define(User::class, SchemaInterface::MAPPER));
    }

    public function testToArray(): void
    {
        $schema = new Schema([
            User::class => [
                SchemaInterface::ENTITY => User::class,
                SchemaInterface::ROLE => 'user',
            ],
        ]);

        Assert::same($schema->toArray(), [
            'user' => [
                SchemaInterface::ENTITY => User::class,
            ],
        ]);
    }
}
