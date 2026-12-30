<?php

declare(strict_types=1);

namespace Cycle\ORM\Command;

use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Heap\State;

abstract class StoreCommand extends DatabaseCommand implements StoreCommandInterface
{
    protected array $columns = [];
    protected array $appendix = [];

    public function __construct(
        DatabaseInterface $db,
        ?string $table,
        protected State $state,
    ) {
        parent::__construct($db, $table);
    }

    /**
     * @return array<string, mixed> Where Keys are DB filed names
     */
    abstract public function getStoreData(): array;

    #[\Override]
    public function registerColumn(string $key, mixed $value): void
    {
        $this->columns[$key] = $value;
    }

    #[\Override]
    public function registerAppendix(string $key, mixed $value): void
    {
        $this->appendix[$key] = $value;
    }

    /**
     * Data to be written by another command instead of this one: keys are column names, values are uncasted.
     *
     * @internal
     */
    public function getMergeData(): array
    {
        return $this->getStoreData();
    }

    /**
     * Whether the command can write to the same row as the given one.
     *
     * The row of an insert is not known before execution, so only the tables are compared for it.
     * Scopes are compared loosely: key order may differ, and equal value objects may be different instances.
     *
     * @internal
     * @psalm-suppress LooseEqualityComparison
     */
    public function isMergeableInto(self $primary): bool
    {
        if ($this->table !== $primary->table) {
            return false;
        }

        return !$this instanceof ScopeCarrierInterface
            || !$primary instanceof ScopeCarrierInterface
            || $this->getScope() == $primary->getScope();
    }

    /**
     * Complete the command after its data has been written by another one.
     *
     * @internal
     */
    public function completeMerged(): void
    {
        $this->state->updateTransactionData();
        // Only marks the command as executed: the query is in the overridden method
        parent::execute();
    }

    /**
     * @internal
     */
    public function setDatabase(?DatabaseInterface $db): void
    {
        $this->db = $db;
    }
}
