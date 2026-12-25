<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue657\Entity;

class Order
{
    public const ROLE = 'order';

    public ?int $id = null;
    public ?Address $address = null;
}
