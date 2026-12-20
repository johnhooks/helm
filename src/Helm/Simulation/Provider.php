<?php

declare(strict_types=1);

namespace Helm\Simulation;

use Helm\Lib\Clock;
use Helm\Lib\GameClock;
use Helm\Database\Contracts\Transactions;
use Helm\Simulation\Memory\MemoryTransactions;
use Helm\Simulation\Memory\TransactionalStore;
use Helm\Simulation\Memory\MemoryUserEdgeRepository;
use Helm\Simulation\Memory\MemoryUserNodeRepository;
use Helm\Simulation\Memory\MemorySystemCatalog;
use Helm\Simulation\Memory\MemoryShipStateRepository;
use Helm\Simulation\Memory\MemoryShipRegistry;
use Helm\Simulation\Memory\MemoryProductRepository;
use Helm\Simulation\Memory\MemoryNodeRepository;
use Helm\Simulation\Memory\MemoryLoadoutFactory;
use Helm\Simulation\Memory\MemoryInventoryRepository;
use Helm\Simulation\Memory\MemoryEdgeRepository;
use Helm\Simulation\Memory\MemoryDiscoveryRepository;
use Helm\Simulation\Memory\MemoryActionRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Logistics\CargoSpace;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Products\Contracts\ProductRepository;
use Helm\Navigation\NavComputer;
use Helm\Navigation\NavigationService;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ShipFactory;
use Helm\lucatume\DI52\ServiceProvider;
use Psr\Log\LoggerInterface;
use LogicException;
use Helm\Logging\Diagnostics;
use Psr\Log\NullLogger;
use Helm\Navigation\Contracts\RandomSource;
use Helm\ShipLink\ActionCancellation;
use Helm\Products\ProductSeeder;
use Helm\ShipLink\Actions\Jump\Resolver;

/**
 * Re-binds the container for simulation mode.
 *
 * Replaces all Wpdb* repositories and LoadoutFactory with in-memory
 * implementations, enabling the game loop to run without database I/O.
 *
 * Register this provider AFTER the normal providers to override bindings.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Clock::class);
        $this->container->singleton(GameClock::class);
        $this->container->singleton(RandomSource::class, SimulationRandomSource::class);

        $this->container->singleton(LoggerInterface::class, NullLogger::class);
        $this->container->singleton(Diagnostics::class, new Diagnostics(new NullLogger()));

        $this->container->singleton(MemoryShipRegistry::class);
        $this->container->singleton(SystemCatalog::class, MemorySystemCatalog::class);
        $this->container->singleton(DiscoveryRepository::class, MemoryDiscoveryRepository::class);
        $this->container->singleton(DiscoveryService::class);
        $this->container->singleton(CargoSpace::class);
        // Repositories
        $this->container->singleton(ShipStateRepository::class, MemoryShipStateRepository::class);
        $this->container->singleton(ActionRepository::class, MemoryActionRepository::class);
        $this->container->singleton(InventoryRepository::class, MemoryInventoryRepository::class);
        $this->container->singleton(ProductRepository::class, MemoryProductRepository::class);
        $this->container->singleton(NodeRepository::class, MemoryNodeRepository::class);
        $this->container->singleton(EdgeRepository::class, MemoryEdgeRepository::class);
        $this->container->singleton(UserEdgeRepository::class, MemoryUserEdgeRepository::class);
        $this->container->singleton(UserNodeRepository::class, MemoryUserNodeRepository::class);

        $this->container->singleton(Transactions::class, function (): MemoryTransactions {
            $stores = [];
            $repositories = [
                ActionRepository::class,
                ShipStateRepository::class,
                InventoryRepository::class,
                DiscoveryRepository::class,
                NodeRepository::class,
                EdgeRepository::class,
                UserEdgeRepository::class,
                UserNodeRepository::class,
                ProductRepository::class,
                MemoryShipRegistry::class,
            ];
            foreach ($repositories as $repository) {
                $store = $this->container->get($repository);
                if (! $store instanceof TransactionalStore) {
                    throw new LogicException($store::class . ' cannot participate in simulation transactions.');
                }
                $stores[] = $store;
            }
            return new MemoryTransactions($stores);
        });

        // LoadoutFactory
        $this->container->singleton(LoadoutFactory::class, MemoryLoadoutFactory::class);

        // Re-register dependent singletons so they pick up the
        // in-memory bindings instead of cached Wpdb* instances.
        $this->container->singleton(NavComputer::class);
        $this->container->singleton(NavigationService::class);
        $this->container->singleton(ShipFactory::class);
        $this->container->singleton(ActionCancellation::class);
        $this->container->singleton(ActionFactory::class);
        $this->container->singleton(Resolver::class, new Resolver());
        $this->container->singleton(ActionResolver::class);
        $this->container->singleton(ActionProcessor::class);

        // Simulation orchestrator
        $this->container->singleton(Simulation::class);
    }

    public function boot(): void
    {
        // Seed products into in-memory store.
        // Create the seeder directly to ensure it uses the rebound
        // MemoryProductRepository, not a cached singleton with Wpdb*.
        $seeder = new ProductSeeder(
            $this->container->get(ProductRepository::class)
        );
        $seeder->seed();
    }
}
