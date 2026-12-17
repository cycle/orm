<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Relation\Morphed;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Mapper\ClasslessMapper;
use Cycle\ORM\Options;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * Lazy morphed to-one relations whose entity is already in the heap. The user and the post share the key 1, so only
 * the role tells them apart.
 */
final class MorphedResolvedReferenceTest extends OrmTestCase
{
    /**
     * @param non-empty-string $role
     */
    #[Test]
    #[DataSet(['image'], 'BelongsToMorphed')]
    #[DataSet(['comment'], 'RefersToMorphed')]
    public function nodeKeepsParentOfItsRole(string $role): void
    {
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $post = (new Select($this->orm, 'post'))->wherePK(1)->fetchOne();
        $ofUser = (new Select($this->orm, $role))->wherePK(1)->fetchOne();
        $ofPost = (new Select($this->orm, $role))->wherePK(2)->fetchOne();

        Assert::same($this->orm->getHeap()->get($ofUser)->getRelation('parent'), $user);
        Assert::same($this->orm->getHeap()->get($ofPost)->getRelation('parent'), $post);
        Assert::same($ofUser->parent, $user);
        Assert::same($ofPost->parent, $post);
    }

    /**
     * @param non-empty-string $role
     */
    #[Test]
    #[DataSet(['image'], 'BelongsToMorphed')]
    #[DataSet(['comment'], 'RefersToMorphed')]
    public function parentOfAnotherRoleInHeapLeavesReference(string $role): void
    {
        (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $ofPost = (new Select($this->orm, $role))->wherePK(2)->fetchOne();

        Assert::instanceOf($this->orm->getHeap()->get($ofPost)->getRelation('parent'), ReferenceInterface::class);
        Assert::same($ofPost->parent->title, 'first post');
    }

    /**
     * @param non-empty-string $role
     */
    #[Test]
    #[DataSet(['image'], 'BelongsToMorphed')]
    #[DataSet(['comment'], 'RefersToMorphed')]
    public function saveAfterLoadQueriesNothing(string $role): void
    {
        (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $ofUser = (new Select($this->orm, $role))->wherePK(1)->fetchOne();

        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($ofUser);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    /**
     * The key stays the same, so the morph key alone has to be written.
     *
     * @param non-empty-string $role
     */
    #[Test]
    #[DataSet(['image'], 'BelongsToMorphed')]
    #[DataSet(['comment'], 'RefersToMorphed')]
    public function changeParentToAnotherRoleWithSameKey(string $role): void
    {
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        (new Select($this->orm, 'post'))->wherePK(1)->fetchOne();
        $ofPost = (new Select($this->orm, $role))->wherePK(2)->fetchOne();

        $ofPost->parent = $user;
        $this->captureWriteQueries();
        $this->save($ofPost);
        $this->assertNumWrites(1);

        Assert::same($this->storedParent($role, 2), [1, 'user']);
    }

    #[Test]
    public function nodeKeepsMorphedHasOneChildOfItsRole(): void
    {
        $ofUser = (new Select($this->orm, 'image'))->wherePK(1)->fetchOne();
        $ofPost = (new Select($this->orm, 'image'))->wherePK(2)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $post = (new Select($this->orm, 'post'))->wherePK(1)->fetchOne();

        Assert::same($this->orm->getHeap()->get($user)->getRelation('image'), $ofUser);
        Assert::same($this->orm->getHeap()->get($post)->getRelation('image'), $ofPost);
        Assert::same($user->image, $ofUser);
        Assert::same($post->image, $ofPost);
    }

    #[Test]
    public function saveMorphedHasOneAfterLoadQueriesNothing(): void
    {
        (new Select($this->orm, 'image'))->wherePK(1)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();

        $this->captureReadQueries();
        $this->captureWriteQueries();
        $this->save($user);
        $this->assertNumReads(0);
        $this->assertNumWrites(0);
    }

    /**
     * The heap indexes the child by `parent_id` alone, so the child of the post is the candidate for the user.
     */
    #[Test]
    public function morphedHasOneChildOfAnotherRoleInHeapLeavesReference(): void
    {
        $this->orm = $this->morphedOrm(['id', 'parent_id']);
        $ofPost = (new Select($this->orm, 'image'))->wherePK(2)->fetchOne();
        $user = (new Select($this->orm, 'user'))->wherePK(1)->fetchOne();
        $post = (new Select($this->orm, 'post'))->wherePK(1)->fetchOne();

        Assert::instanceOf($this->orm->getHeap()->get($user)->getRelation('image'), ReferenceInterface::class);
        Assert::same($this->orm->getHeap()->get($post)->getRelation('image'), $ofPost);
        Assert::same((int) $user->image->id, 1);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('user', ['id' => 'primary', 'email' => 'string']);
        $this->getDatabase()->table('user')->insertMultiple(['email'], [['first@world.com']]);
        $this->makeTable('post', ['id' => 'primary', 'title' => 'string']);
        $this->getDatabase()->table('post')->insertMultiple(['title'], [['first post']]);
        foreach (['image', 'comment'] as $table) {
            $this->makeTable($table, [
                'id' => 'primary',
                'parent_id' => 'integer,null',
                'parent_type' => 'string,null',
            ]);
            $this->getDatabase()->table($table)->insertMultiple(
                ['parent_id', 'parent_type'],
                [[1, 'user'], [1, 'post']],
            );
        }

        $this->orm = $this->morphedOrm(['id', ['parent_id', 'parent_type']]);
    }

    /**
     * @param list<non-empty-string|list<non-empty-string>> $imageKeys The heap indexes of the image.
     */
    private function morphedOrm(array $imageKeys): ORMInterface
    {
        $image = [
            Relation::TYPE => Relation::MORPHED_HAS_ONE,
            Relation::TARGET => 'image',
            Relation::LOAD => Relation::LOAD_PROMISE,
            Relation::SCHEMA => [
                Relation::CASCADE => true,
                Relation::NULLABLE => true,
                Relation::INNER_KEY => 'id',
                Relation::OUTER_KEY => 'parent_id',
                Relation::MORPH_KEY => 'parent_type',
            ],
        ];
        $parent = [
            Relation::TYPE => Relation::BELONGS_TO_MORPHED,
            Relation::TARGET => 'user',
            Relation::LOAD => Relation::LOAD_PROMISE,
            Relation::SCHEMA => [
                Relation::CASCADE => true,
                Relation::NULLABLE => true,
                Relation::INNER_KEY => 'parent_id',
                Relation::OUTER_KEY => 'id',
                Relation::MORPH_KEY => 'parent_type',
            ],
        ];

        return $this->withSchema(new Schema([
            'user' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email'],
                Schema::RELATIONS => ['image' => $image],
            ],
            'post' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'post',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'title'],
                Schema::RELATIONS => ['image' => $image],
            ],
            'image' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'image',
                Schema::PRIMARY_KEY => 'id',
                Schema::FIND_BY_KEYS => $imageKeys,
                Schema::COLUMNS => ['id', 'parent_id', 'parent_type'],
                Schema::RELATIONS => ['parent' => $parent],
            ],
            'comment' => [
                Schema::MAPPER => ClasslessMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comment',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'parent_id', 'parent_type'],
                Schema::RELATIONS => ['parent' => [Relation::TYPE => Relation::REFERS_TO_MORPHED] + $parent],
            ],
        ]))->with(options: (new Options())->withResolveRelationsFromHeap(true));
    }

    /**
     * @param non-empty-string $role
     *
     * @return array{int, string}
     */
    private function storedParent(string $role, int $id): array
    {
        $row = (new Select($this->orm->withHeap(new Heap()), $role))->wherePK($id)->fetchData()[0];
        return [(int) $row['parent_id'], $row['parent_type']];
    }
}
