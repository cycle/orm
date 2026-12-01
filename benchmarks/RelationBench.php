<?php

declare(strict_types=1);

namespace Cycle\ORM\Benchmarks;

use Cycle\ORM\Benchmarks\Support\Environment;
use Cycle\ORM\Benchmarks\Support\Post;
use Cycle\ORM\Benchmarks\Support\User;
use Cycle\ORM\ORM;
use Cycle\ORM\Select;
use Tally\Attribute\Before;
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
    public function benchHasManyEagerJoin(): void
    {
        $this->orm->getHeap()->clean();
        $this->orm->getRepository(User::class)->select()
            ->load('posts', ['method' => Select::SINGLE_QUERY])
            ->where('id', '<=', 20)
            ->fetchAll();
    }
}
