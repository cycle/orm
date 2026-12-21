<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Options;
use Cycle\ORM\ORM;
use Cycle\ORM\Select;
use Cycle\ORM\Tests\Bench\Support\Article;
use Cycle\ORM\Tests\Bench\Support\Environment;
use Cycle\ORM\Tests\Bench\Support\Post;
use Cycle\ORM\Tests\Bench\Support\User;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;
use Tally\Meter;

/**
 * Reading entities with their relations. Every call starts from an empty heap.
 */
#[Warmup(1)]
final class RelationBench
{
    private ORM $orm;

    /** @var list<ORM> */
    private array $previous = [];

    public function __construct(
        private readonly Meter $meter,
    ) {}

    #[Before]
    public function boot(): void
    {
        $this->orm = Environment::orm();
    }

    /**
     * 100 posts with their 10 authors in one JOIN query.
     */
    #[Expected(instructions: '11.01M', cycles: '15.26M', memory: '12.02KiB')]
    public function benchBelongsToEager(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(Post::class)->select()
            ->load('author', ['method' => Select::SINGLE_QUERY])
            ->orderBy('id')
            ->limit(100)
            ->fetchAll();
    }

    /**
     * 100 posts, then their 10 authors through lazy references.
     */
    #[Expected(instructions: '8.130M', cycles: '11.60M', memory: '10.70KiB')]
    public function benchBelongsToLazy(): void
    {
        $this->orm->getHeap()->clean();
        $posts = $this->orm->getRepository(Post::class)->select()->orderBy('id')->limit(100)->fetchAll();
        foreach ($posts as $post) {
            $post->author->name;
        }
    }

    /**
     * 100 posts whose 10 authors are already in the heap, for the memory the loaded posts keep. As in
     * {@see benchManyToManyEagerMemory()}, no entity is freed inside the count.
     */
    public function benchBelongsToFromHeapMemory(): void
    {
        $this->meter->exclude(function (): void {
            $this->previous[] = $this->orm;
            $this->orm = $this->orm->with(heap: new Heap());
            $this->orm->prepareServices();
            $this->orm->getRepository(User::class)->select()->where('id', '<=', 10)->fetchAll();
        });
        $this->orm->getRepository(Post::class)->select()->orderBy('id')->limit(100)->fetchAll();
    }

    /**
     * 20 users with their 200 posts, loaded by a second query.
     */
    #[Expected(instructions: '14.78M', cycles: '20.19M', memory: '16.57KiB')]
    public function benchHasManyEager(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()
            ->load('posts')
            ->where('id', '<=', 20)
            ->fetchAll();
    }

    /**
     * 20 users with their 200 posts in one JOIN query.
     */
    #[Expected(instructions: '17.20M', cycles: '23.04M', memory: '15.94KiB')]
    public function benchHasManyEagerJoin(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()
            ->load('posts', ['method' => Select::SINGLE_QUERY])
            ->where('id', '<=', 20)
            ->fetchAll();
    }

    /**
     * 100 articles with their 500 links to 50 tags, loaded by a second query.
     */
    #[Expected(instructions: '43.29M', cycles: '57.38M', memory: '26.34KiB')]
    public function benchManyToManyEager(): void
    {
        $this->orm->getHeap()->clean();
        $this->loadArticlesWithTags();
    }

    /**
     * The same load, for the memory the loaded graph keeps: each call gets an ORM with an empty heap and the
     * previous ORM stays alive, so no entity is freed inside the count.
     */
    #[Expected(instructions: '42.60M', cycles: '57.59M', memory: '666.7KiB')]
    public function benchManyToManyEagerMemory(): void
    {
        $this->meter->exclude(function (): void {
            $this->previous[] = $this->orm;
            $this->orm = $this->orm->with(heap: new Heap());
            $this->orm->prepareServices();
        });
        $this->loadArticlesWithTags();
    }

    /**
     * Cleaning a heap of 20 users, each linked with 10 of 200 posts, with every entity disposed.
     */
    #[Expected(instructions: '1.355M', cycles: '1.474M', memory: '824B')]
    public function benchDisposeOnHeapClean(): void
    {
        $this->meter->exclude(function (): void {
            if (!$this->orm->getService(Options::class)->disposeOnHeapClean) {
                $this->orm = $this->orm->with(options: (new Options())->withDisposeOnHeapClean(true));
                $this->orm->prepareServices();
            }
            $this->orm->getRepository(User::class)->select()->load('posts')->where('id', '<=', 20)->fetchAll();
        });
        $this->orm->getHeap()->clean();
    }

    private function loadArticlesWithTags(): void
    {
        $this->orm->getRepository(Article::class)->select()
            ->load('tags')
            ->orderBy('id')
            ->limit(100)
            ->fetchAll();
    }
}
