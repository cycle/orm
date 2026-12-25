<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue357\Entity;

class Editor extends User
{
    public const ROLE = 'editor';

    public string $department;
}
