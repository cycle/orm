<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue357\Entity;

class Translation
{
    public const ROLE = 'translation';

    public ?int $id = null;
    public string $language;
    public User $translator;
    public Editor $editor;

    /** @var list<Label> */
    public array $labels = [];
}
