<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Heap;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Heap\Node;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataSet;
use Testo\Test;

#[Test]
#[Covers(Heap::class)]
final class HeapIndexTest
{
    #[DataSet([['parent_id' => 1], true], 'scope of the index alone')]
    #[DataSet([['parent_id' => 1, 'parent_type' => 'user'], true], 'whole scope matches')]
    #[DataSet([['parent_type' => 'user', 'parent_id' => 1], true], 'another order of keys')]
    #[DataSet([['parent_id' => '1', 'parent_type' => 'user', 'size' => '10'], true], 'numbers given as strings')]
    #[DataSet([['parent_id' => 2, 'parent_type' => 'user'], false], 'indexed field differs')]
    #[DataSet([['parent_id' => 1, 'parent_type' => 'post'], false], 'field out of the index differs')]
    #[DataSet([['parent_id' => 1, 'parent_type' => null], false], 'field out of the index is null')]
    #[DataSet([['parent_id' => 1, 'unknown' => 'user'], false], 'field is not in the node')]
    #[DataSet([['parent_type' => 'user', 'size' => 10], false], 'no index within the scope')]
    public function entityMatchesTheWholeScope(array $scope, bool $found): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $data = ['id' => 5, 'parent_id' => 1, 'parent_type' => 'user', 'size' => 10];
        $heap->attach($entity, new Node(Node::MANAGED, $data, 'image'), ['id', 'parent_id']);

        Assert::same($heap->find('image', $scope), $found ? $entity : null);
    }

    public function everyIndexWithinTheScopeIsTried(): void
    {
        $heap = new Heap();
        $first = new \stdClass();
        $second = new \stdClass();
        $index = ['group', 'email'];
        $heap->attach($first, new Node(Node::MANAGED, ['group' => 1, 'email' => 'first@b'], 'user'), $index);
        $heap->attach($second, new Node(Node::MANAGED, ['group' => 1, 'email' => 'second@b'], 'user'), $index);

        Assert::same($heap->find('user', ['group' => 1, 'email' => 'first@b']), $first);
        Assert::same($heap->find('user', ['group' => 1, 'email' => 'second@b']), $second);
        Assert::null($heap->find('user', ['group' => 2, 'email' => 'first@b']));
    }

    public function indexWithoutTheValueIsSkipped(): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $heap->attach(new \stdClass(), new Node(Node::MANAGED, ['id' => 1, 'email' => 'first@b'], 'user'), ['email']);
        $heap->attach($entity, new Node(Node::MANAGED, ['id' => 2, 'email' => 'second@b'], 'user'), ['id']);

        Assert::same($heap->find('user', ['id' => 2, 'email' => 'second@b']), $entity);
    }

    public function indexWithoutValuesIsSkipped(): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $heap->attach($entity, new Node(Node::MANAGED, ['id' => 1, 'name' => 'foo'], 'user'), ['email', 'id']);

        Assert::null($heap->find('user', ['email' => 'a@b']));
        Assert::null($heap->find('user', ['email' => 'a@b', 'id' => 1]));
        Assert::same($heap->find('user', ['name' => 'foo', 'id' => 1]), $entity);
    }

    public function detachErasesIndexesOfTheCurrentState(): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $node = new Node(Node::MANAGED, ['id' => 1, 'email' => 'old@b'], 'user');
        $node->createState()->register('email', 'new@b');
        $heap->attach($entity, $node, ['email']);

        $heap->detach($entity);

        Assert::null($heap->find('user', ['email' => 'new@b']));
        Assert::null($heap->find('user', ['email' => 'old@b']));
    }

    public function detachErasesEveryIndexAfterAnEmptyOne(): void
    {
        $heap = new Heap();
        $first = new \stdClass();
        $second = new \stdClass();
        $heap->attach($first, new Node(Node::MANAGED, ['id' => 1], 'user'), ['id']);
        $heap->attach($second, new Node(Node::MANAGED, ['id' => 2, 'email' => 'a@b'], 'user'), ['email']);
        $heap->detach($first);

        $heap->detach($second);

        Assert::null($heap->find('user', ['email' => 'a@b']));
    }

    public function detachErasesEveryIndexOfTheEntity(): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $index = ['id', 'email', ['group', 'name']];
        $data = ['id' => 1, 'email' => 'a@b', 'group' => 2, 'name' => 'foo'];
        $heap->attach($entity, new Node(Node::MANAGED, $data, 'user'), $index);

        $heap->detach($entity);

        Assert::null($heap->find('user', ['id' => 1]));
        Assert::null($heap->find('user', ['email' => 'a@b']));
        Assert::null($heap->find('user', ['group' => 2, 'name' => 'foo']));
    }

    public function detachKeepsAnotherEntityWithTheSameValueInAnotherIndex(): void
    {
        $heap = new Heap();
        $first = new \stdClass();
        $second = new \stdClass();
        $index = ['id', 'number'];
        $heap->attach($first, new Node(Node::MANAGED, ['id' => 1, 'number' => 2], 'user'), $index);
        $heap->attach($second, new Node(Node::MANAGED, ['id' => 2, 'number' => 1], 'user'), $index);

        $heap->detach($first);

        Assert::null($heap->find('user', ['number' => 2]));
        Assert::same($heap->find('user', ['number' => 1]), $second);
    }

    public function changedValueLeavesNoOldEntryInAnyIndex(): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $node = new Node(Node::MANAGED, ['id' => 1, 'email' => 'old@b'], 'user');
        $heap->attach($entity, $node, ['id', 'email']);

        $node->createState()->register('email', 'new@b');
        $heap->attach($entity, $node, ['id', 'email']);

        Assert::null($heap->find('user', ['email' => 'old@b']));
        Assert::same($heap->find('user', ['email' => 'new@b']), $entity);
        Assert::same($heap->find('user', ['id' => 1]), $entity);
    }

    public function cloneHasItsOwnStorage(): void
    {
        $heap = new Heap();
        $clone = clone $heap;
        $entity = new \stdClass();

        $clone->attach($entity, new Node(Node::MANAGED, ['id' => 1], 'user'));

        Assert::true($clone->has($entity));
        Assert::false($heap->has($entity));
    }
}
