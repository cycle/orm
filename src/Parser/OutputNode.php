<?php

declare(strict_types=1);

namespace Cycle\ORM\Parser;

/**
 * Provides ability to fetch node context.
 *
 * @internal
 */
abstract class OutputNode extends AbstractNode
{
    /**
     * Array used to aggregate all nested node results in a form of tree.
     *
     * @var list<array<non-empty-string, mixed>>
     */
    protected array $result = [];

    /**
     * Get resulted data tree.
     *
     * @return list<array<non-empty-string, mixed>>
     */
    public function getResult(): array
    {
        return $this->result;
    }

    #[\Override]
    public function destroy(): void
    {
        $this->result = [];
        parent::destroy();
    }

    /**
     * Destructing.
     */
    #[\Override]
    public function __destruct()
    {
        $this->result = [];
        parent::__destruct();
    }

    #[\Override]
    protected function push(array &$data): void
    {
        $this->result[] = &$data;
    }
}
