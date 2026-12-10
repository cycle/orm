<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Collection;

use Cycle\ORM\Collection\Pivoted\PivotedCollection;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(PivotedCollection::class)]
final class PivotedCollectionTest
{
    public function givenPivotContextIsKept(): void
    {
        $entity = new \stdClass();
        $context = new \SplObjectStorage();
        $context[$entity] = ['role' => 'admin'];

        $collection = new PivotedCollection([$entity], $context);

        Assert::same($collection->getPivotContext(), $context);
        Assert::same($collection->getPivot($entity), ['role' => 'admin']);
    }

    public function pivotsOfElementsAreTracked(): void
    {
        $linked = new \stdClass();
        $unlinked = new \stdClass();
        $collection = new PivotedCollection([$linked, $unlinked]);

        $collection->setPivot($linked, ['role' => 'admin']);

        Assert::true($collection->hasPivot($linked));
        Assert::false($collection->hasPivot($unlinked));
        Assert::null($collection->getPivot($unlinked));
        Assert::count($collection->getPivotContext(), 1);
    }

    public function derivedCollectionSharesPivotContext(): void
    {
        $kept = new \stdClass();
        $dropped = new \stdClass();
        $collection = new PivotedCollection([$kept, $dropped]);
        $collection->setPivot($kept, ['role' => 'admin']);

        $filtered = $collection->filter(static fn(object $entity): bool => $entity === $kept);

        Assert::instanceOf($filtered, PivotedCollection::class);
        Assert::same($filtered->getPivotContext(), $collection->getPivotContext());
        Assert::same($filtered->getPivot($kept), ['role' => 'admin']);
    }
}
