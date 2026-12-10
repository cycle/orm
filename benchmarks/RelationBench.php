<?php

declare(strict_types=1);

namespace Cycle\ORM\Benchmarks;

use Cycle\ORM\Benchmarks\Support\Article;
use Cycle\ORM\Benchmarks\Support\Environment;
use Cycle\ORM\Benchmarks\Support\Post;
use Cycle\ORM\Benchmarks\Support\User;
use Cycle\ORM\ORM;
use Cycle\ORM\Select;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

/**
 * Reading entities with their relations. Every call starts from an empty heap.
 */
#[Warmup(1)]
final class RelationBench
{
    private ORM $orm;

    #[Before]
    public function boot(): void
    {
        $this->orm = Environment::orm();
    }

    /**
     * 100 posts with their 10 authors in one JOIN query.
     */
    #[Expected(instructions: '11.07M', cycles: '15.53M', memory: '109.2KiB')]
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
    #[Expected(instructions: '8.226M', cycles: '11.83M', memory: '26.05KiB')]
    public function benchBelongsToLazy(): void
    {
        $this->orm->getHeap()->clean();
        $posts = $this->orm->getRepository(Post::class)->select()->orderBy('id')->limit(100)->fetchAll();
        foreach ($posts as $post) {
            $post->author->name;
        }
    }

    /**
     * 20 users with their 200 posts, loaded by a second query.
     */
    #[Expected(instructions: '14.80M', cycles: '20.54M', memory: '211.7KiB')]
    public function benchHasManyEager(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()
            ->load('posts')
            ->where('id', '<=', 20)
            ->fetchAll();
    }

    /**
     * 100 articles with their tags, loaded by a second query: 300 links to 50 tags, each tag shared by 6 articles.
     */
    public function benchManyToManyEager(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(Article::class)->select()
            ->load('tags')
            ->where('id', '<=', 100)
            ->fetchAll();
    }

    /**
     * 20 users with their 200 posts in one JOIN query.
     */
    #[Expected(instructions: '17.23M', cycles: '23.43M', memory: '211.0KiB')]
    public function benchHasManyEagerJoin(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()
            ->load('posts', ['method' => Select::SINGLE_QUERY])
            ->where('id', '<=', 20)
            ->fetchAll();
    }
}
