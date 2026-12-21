<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Feature\Common\Mapper;

use Cycle\ORM\Exception\CommandException;
use Cycle\ORM\Mapper\Mapper;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\Select;
use Cycle\Testing\ORM\Attribute\SkipHeapCheck;
use Cycle\Testing\ORM\OrmTestCase;
use Testo\Assert;
use Testo\Expect;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * Fields listed in {@see Schema::READONLY_FIELDS} are stored by the insert and never updated.
 * An entity whose readonly field differs from the stored value is out of sync with its node by design.
 */
#[Test]
final class ReadonlyFieldsTest extends OrmTestCase
{
    #[SkipHeapCheck]
    public function foreignKeySetByRelationOnInsertIsKept(): void
    {
        $post = new ReadonlyPost('Title', 'title');
        $post->comments[] = $comment = new ReadonlyComment('first');
        $this->save($post);

        $comment->text = 'edited';
        $this->captureWriteQueries();
        $this->save($comment);

        $this->assertNumWrites(1);
        Assert::equals($this->getDatabase()->table('comment')->select('post_id', 'text')->fetchAll(), [
            ['post_id' => 1, 'text' => 'edited'],
        ]);
    }

    #[SkipHeapCheck]
    public function primaryKeyInitializedByConstructorDoesNotBreakUpdate(): void
    {
        $comment = new ReadonlyComment('first');
        $this->save($comment);

        $comment->text = 'edited';
        $this->save($comment);

        Assert::equals($this->getDatabase()->table('comment')->select('id', 'text')->fetchAll(), [
            ['id' => 1, 'text' => 'edited'],
        ]);
    }

    #[SkipHeapCheck]
    public function changeOfReadonlyFieldInEntityIsNotStored(): void
    {
        $this->save(new ReadonlyPost('Title', 'title'));
        $this->orm->getHeap()->clean();
        $post = (new Select($this->orm, ReadonlyPost::class))->wherePK(1)->fetchOne();

        $post->slug = 'changed';
        $this->captureWriteQueries();
        $this->save($post);

        $this->assertNumWrites(0);
        Assert::same($this->getDatabase()->table('post')->select('slug')->fetchAll(), [['slug' => 'title']]);
    }

    public function changeOfReadonlyFieldByRelationFails(): never
    {
        $note = new ReadonlyNote('note');
        $note->post = new ReadonlyPost('First', 'first');
        $this->save($note);

        $note->post = new ReadonlyPost('Second', 'second');

        Expect::exception(CommandException::class)->withMessageContaining('post_id');
        $this->save($note);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->makeTable('post', ['id' => 'primary', 'title' => 'string', 'slug' => 'string']);
        $this->makeTable('comment', ['id' => 'primary', 'post_id' => 'int,nullable', 'text' => 'string']);
        $this->makeTable('note', ['id' => 'primary', 'post_id' => 'int', 'text' => 'string']);

        $this->orm = $this->withSchema(new Schema([
            'post' => [
                Schema::ENTITY => ReadonlyPost::class,
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'post',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'title', 'slug'],
                Schema::TYPECAST => ['id' => 'int'],
                Schema::READONLY_FIELDS => ['slug'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'comments' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => 'comment',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'post_id',
                        ],
                    ],
                ],
            ],
            'comment' => [
                Schema::ENTITY => ReadonlyComment::class,
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comment',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'post_id', 'text'],
                Schema::TYPECAST => ['id' => 'int', 'post_id' => 'int'],
                Schema::READONLY_FIELDS => ['id', 'post_id'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [],
            ],
            'note' => [
                Schema::ENTITY => ReadonlyNote::class,
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'note',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'post_id', 'text'],
                Schema::TYPECAST => ['id' => 'int', 'post_id' => 'int'],
                Schema::READONLY_FIELDS => ['post_id'],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'post' => [
                        Relation::TYPE => Relation::BELONGS_TO,
                        Relation::TARGET => 'post',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'post_id',
                            Relation::OUTER_KEY => 'id',
                        ],
                    ],
                ],
            ],
        ]));
    }
}

// phpcs:disable
class ReadonlyPost
{
    public ?int $id = null;
    public array $comments = [];

    public function __construct(
        public string $title,
        public string $slug,
    ) {}
}

/**
 * Initializes the fields the ORM fills in: the hydration after the insert can't overwrite them.
 */
class ReadonlyComment
{
    public function __construct(
        public string $text,
        public readonly ?int $post_id = null,
        public readonly ?int $id = null,
    ) {}
}

class ReadonlyNote
{
    public ?int $id = null;
    public ?int $post_id = null;
    public ReadonlyPost $post;

    public function __construct(
        public string $text,
    ) {}
}
// phpcs:enable
