<?php

declare(strict_types=1);

namespace Cycle\ORM\Command\Database;

use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Command\ScopeCarrierInterface;
use Cycle\ORM\Command\StoreCommand;
use Cycle\ORM\Command\Traits\ErrorTrait;
use Cycle\ORM\Command\Traits\MapperTrait;
use Cycle\ORM\Command\Traits\ScopeTrait;
use Cycle\ORM\Exception\CommandException;
use Cycle\ORM\Heap\State;
use Cycle\ORM\MapperInterface;

/**
 * Update data CAN be modified by parent commands using context.
 *
 * This is conditional command, it would not be executed when no fields are given!
 */
final class Update extends StoreCommand implements ScopeCarrierInterface
{
    use ErrorTrait;
    use MapperTrait;
    use ScopeTrait;

    /**
     * @param string[] $primaryKeys
     */
    public function __construct(
        DatabaseInterface $db,
        string $table,
        State $state,
        ?MapperInterface $mapper,
        array $primaryKeys,
    ) {
        parent::__construct($db, $table, $state);
        $this->mapper = $mapper;
        $this->waitScope(...$primaryKeys);
    }

    /**
     * Avoid opening transaction when no changes are expected.
     */
    #[\Override]
    public function getDatabase(): ?DatabaseInterface
    {
        if ($this->scope === [] || $this->state->getChanges() === []) {
            return null;
        }

        return parent::getDatabase();
    }

    #[\Override]
    public function isReady(): bool
    {
        return $this->isScopeReady();
    }

    #[\Override]
    public function hasData(): bool
    {
        return $this->columns !== [] || $this->state->getChanges() !== [];
    }

    #[\Override]
    public function getStoreData(): array
    {
        if ($this->appendix !== []) {
            $this->state->setData($this->appendix);
        }

        $data = $this->state->getChanges();

        return \array_merge(
            $this->columns,
            $this->mapper?->mapColumns($data) ?? $data,
        );
    }

    #[\Override]
    public function getMergeData(): array
    {
        if ($this->appendix !== []) {
            $this->state->setData($this->appendix);
        }

        $data = $this->state->getChanges();

        return \array_merge($this->columns, $this->prepareData($data));
    }

    /**
     * Update data in associated table.
     */
    #[\Override]
    public function execute(): void
    {
        if ($this->scope === []) {
            throw new CommandException('Unable to execute update command without a scope.');
        }

        if ($this->appendix !== []) {
            $this->state->setData($this->appendix);
        }

        $allChanges = $changes = $this->state->getChanges();
        $data = $this->prepareData($changes);
        $fields = \array_keys($changes);
        if ($data !== [] || $this->columns !== []) {
            $scope = $this->scope;
            $this->affectedRows = $this->db
                ->update(
                    $this->table,
                    \array_merge($this->columns, $data),
                    $this->prepareData($scope),
                )
                ->run();
        }

        $this->state->updateTransactionData(
            $fields !== [] && \count($fields) === \count($allChanges) ? null : $fields,
        );

        parent::execute();
    }
}
