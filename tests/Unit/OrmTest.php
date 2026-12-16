<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\DatabaseManager;
use Cycle\ORM\Config\RelationConfig;
use Cycle\ORM\Factory;
use Cycle\ORM\FactoryInterface;
use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Heap\HeapHook;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Mapper\RelationCleanerInterface;
use Cycle\ORM\MapperInterface;
use Cycle\ORM\Options;
use Cycle\ORM\ORM;
use Cycle\ORM\Schema;
use Cycle\ORM\Service\MapperProviderInterface;
use Cycle\ORM\Tests\Util\SimpleFactory;
use Cycle\ORM\Transaction\CommandGenerator;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;

#[Test]
final class OrmTest
{
    public function testPrepareServicesTwice(): void
    {
        $orm = $this->createOrm();
        $orm->prepareServices();
        $orm->prepareServices();
        Assert::true(true, 'There aren\'t any errors.');
    }

    public function testORMClone(): void
    {
        $orm = $this->createOrm();
        $new = $orm->withFactory($orm->getFactory());
        Assert::notSame($new, $orm);
    }

    public function testORMCloneWithSchema(): void
    {
        $orm = $this->createOrm();
        $new = $orm->with(new Schema([]));

        Assert::notSame($orm, $new);
        Assert::notSame($orm->getSchema(), $new->getSchema());
    }

    public function testORMCloneWithFactory(): void
    {
        $orm = $this->createOrm();
        $new = $orm->with(factory: new Factory(new DatabaseManager(new DatabaseConfig([]))));

        Assert::notSame($new, $orm);
        Assert::notSame($orm->getFactory(), $new->getFactory());
    }

    public function testORMCloneWithHeap(): void
    {
        $orm = $this->createOrm();
        $new = $orm->with(heap: new Heap());

        Assert::notSame($orm, $new);
        Assert::notSame($orm->getHeap(), $new->getHeap());
    }

    public function givenHeapAndCommandGeneratorAreUsed(): void
    {
        $heap = new Heap();
        $generator = new CommandGenerator();

        $orm = $this->createOrm(heap: $heap, commandGenerator: $generator);

        Assert::same($orm->getHeap(), $heap);
        Assert::same($orm->getCommandGenerator(), $generator);
    }

    public function withGivenHeapUsesItCleaned(): void
    {
        $orm = $this->createOrm();
        $heap = $this->heapWith($entity = new \stdClass());

        $new = $orm->with(heap: $heap);

        Assert::same($new->getHeap(), $heap);
        Assert::false($heap->has($entity));
    }

    public function withoutHeapUsesCleanCopy(): void
    {
        $heap = $this->heapWith($entity = new \stdClass());
        $orm = $this->createOrm(heap: $heap);

        $new = $orm->with();

        Assert::notSame($new->getHeap(), $heap);
        Assert::false($new->getHeap()->has($entity));
        Assert::true($heap->has($entity));
    }

    public function cloneGetsCleanHeapAndOwnServices(): void
    {
        $heap = $this->heapWith($entity = new \stdClass());
        $orm = $this->createOrm(heap: $heap);

        $clone = clone $orm;

        Assert::notSame($clone->getHeap(), $heap);
        Assert::false($clone->getHeap()->has($entity));
        Assert::true($heap->has($entity));
        Assert::notSame($clone->getService(MapperProviderInterface::class), $orm->getService(MapperProviderInterface::class));
    }

    /**
     * Without {@see ORM::prepareServices()} the providers and the heap hook still link back to the ORM.
     */
    public function destroyFreesOrmWithoutGarbageCollector(): void
    {
        $heap = new Heap();
        $orm = new ORM(
            factory: new Factory(
                new DatabaseManager(new DatabaseConfig([])),
                RelationConfig::getDefault(),
                new SimpleFactory(),
            ),
            schema: new Schema([]),
            heap: $heap,
            options: (new Options())->withCleanHeapRelations(true),
        );
        $weak = \WeakReference::create($orm);

        $orm->destroy();
        unset($orm);

        Assert::null($weak->get());
    }

