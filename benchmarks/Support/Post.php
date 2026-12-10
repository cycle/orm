<?php

declare(strict_types=1);

namespace Cycle\ORM\Benchmarks\Support;

class Post
{
    public ?int $id = null;
    public ?int $userId = null;
    public User $author;
    public string $title;
    public string $body;
    public \DateTimeImmutable $createdAt;

    /** @var list<Tag> */
    public array $tags = [];
}
