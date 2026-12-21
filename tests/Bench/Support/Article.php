<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Support;

class Article
{
    public ?int $id = null;
    public string $title;

    /** @var list<Tag> */
    public array $tags = [];
}