    public function destroyDestroysGivenHeap(): void
    {
        $heap = $this->heapWith($entity = new \stdClass());
        $orm = $this->createOrm(heap: $heap);
        $cleaned = [];
        $hook = static function (object $e) use (&$cleaned): void {
            $cleaned[] = $e;
        };
        $heap->setHook(HeapHook::Clean, $hook);

        $orm->destroy();

        Assert::same($cleaned, [$entity]);
        Assert::false($heap->has($entity));
        Assert::null($heap->setHook(HeapHook::Clean, null));
    }

    /**
     * A role without relations gives no cleaner, and is not asked again either.
     */
    public function mapperGivesRelationCleanerOncePerRole(): void
    {
        $cleaned = [];
        $user = \Mockery::mock(MapperInterface::class, RelationCleanerInterface::class);
        $user->shouldReceive('getRelationCleaner')->once()->andReturn(static function (object $e) use (&$cleaned): void {
            $cleaned[] = $e;
        });
        $tag = \Mockery::mock(MapperInterface::class, RelationCleanerInterface::class);
        $tag->shouldReceive('getRelationCleaner')->once()->andReturnNull();
        $factory = \Mockery::mock(FactoryInterface::class);
        $factory->shouldReceive('mapper')->andReturnUsing(
            static fn(ORM $orm, string $role): MapperInterface => $role === 'user' ? $user : $tag,
        );
        $orm = new ORM($factory, new Schema([]), options: (new Options())->withCleanHeapRelations(true));
        $users = [new \stdClass(), new \stdClass(), new \stdClass()];
        $heap = $orm->getHeap();
        $heap->attach($users[0], new Node(Node::MANAGED, ['id' => 1], 'user'));
        $heap->attach($users[1], new Node(Node::MANAGED, ['id' => 2], 'user'));
        $heap->attach(new \stdClass(), new Node(Node::MANAGED, ['id' => 1], 'tag'));
        $heap->attach(new \stdClass(), new Node(Node::MANAGED, ['id' => 2], 'tag'));

        $heap->clean();
        $heap->attach($users[2], new Node(Node::MANAGED, ['id' => 3], 'user'));
        $heap->clean();

        Assert::same($cleaned, $users);
    }

    public function unknownServiceIsRejected(): never
    {
        $orm = $this->createOrm();

        Expect::exception(\InvalidArgumentException::class)->withMessage('Undefined service `stdClass`.');

        $orm->getService(\stdClass::class);
    }

    public function indexesComeFromSchema(): void
    {
        $orm = $this->createOrm(schema: new Schema([
            'user' => [
                Schema::ENTITY => \stdClass::class,
                Schema::PRIMARY_KEY => 'id',
                Schema::FIND_BY_KEYS => ['email'],
            ],
        ]));

        Assert::same(\array_values($orm->getIndexes(\stdClass::class)), ['id', 'email']);
    }

    public function debugInfoShowsSchema(): void
    {
        $schema = new Schema([]);

        Assert::same($this->createOrm(schema: $schema)->__debugInfo(), ['schema' => $schema]);
    }

    private function heapWith(object $entity): Heap
    {
        $heap = new Heap();
        $heap->attach($entity, new Node(Node::MANAGED, ['id' => 1], 'user'));
        return $heap;
    }

    private function createOrm(
        ?Heap $heap = null,
        ?CommandGenerator $commandGenerator = null,
        Schema $schema = new Schema([]),
    ): ORM {
        return new ORM(
            factory: new Factory(
                new DatabaseManager(new DatabaseConfig([])),
                RelationConfig::getDefault(),
                new SimpleFactory(),
            ),
            schema: $schema,
            commandGenerator: $commandGenerator,
            heap: $heap,
        );
    }
}
