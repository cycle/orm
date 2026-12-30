<?php

declare(strict_types=1);

namespace Cycle\ORM;

use Cycle\ORM\Heap\Heap;
use Cycle\ORM\Heap\HeapHook;
use Cycle\ORM\Heap\HeapInterface;
use Cycle\ORM\Heap\HookableHeapInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Mapper\DisposingMapperInterface;
use Cycle\ORM\Select\SourceInterface;
use Cycle\ORM\Service\EntityFactoryInterface;
use Cycle\ORM\Service\EntityProviderInterface;
use Cycle\ORM\Service\Implementation\EntityFactory;
use Cycle\ORM\Service\Implementation\EntityProvider;
use Cycle\ORM\Service\Implementation\IndexProvider;
use Cycle\ORM\Service\Implementation\MapperProvider;
use Cycle\ORM\Service\Implementation\RelationProvider;
use Cycle\ORM\Service\Implementation\RepositoryProvider;
use Cycle\ORM\Service\Implementation\RoleResolver;
use Cycle\ORM\Service\Implementation\SourceProvider;
use Cycle\ORM\Service\Implementation\TypecastProvider;
use Cycle\ORM\Service\IndexProviderInterface;
use Cycle\ORM\Service\MapperProviderInterface;
use Cycle\ORM\Service\RelationProviderInterface;
use Cycle\ORM\Service\RepositoryProviderInterface;
use Cycle\ORM\Service\RoleResolverInterface;
use Cycle\ORM\Service\SourceProviderInterface;
use Cycle\ORM\Service\TypecastProviderInterface;
use Cycle\ORM\Transaction\CommandGenerator;
use Cycle\ORM\Transaction\CommandGeneratorInterface;
use Internal\Destroy\Destroyable;
use JetBrains\PhpStorm\ExpectedValues;

/**
 * Central class ORM, provides access to various pieces of the system and manages schema state.
 */
final class ORM implements ORMInterface, Destroyable
{
    private HeapInterface $heap;
    private CommandGeneratorInterface $commandGenerator;
    private RelationProvider $relationProvider;
    private SourceProvider $sourceProvider;
    private TypecastProvider $typecastProvider;
    private EntityFactoryInterface $entityFactory;
    private IndexProvider $indexProvider;
    private MapperProvider $mapperProvider;
    private RepositoryProvider $repositoryProvider;
    private EntityProvider $entityProvider;
    private RoleResolverInterface $roleResolver;
    private Options $options;

    public function __construct(
        private FactoryInterface $factory,
        private SchemaInterface $schema,
        ?CommandGeneratorInterface $commandGenerator = null,
        ?HeapInterface $heap = null,
        ?Options $options = null,
    ) {
        $this->heap = $heap ?? new Heap();
        $this->commandGenerator = $commandGenerator ?? new CommandGenerator();
        $this->options = $options ?? new Options();
        $this->resetRegistry();
    }

    #[\Override]
    public function resolveRole(string|object $entity): string
    {
        return $this->roleResolver->resolveRole($entity);
    }

    #[\Override]
    public function get(string $role, array $scope, bool $load = true): ?object
    {
        $role = $this->resolveRole($role);
        return $this->entityProvider->get($role, $scope, $load);
    }

    #[\Override]
    public function make(string $role, array $data = [], int $status = Node::NEW, bool $typecast = false): object
    {
        return $this->entityFactory->make($role, $data, $status, $typecast);
    }

    #[\Override]
    public function getCommandGenerator(): CommandGeneratorInterface
    {
        return $this->commandGenerator;
    }

    #[\Override]
    public function getFactory(): FactoryInterface
    {
        return $this->factory;
    }

