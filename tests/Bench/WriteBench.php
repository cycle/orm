<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench;

use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManager;
use Cycle\ORM\ORM;
use Cycle\ORM\Tests\Bench\Support\Article;
use Cycle\ORM\Tests\Bench\Support\Environment;
use Cycle\ORM\Tests\Bench\Support\Post;
use Cycle\ORM\Tests\Bench\Support\User;
use Tally\Attribute\Before;
use Tally\Attribute\DataProvider;
use Tally\Attribute\Expected;
use Tally\Attribute\Linear;
use Tally\Attribute\Warmup;

/**
 * Units of work. Each call starts from an empty heap and runs in a transaction that is rolled back,
 * so the dataset stays the same; the ORM's own transaction becomes a savepoint.
 */
#[Warmup(1)]
final class WriteBench
{
    private ORM $orm;
    private DatabaseInterface $db;

    /**
     * @return iterable<string, array{int}>
     */
    public static function counts(): iterable
    {
        yield 'users-10' => [10];
        yield 'users-100' => [100];
        yield 'users-1000' => [1000];
    }

    #[Before]
    public function boot(): void
    {
        $this->orm = Environment::orm();
        $this->db = $this->orm->getSource(User::class)->getDatabase();
    }

    #[Expected(instructions: '21.42M', cycles: '31.10M', memory: '182.2KiB')]
    public function benchInsert(): void
    {
        $this->insertUsers(100);
    }

    /**
     * The cost of a flush must grow with the number of entities in it, not with its square.
     */
    #[DataProvider('counts')]
    #[Linear('count')]
    public function benchInsertGrowth(int $count): void
    {
        $this->insertUsers($count);
    }

    /**
     * 20 users with 5 posts each, saved by cascade from the users.
     */
    #[Expected(instructions: '28.98M', cycles: '42.02M', memory: '318.1KiB')]
    public function benchInsertGraph(): void
    {
        $this->orm->getHeap()->clean();
        $this->db->begin();
        $em = new EntityManager($this->orm);
        for ($i = 0; $i < 20; ++$i) {
            $user = Environment::newUser($i);
            for ($j = 0; $j < 5; ++$j) {
                $user->posts[] = Environment::newPost($user, $j);
            }
            $em->persist($user);
        }
        $em->run();
        $this->db->rollback();
    }

    /**
     * 100 users loaded, one field of each changed: 100 UPDATE statements.
     */
    #[Expected(instructions: '27.64M', cycles: '39.49M', memory: '228.9KiB')]
    public function benchUpdate(): void
    {
        $this->orm->getHeap()->clean();
        $this->db->begin();
        $em = new EntityManager($this->orm);
        foreach ($this->orm->getRepository(User::class)->select()->orderBy('id')->limit(100)->fetchAll() as $user) {
            $user->name .= ' (edited)';
            $em->persist($user);
        }
        $em->run();
        $this->db->rollback();
    }

    /**
     * 100 posts loaded and deleted one by one.
     */
    #[Expected(instructions: '20.22M', cycles: '29.15M', memory: '411.7KiB')]
    public function benchDelete(): void
    {
        $this->orm->getHeap()->clean();
        $this->db->begin();
        $em = new EntityManager($this->orm);
        foreach ($this->orm->getRepository(Post::class)->select()->orderBy('id')->limit(100)->fetchAll() as $post) {
            $em->delete($post);
        }
        $em->run();
        $this->db->rollback();
    }

    /**
     * 20 articles loaded with their 5 tags each, one tag of each unlinked: 20 DELETE statements.
     */
    #[Expected(instructions: '26.54M', cycles: '36.66M', memory: '284.5KiB')]
    public function benchManyToManyUnlink(): void
    {
        $this->orm->getHeap()->clean();
        $this->db->begin();
        $em = new EntityManager($this->orm);
        $articles = $this->orm->getRepository(Article::class)->select()
            ->load('tags')
            ->orderBy('id')
            ->limit(20)
            ->fetchAll();
        foreach ($articles as $article) {
            \array_shift($article->tags);
            $em->persist($article);
        }
        $em->run();
        $this->db->rollback();
    }

    /**
     * An article loaded with its 200 tags, one of them unlinked.
     */
    #[Expected(instructions: '60.33M', cycles: '81.99M', memory: '613.1KiB')]
    public function benchManyToManyUnlinkLarge(): void
    {
        $this->orm->getHeap()->clean();
        $this->db->begin();
        $article = $this->orm->getRepository(Article::class)->select()
            ->load('tags')
            ->wherePK(Environment::ARTICLE_WITH_ALL_TAGS)
            ->fetchOne();
        \array_shift($article->tags);
        (new EntityManager($this->orm))->persist($article)->run();
        $this->db->rollback();
    }

    private function insertUsers(int $count): void
    {
        $this->orm->getHeap()->clean();
        $this->db->begin();
        $em = new EntityManager($this->orm);
        for ($i = 0; $i < $count; ++$i) {
            $em->persist(Environment::newUser($i));
        }
        $em->run();
        $this->db->rollback();
    }
}
