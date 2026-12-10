<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Collection;

use Cycle\ORM\Collection\ArrayCollectionFactory;
use Cycle\ORM\Collection\CollectionFactoryInterface;
use Cycle\ORM\Collection\Pivoted\PivotedStorage;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Covers(ArrayCollectionFactory::class)]
final class ArrayCollectionFactoryTest extends BaseTest
{
    #[Test]
    public function testGetInterface(): void
    {
        Assert::null($this->getFactory()->getInterface());
    }

    /**
     * @param mixed $data
     */
    #[Test]
    #[DataProvider('collectionDataProvider')]
    public function testCollectShouldReturnArray($data): void
    {
        Assert::same($this->getFactory()->collect($data), [
            'foo' => 'bar',
            'baz' => 'bar',
        ]);
    }

    #[Test]
    public function pivotedStorageIsCollectedToItsElements(): void
    {
        [$a, $b] = [new \stdClass(), new \stdClass()];

        $collection = $this->getFactory()->collect(PivotedStorage::withPivots([$a, $b], [['id' => 1], ['id' => 2]]));

        Assert::same($collection, [$a, $b]);
    }

    #[Test]
    public function collectionClassIsIgnored(): void
    {
        $factory = $this->getFactory();

        Assert::same($factory->withCollectionClass(\ArrayObject::class), $factory);
    }

    protected function getFactory(): CollectionFactoryInterface
    {
        return new ArrayCollectionFactory();
    }
}
