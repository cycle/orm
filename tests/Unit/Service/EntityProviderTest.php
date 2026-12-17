<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Service;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\RepositoryInterface;
use Cycle\ORM\Service\Implementation\EntityProvider;
use Cycle\ORM\Service\RepositoryProviderInterface;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataSet;
use Testo\Test;

#[Test]
#[Covers(EntityProvider::class)]
final class EntityProviderTest
{
    #[DataSet([['parent_id' => 1, 'parent_type' => 'user'], true], 'whole scope matches')]
    #[DataSet([['parent_type' => 'user', 'parent_id' => 1], true], 'another order of keys')]
    #[DataSet([['parent_id' => '1', 'parent_type' => 'user'], true], 'key given as a string')]
    #[DataSet([['parent_id' => 1], true], 'scope of the index alone')]
    #[DataSet([['parent_id' => 1, 'parent_type' => 'post'], false], 'field out of the index differs')]
    #[DataSet([['parent_id' => 1, 'parent_type' => null], false], 'field out of the index is null')]
    #[DataSet([['parent_id' => 1, 'unknown' => 'user'], false], 'field is not in the node')]
    #[DataSet([['parent_id' => 2, 'parent_type' => 'user'], false], 'indexed field differs')]
    public function entityFoundByPartOfScopeMustMatchTheRest(array $scope, bool $found): void
    {
        $heap = new Heap();
        $entity = new \stdClass();
        $heap->attach(
            $entity,
            new Node(Node::MANAGED, ['id' => 5, 'parent_id' => 1, 'parent_type' => 'user'], 'image'),
            ['id', 'parent_id'],
        );
        $provider = new EntityProvider($heap, new class implements RepositoryProviderInterface {
            public function getRepository(string $entity): RepositoryInterface
            {
                throw new \LogicException('Nothing must be loaded.');
            }
        });

        Assert::same($provider->get('image', $scope, false), $found ? $entity : null);
    }
}
