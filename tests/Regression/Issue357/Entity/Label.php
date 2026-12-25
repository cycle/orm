<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue357\Entity;

class Label
{
    public const ROLE = 'label';

    public ?int $id = null;
    public string $name;
}
