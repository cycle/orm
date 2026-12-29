<?php

declare(strict_types=1);

namespace Cycle\ORM\Command;

use Cycle\Database\DatabaseInterface;

abstract class DatabaseCommand implements CommandInterface
{
    private bool $executed = false;

    public function __construct(
        /** @internal */
        protected DatabaseInterface $db,
        protected ?string $table = null,
    ) {}

    #[\Override]
    public function getDatabase(): ?DatabaseInterface
    {
        return $this->db;
    }

    #[\Override]
    public function isExecuted(): bool
    {
        return $this->executed;
    }

    #[\Override]
    public function execute(): void
    {
        $this->executed = true;
    }
}
