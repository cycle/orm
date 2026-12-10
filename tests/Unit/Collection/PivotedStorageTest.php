<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Collection;

use Cycle\ORM\Collection\Pivoted\PivotedStorage;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(PivotedStorage::class)]
final class PivotedStorageTest
{
    public function emptyStorageHasNoElementsAndNoContext(): void
    {
        $storage = new PivotedStorage();

        Assert::count($storage, 0);
        Assert::same($storage->getElements(), []);
        Assert::count($storage->getContext(), 0);
    }

    public function givenContextIsKeptAsIs(): void
    {
        $entity = new \stdClass();
        $context = new \SplObjectStorage();
        $context[$entity] = ['role' => 'admin'];

        $storage = new PivotedStorage([$entity], $context);

        Assert::same($storage->getContext(), $context);
        Assert::same($storage->get($entity), ['role' => 'admin']);
    }

    public function elementsAreIteratedInOrder(): void
    {
        $a = new \stdClass();
        $b = new \stdClass();

        $storage = PivotedStorage::withPivots([$a, $b], [new \stdClass(), new \stdClass()]);

        Assert::same(\iterator_to_array($storage), [$a, $b]);
        Assert::count($storage, 2);
        Assert::true($storage->has($a));
        Assert::false($storage->has(new \stdClass()));
    }

    public function pivotsAreMatchedToElementsByPosition(): void
    {
        [$a, $b] = [new \stdClass(), new \stdClass()];
        [$pivotA, $pivotB] = [new \stdClass(), ['id' => 2]];

        $storage = PivotedStorage::withPivots([$a, $b], [$pivotA, $pivotB]);

        Assert::same($storage->get($a), $pivotA);
        Assert::same($storage->get($b), $pivotB);
        Assert::true($storage->hasContext($a));
        Assert::count($storage->getContext(), 2);
    }

    public function contextIsBuiltOnce(): void
    {
        $entity = new \stdClass();
        $storage = PivotedStorage::withPivots([$entity], [['id' => 1]]);

        Assert::same($storage->getContext(), $storage->getContext());
    }

    public function entityWithoutPivotHasNoContext(): void
    {
        $storage = PivotedStorage::withPivots([new \stdClass()], [['id' => 1]]);
        $stranger = new \stdClass();

        Assert::null($storage->get($stranger));
        Assert::false($storage->hasContext($stranger));
    }

    public function pivotSetBeforeContextIsBuiltSurvivesTheBuild(): void
    {
        [$a, $b] = [new \stdClass(), new \stdClass()];
        $storage = PivotedStorage::withPivots([$a], [['id' => 1]]);

        $storage->set($b, ['id' => 2]);

        Assert::same($storage->get($a), ['id' => 1]);
        Assert::same($storage->get($b), ['id' => 2]);
        Assert::count($storage->getContext(), 2);
    }

    public function setReplacesLoadedPivot(): void
    {
        $entity = new \stdClass();
        $storage = PivotedStorage::withPivots([$entity], [['id' => 1]]);

        $storage->set($entity, ['id' => 2]);

        Assert::same($storage->get($entity), ['id' => 2]);
        Assert::count($storage->getContext(), 1);
    }

    public function changeOfReturnedContextIsSeenByStorage(): void
    {
        $entity = new \stdClass();
        $storage = PivotedStorage::withPivots([], []);

        $storage->getContext()[$entity] = ['id' => 1];

        Assert::same($storage->get($entity), ['id' => 1]);
    }

    public function iterationFollowsOverriddenElements(): void
    {
        [$kept, $hidden] = [new \stdClass(), new \stdClass()];
        $storage = new class([$kept, $hidden], $kept) extends PivotedStorage {
            public function __construct(array $elements, private object $kept)
            {
                parent::__construct($elements);
            }

            public function getElements(): array
            {
                return [$this->kept];
            }
        };

        Assert::same(\iterator_to_array($storage), [$kept]);
    }

    public function pivotIsSetInRealContextWhenGetContextIsOverridden(): void
    {
        $entity = new \stdClass();
        $storage = new class([$entity]) extends PivotedStorage {
            public function getContext(): \SplObjectStorage
            {
                return new \SplObjectStorage();
            }
        };

        $storage->set($entity, ['id' => 1]);

        Assert::same($storage->get($entity), ['id' => 1]);
        Assert::true($storage->hasContext($entity));
    }

    public function lastPivotWinsForRepeatedEntity(): void
    {
        $entity = new \stdClass();

        $storage = PivotedStorage::withPivots([$entity, $entity], [['id' => 1], ['id' => 2]]);

        Assert::count($storage, 2);
        Assert::same($storage->get($entity), ['id' => 2]);
        Assert::count($storage->getContext(), 1);
    }
}
