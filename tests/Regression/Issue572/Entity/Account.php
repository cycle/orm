<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Regression\Issue572\Entity;

class Account
{
    public const ROLE = 'account';

    public ?int $id = null;

    public function __construct(
        public readonly string $name,
        private readonly string $email,
        public string $status = 'new',
    ) {}

    public function email(): string
    {
        return $this->email;
    }
}
