<?php

declare(strict_types=1);

namespace Cycle\ORM\Command\Special;

use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Command\CommandInterface;

/**
 * Wraps multiple commands into one sequence.
 *
 * @implements \IteratorAggregate<int, CommandInterface>
 */
final class Sequence implements CommandInterface, \IteratorAggregate, \Countable
{
    /** @var CommandInterface[] */
    private array $commands = [];

    public function __construct(
        private ?CommandInterface $primary = null,
        bool $aggregatePrimary = true,
    ) {
        if ($primary !== null && $aggregatePrimary) {
            $this->commands[] = $primary;
        }
    }

    public function getPrimaryCommand(): ?CommandInterface
    {
        return $this->primary;
    }

    #[\Override]
    public function isExecuted(): bool
    {
        foreach ($this->commands as $command) {
            if (!$command->isExecuted()) {
                return false;
            }
        }
        return true;
    }

    #[\Override]
    public function isReady(): bool
    {
        // always ready since check will be delegated to underlying nodes
        return true;
    }

    public function addCommand(CommandInterface ...$commands): self
    {
        foreach ($commands as $command) {
            $this->commands[] = $command;
        }
        return $this;
    }

    /**
     * Get array of underlying commands.
     *
     * @return CommandInterface[]
     */
    public function getCommands(): array
    {
        return $this->commands;
    }

    #[\Override]
    public function getIterator(): \Generator
    {
        foreach ($this->commands as $command) {
            if ($command instanceof \Traversable) {
                yield from $command;
                continue;
            }

            yield $command;
        }
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->commands);
    }

    #[\Override]
    public function execute(): void
    {
        // nothing
    }

    #[\Override]
    public function getDatabase(): ?DatabaseInterface
    {
        return null;
    }
}
