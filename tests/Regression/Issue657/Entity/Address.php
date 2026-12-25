<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue657\Entity;

class Address
{
    public const ROLE = 'order:address';

    public ?string $city = null;
    public ?string $zip = null;
}
