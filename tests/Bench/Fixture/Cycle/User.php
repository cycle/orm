<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Fixture\Cycle;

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
