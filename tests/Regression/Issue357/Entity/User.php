<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue357\Entity;

class User
{
    public const ROLE = 'user';

    public ?int $id = null;
    public string $name;

    /** @var list<Article> */
    public array $publishedArticlesOfCurrentYear = [];
}
