<?php

declare(strict_types=1);

namespace Cycle\ORM\Select\Traits;

use Cycle\ORM\Exception\LoaderException;
use Cycle\ORM\Select\AbstractLoader;
use Cycle\ORM\Select\LoaderInterface;
use Cycle\ORM\Select\Options\LoadOptions;

/**
 * @internal
 */
trait ChainTrait
{
    abstract public function loadRelation(
        string|LoaderInterface $relation,
        LoadOptions|array $options,
        bool $join = false,
        bool $load = false,
    ): LoaderInterface;

    /**
     * Check if given relation points to the relation chain.
     */
    protected function isChain(string $relation): bool
    {
        return \str_contains($relation, '.');
    }

    /**
     * @param array $options Final loader options.
     * @param bool  $join    See loadRelation().
     *
     * @throws LoaderException When one of the elements can not be chained.
     *
     * @see joinRelation()
     * @see loadRelation()
     */
    protected function loadChain(string $chain, array $options, bool $join, bool $load): LoaderInterface
    {
        $position = \strpos($chain, '.');
        \assert($position !== false);

        // chain of relations provided (relation.nestedRelation)
        $child = $this->loadRelation(\substr($chain, 0, $position), [], $join, $load);

        if (!$child instanceof AbstractLoader) {
            throw new LoaderException(
                \sprintf('Loader `%s` does not support chain relation loading.', $child::class),
            );
        }

        // load nested relation through chain (chainOptions prior to user options)
        return $child->loadRelation(\substr($chain, $position + 1), $options, $join, $load);
    }
}
