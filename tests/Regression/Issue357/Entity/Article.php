<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue357\Entity;

class Article
{
    public const ROLE = 'article';

    public ?int $id = null;
    public string $title;

    /** @var list<Translation> */
    public array $translationsToOtherLanguages = [];
}
