<?php

declare(strict_types=1);

namespace Cycle\ORM\Collection;

/**
 * Stores related items to array.
 * In the case of a relation loaded lazily in a proxy mapper,
 * you should note that writing to such array collection should take place after an overloading:
 *
 *     // {$user->posts} is not loaded
 *
 *     // Bad code:
 *     // Exception or notice will be thrown
 *     // because the {$user->posts} value comes from a __get method.
 *     $user->posts[] = new Post;
 *
 *
 *     // Bad code:
 *     // Exception or notice will be thrown
 *     // because the {$user->posts} value comes from a __get method.
 *     $posts = &$user->posts;
 *
 *
 *     // Correct example:
 *     $user->post; // Resolve relation. It can be any `reading` code
 *     $user->post[] = new Post;
 *
 * @template TCollection of array
 *
 * @template-implements CollectionFactoryInterface<TCollection>
 */
final class ArrayCollectionFactory implements CollectionFactoryInterface
{
    #[\Override]
    public function getInterface(): ?string
    {
        return null;
    }

    /**
     * @psalm-param string $class
     */
    #[\Override]
    public function withCollectionClass(string $class): static
    {
        return $this;
    }

    #[\Override]
    public function collect(iterable $data): array
    {
        return \is_array($data) ? $data : \iterator_to_array($data);
    }
}
