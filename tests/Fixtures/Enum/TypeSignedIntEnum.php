<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Fixtures\Enum;

enum TypeSignedIntEnum: int
{
    case Debt = -1;
    case Zero = 0;
}
