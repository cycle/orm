<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\Morphed;

use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\ORM\Tests\Fixtures\Image;
use Cycle\ORM\Tests\Fixtures\Post;
use Cycle\ORM\Tests\Fixtures\User;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * The heap indexes the outer key of the child without its morph key, and parents of two roles have the same id.
 */
#[Test]
final class MorphedHasOnePartialIndexTest extends OrmTestCase
{
    public function lazyChildBelongsToItsParent(): void
    {
        $this->orm = $this->withSchema($this->morphedSchema(Mapper::class));
        $user = (new Select($this->orm, 'user'))->fetchOne();
        $post = (new Select($this->orm, 'post'))->fetchOne();

        Assert::same($user->image->url, 'user.png');
        Assert::same($post->image->url, 'post.png');
    }

    public function childInHeapIsTakenByItsParentOnly(): void
    {
        $this->orm = $this->withSchema($this->morphedSchema(StdMapper::class));
        $image = (new Select($this->orm, 'image'))->where('parent_type', 'user')->fetchOne();

        $user = (new Select($this->orm, 'user'))->fetchOne();
        $post = (new Select($this->orm, 'post'))->fetchOne();

        Assert::same($user->image, $image);
        Assert::notSame($post->image, $image);
    }

    #[BeforeTest]
    public function createTables(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string']);
        $this->getDatabase()->table('user')->insertMultiple(['email'], [['user@world.com']]);
        $this->makeTable('post', ['id' => 'primary', 'title' => 'string']);
        $this->getDatabase()->table('post')->insertMultiple(['title'], [['post']]);
        $this->makeTable('image', [
            'id' => 'primary',
            'parent_id' => 'integer',
            'parent_type' => 'string',
            'url' => 'string',
        ]);
        $this->getDatabase()->table('image')->insertMultiple(
            ['parent_id', 'parent_type', 'url'],
            [[1, 'post', 'post.png'], [1, 'user', 'user.png']],
        );
    }

    /**
     * @param class-string $mapper
     */
    private function morphedSchema(string $mapper): Schema
    {
        $relations = [
            'image' => [
                Relation::TYPE => Relation::MORPHED_HAS_ONE,
                Relation::TARGET => 'image',
                Relation::LOAD => Relation::LOAD_PROMISE,
                Relation::SCHEMA => [
                    Relation::CASCADE => true,
                    Relation::INNER_KEY => 'id',
                    Relation::OUTER_KEY => 'parent_id',
                    Relation::MORPH_KEY => 'parent_type',
                ],
            ],
        ];

        return new Schema([
            'user' => [
                Schema::ENTITY => User::class,
                Schema::MAPPER => $mapper,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email'],
                Schema::RELATIONS => $relations,
            ],
            'post' => [
                Schema::ENTITY => Post::class,
                Schema::MAPPER => $mapper,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'post',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'title'],
                Schema::RELATIONS => $relations,
            ],
            'image' => [
                Schema::ENTITY => Image::class,
                Schema::MAPPER => $mapper,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'image',
                Schema::PRIMARY_KEY => 'id',
                Schema::FIND_BY_KEYS => ['id', 'parent_id'],
                Schema::COLUMNS => ['id', 'parent_id', 'parent_type', 'url'],
                Schema::RELATIONS => [],
            ],
        ]);
    }
}
