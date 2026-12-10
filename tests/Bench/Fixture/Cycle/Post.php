<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Fixture\Cycle;

class Post
{
    public ?int $id = null;
    public ?int $userId = null;
    public User $author;
    public string $title;
    public string $body;
    public \DateTimeImmutable $createdAt;
}
