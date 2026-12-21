<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Support;

class User
{
    public ?int $id = null;
    public string $name;
    public string $email;
    public int $age;
    public \DateTimeImmutable $createdAt;

    /** @var list<Post> */
    public array $posts = [];
}
