<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Collection;

use Cycle\ORM\Collection\CollectionFactoryInterface;

abstract class BaseTest
{
    public function collectionDataProvider(): array
    {
        return [
            'array' => [
                [
                    'foo' => 'bar',
                    'baz' => 'bar',
                ],
            ],
            'generator' => [
                $this->generatorArray(),
            ],
            'traversable' => [
                new \ArrayIterator([
                    'foo' => 'bar',
                    'baz' => 'bar',
                ]),
            ],
        ];
    }

    abstract protected function getFactory(): CollectionFactoryInterface;

    private function generatorArray(): \Generator
    {
        yield 'foo' => 'bar';
        yield 'baz' => 'bar';
    }
}
