<?php

declare(strict_types=1);

namespace Cycle\ORM\Select;

use Cycle\Database\DatabaseInterface;

final class Source implements SourceInterface
{
    private ?ScopeInterface $scope = null;

    public function __construct(
        private DatabaseInterface $database,
        private string $table,
    ) {}

    #[\Override]
    public function getDatabase(): DatabaseInterface
    {
        return $this->database;
    }

    #[\Override]
    public function getTable(): string
    {
        return $this->table;
    }

    #[\Override]
    public function withScope(?ScopeInterface $scope): SourceInterface
    {
        $source = clone $this;
        $source->scope = $scope;

        return $source;
    }

    #[\Override]
    public function getScope(): ?ScopeInterface
    {
        return $this->scope;
    }
}