    #[\Override]
    public function getService(
        #[ExpectedValues(values: [
            EntityFactoryInterface::class,
            IndexProviderInterface::class,
            MapperProviderInterface::class,
            RelationProviderInterface::class,
            RepositoryProviderInterface::class,
            SourceProviderInterface::class,
            TypecastProviderInterface::class,
            Options::class,
        ])]
        string $class,
    ): object {
        return match ($class) {
            EntityFactoryInterface::class => $this->entityFactory,
            EntityProviderInterface::class => $this->entityProvider,
            SourceProviderInterface::class => $this->sourceProvider,
            TypecastProviderInterface::class => $this->typecastProvider,
            IndexProviderInterface::class => $this->indexProvider,
            MapperProviderInterface::class => $this->mapperProvider,
            RelationProviderInterface::class => $this->relationProvider,
            RepositoryProviderInterface::class => $this->repositoryProvider,
            Options::class => $this->options,
            default => throw new \InvalidArgumentException("Undefined service `$class`."),
        };
    }

    #[\Override]
    public function getSchema(): SchemaInterface
    {
        return $this->schema;
    }

    #[\Override]
    public function getHeap(): HeapInterface
    {
        return $this->heap;
    }

    #[\Override]
    public function getMapper(string|object $entity): MapperInterface
    {
        return $this->mapperProvider->getMapper(
            $this->resolveRole($entity),
        );
    }

    #[\Override]
    public function getRepository(string|object $entity): RepositoryInterface
    {
        return $this->repositoryProvider->getRepository(
            $this->resolveRole($entity),
        );
    }

    #[\Override]
    public function getSource(string $entity): SourceInterface
    {
        return $this->sourceProvider->getSource(
            $this->resolveRole($entity),
        );
    }

    #[\Override]
    public function getIndexes(string $entity): array
    {
        return $this->indexProvider->getIndexes(
            $this->resolveRole($entity),
        );
    }

    /**
     * Get relation map associated with the given role or class.
     */
    #[\Override]
    public function getRelationMap(string $entity): RelationMap
    {
        return $this->relationProvider->getRelationMap(
            $this->resolveRole($entity),
        );
    }

    #[\Override]
    public function with(
        ?SchemaInterface $schema = null,
        ?FactoryInterface $factory = null,
        ?HeapInterface $heap = null,
        ?Options $options = null,
    ): ORMInterface {
        // A heap serves one ORM: it has a single clean hook, and the new ORM sets its own.
        if ($heap === null || $heap === $this->heap) {
            $heap = clone $this->heap;
        }
        $heap->clean();

        return new self(
            factory: $factory ?? $this->factory,
            schema: $schema ?? $this->schema,
            commandGenerator: $this->commandGenerator,
            heap: $heap,
            options: $options ?? $this->options,
        );
    }

    /**
     * @deprecated since Cycle ORM v1.8, this method will be removed in future releases.
     * Use method {@see with} instead.
     */
    public function withSchema(SchemaInterface $schema): ORMInterface
    {
        return $this->with($schema);
    }

    /**
     * @deprecated since Cycle ORM v1.8, this method will be removed in future releases.
     * Use method {@see with} instead.
     */
    public function withFactory(FactoryInterface $factory): ORMInterface
    {
        return $this->with(factory: $factory);
    }

    /**
     * Warmup ORM and preload all internal services.
     */
    public function prepareServices(): void
    {
        // Preload providers with back to ORM reference
        $this->relationProvider->prepareRelationMaps();
        $this->repositoryProvider->prepareRepositories();
        $this->mapperProvider->prepareMappers();
    }

    /**
     * @deprecated since Cycle ORM v1.8, this method will be removed in future releases.
     * Use method {@see with} instead.
     */
    public function withHeap(HeapInterface $heap): ORMInterface
    {
        return $this->with(heap: $heap);
    }

    /**
     * Destroys the heap and unlinks the services that link back to this ORM, so it is freed without waiting for the
     * garbage collector. The ORM is unusable afterwards.
     */
    #[\Override]
    public function destroy(): void
    {
        $this->heap instanceof Destroyable ? $this->heap->destroy() : $this->heap->clean();

        unset(
            $this->relationProvider,
            $this->mapperProvider,
            $this->repositoryProvider,
            $this->entityProvider,
            $this->entityFactory,
        );
    }

    /**
     * Reset related objects cache.
     */
    public function __clone()
    {
        $this->heap = clone $this->heap;
        $this->heap->clean();

        $this->resetRegistry();
    }

    public function __debugInfo(): array
    {
        return [
            'schema' => $this->schema,
        ];
    }

    private function resetRegistry(): void
    {
        $this->indexProvider = new IndexProvider($this->schema);
        $this->sourceProvider = new SourceProvider($this->factory, $this->schema);
        $this->typecastProvider = new TypecastProvider($this->factory, $this->schema, $this->sourceProvider);

        // With back to ORM reference
        $this->relationProvider = new RelationProvider($this, $this->options->resolveRelationsFromHeap);
        $this->mapperProvider = new MapperProvider($this, $this->factory);
        $this->repositoryProvider = new RepositoryProvider(
            $this,
            $this->sourceProvider,
            $this->schema,
            $this->factory,
        );
        $this->entityProvider = new EntityProvider($this->heap, $this->repositoryProvider);
        $this->roleResolver = new RoleResolver($this->schema, $this->heap);

        $this->entityFactory = new EntityFactory(
            $this->heap,
            $this->schema,
            $this->mapperProvider,
            $this->relationProvider,
            $this->indexProvider,
            $this->roleResolver,
        );

        if ($this->heap instanceof HookableHeapInterface) {
            $mapperProvider = $this->mapperProvider;
            /** @var array<non-empty-string, (\Closure(object): void)|false> $disposers FALSE: the mapper cannot dispose. */
            $disposers = [];
            $this->heap->setHook(
                HeapHook::Clean,
                $this->options->disposeOnHeapClean
                    ? static function (object $entity, Node $node) use ($mapperProvider, &$disposers): void {
                        $role = $node->getRole();
                        if (!isset($disposers[$role])) {
                            $mapper = $mapperProvider->getMapper($role);
                            $disposers[$role] = $mapper instanceof DisposingMapperInterface
                                ? $mapper->dispose(...)
                                : false;
                        }
                        /** @var (\Closure(object): void)|false $disposer */
                        $disposer = $disposers[$role];
                        $disposer === false or $disposer($entity);
                    }
                : null,
            );
        }
    }
}
