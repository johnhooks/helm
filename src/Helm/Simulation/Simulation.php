<?php

declare(strict_types=1);

namespace Helm\Simulation;

use Helm\Simulation\Memory\MemorySystemCatalog;
use Helm\Simulation\Memory\MemoryShipRegistry;
use Helm\Simulation\Memory\MemoryActionRepository;
use Helm\Stars\Star;
use Helm\Products\Contracts\ProductRepository;
use Helm\Inventory\Models\Item;
use Helm\Inventory\LocationType;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Observation;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Models\ShipState;
use Helm\ShipLink\ProcessingResult;
use Helm\ShipLink\Ship;
use Helm\ShipLink\ShipFactory;
use Helm\ShipLink\ActionCancellation;
use InvalidArgumentException;
use RuntimeException;

/**
 * Scenario driver for simulation testing.
 *
 * Creates ships, dispatches actions, advances time, and processes
 * results — all backed by in-memory repositories.
 */
final class Simulation
{
    public function __construct(
        private readonly GameClock $gameClock,
        private readonly ShipFactory $shipFactory,
        private readonly MemoryShipRegistry $ships,
        private readonly SystemCatalog $catalog,
        private readonly DiscoveryRepository $discoveries,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
        private readonly LoadoutFactory $loadoutFactory,
        private readonly ShipStateRepository $stateRepository,
        private readonly ActionFactory $actionFactory,
        private readonly ActionCancellation $cancellation,
        private readonly ActionProcessor $processor,
        private readonly NodeRepository $nodeRepository,
        private readonly EdgeRepository $edgeRepository,
        private readonly ActionRepository $actionRepository,
    ) {
        $this->shipFactory->setIdentityResolver(
            fn (int $id) => $this->ships->find($id)
        );
    }

    /**
     * Create a ship with default loadout.
     */
    public function createShip(string $name, int $ownerId): Ship
    {
        return $this->createShipAtNode($name, $ownerId, 1);
    }

    /**
     * Create a ship with default loadout at a specific node.
     */
    public function createShipAtNode(string $name, int $ownerId, int $nodeId): Ship
    {
        $identity = $this->ships->create($name, $ownerId);
        $postId = $identity->postId();

        $state = ShipState::defaults($postId, $nodeId, $this->gameClock->now());
        $this->stateRepository->insert($state);
        $loadout = $this->loadoutFactory->buildDefaults($postId, $ownerId);

        return $this->shipFactory->buildFromParts($identity, $state, $loadout);
    }

    /** Fit an existing catalog product without touching production inventory. */
    public function fit(int $shipId, string $slot, string $slug): void
    {
        $ship = $this->getShip($shipId);
        $fitted = $ship->getLoadout()->slot($slot);
        $product = $this->products->findBySlug($slug);
        if ($fitted === null || $product === null || $product->type !== $slot) {
            throw new InvalidArgumentException('Invalid simulation fitting: ' . $slot . '/' . $slug);
        }
        if (
            !$this->inventory->update(new Item([
            ...$fitted->component()->toArray(), 'product_id' => $product->id, 'life' => $product->hp,
            ]))
        ) {
            throw new RuntimeException('Unable to fit simulated component.');
        }
    }

    public function stop(int $actionId): Action
    {
        return $this->cancellation->cancel($actionId);
    }

    /** Advance to a fixed horizon and drain overdue checkpoints without advancing past it. */
    public function runFor(int $seconds): void
    {
        Date::setTestNow(Date::addSeconds(Date::now(), $seconds));
        assert($this->actionRepository instanceof MemoryActionRepository);
        while (($next = $this->actionRepository->nextDeferredUntil()) !== null && $next <= $this->gameClock->now()) {
            if ($this->processor->processReady()->total() === 0) {
                break;
            }
        }
    }

    public function setSystem(int $nodeId, Star $star): void
    {
        assert($this->catalog instanceof MemorySystemCatalog);
        $this->catalog->setSystem($nodeId, $star);
    }

    /** @return list<array<string, mixed>> */
    public function knownDiscoveries(int $shipId): array
    {
        $ship = $this->getShip($shipId);
        $known = $this->discoveries->known($ship->getOwnerId(), (int) $ship->getState()->node_id);
        return array_map(static fn (Observation $observation) => $observation->toArray(), $known);
    }

    /** @return array<Item> */
    public function cargoItems(int $shipId): array
    {
        $ship = $this->getShip($shipId);
        return $this->inventory->findAllCargoAtLocation($ship->getOwnerId(), LocationType::Ship, $shipId);
    }

    /**
     * Dispatch an action for a ship.
     *
     * @param array<string, mixed> $params
     */
    public function dispatch(int $shipPostId, ActionType $type, array $params = []): Action
    {
        return $this->actionFactory->create($shipPostId, $type, $params);
    }

    /**
     * Advance clock by seconds and process ready actions.
     */
    public function advance(int $seconds): ProcessingResult
    {
        Date::advanceTestNow($seconds);

        return $this->processor->processReady();
    }

    /**
     * Process any currently ready actions without advancing time.
     */
    public function processReady(): ProcessingResult
    {
        return $this->processor->processReady();
    }

    /**
     * Advance to the next scheduled checkpoint and process due work.
     * Returns no work when the simulation has no scheduled actions.
     */
    public function advanceToNextCheckpoint(): ProcessingResult
    {
        $repository = $this->actionRepository;
        assert($repository instanceof MemoryActionRepository);
        $next = $repository->nextDeferredUntil();

        if ($next === null) {
            return new ProcessingResult(0, 0);
        }

        return $this->advance(max(0, $next->getTimestamp() - $this->gameClock->now()->getTimestamp()));
    }

    /**
     * Advance clock until all pending actions have resolved.
     *
     * Loops: find next deferred timestamp, jump clock to it,
     * process ready actions, repeat until no pending actions remain.
     */
    public function advanceUntilIdle(): ProcessingResult
    {
        $totalProcessed = 0;
        $totalFailed = 0;
        $totalRetried = 0;

        $memoryRepo = $this->actionRepository;
        assert($memoryRepo instanceof MemoryActionRepository);

        while (true) {
            $next = $memoryRepo->nextDeferredUntil();
            if ($next === null) {
                break;
            }

            foreach ($memoryRepo->findDeferredUntil($next) as $action) {
                // The committed interval can still be sustained after a power mode change.
                if (
                    $action->type === ActionType::Survey
                    && ($action->result['sustained'] ?? false) === true
                    && $this->getShip($action->ship_post_id)->power()->getSustainedScanEfficiency() !== null
                ) {
                    throw new RuntimeException('A sustained System Scan has no end time. Use runFor() or stop the scan before advancing until idle.');
                }
            }

            $result = $this->advanceToNextCheckpoint();
            $totalProcessed += $result->processed;
            $totalFailed += $result->failed;
            $totalRetried += $result->retried;

            // Safety: if nothing was processed, break to avoid infinite loop
            if ($result->total() === 0) {
                break;
            }
        }

        return new ProcessingResult($totalProcessed, $totalFailed, $totalRetried);
    }

    /**
     * Find an action by ID.
     */
    public function findAction(int $id): ?Action
    {
        return $this->actionRepository->find($id);
    }

    /**
     * Rebuild a ship from current state.
     */
    public function getShip(int $shipPostId): Ship
    {
        return $this->shipFactory->build($shipPostId);
    }

    /**
     * Seed navigation graph from the catalog JSON.
     *
     * Loads nodes and edges from the exported graph format.
     */
    public function seedGraph(string $path): void
    {
        $json = file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException("Cannot read graph file: {$path}");
        }

        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        // Seed nodes
        foreach ($data['nodes'] as $nodeData) {
            $type = $nodeData['type'] === 'system' ? NodeType::System : NodeType::Waypoint;
            $node = $this->nodeRepository->create(
                x: (float) $nodeData['x'],
                y: (float) $nodeData['y'],
                z: (float) $nodeData['z'],
                type: $type,
            );
            if ($type === NodeType::System && isset($nodeData['star'])) {
                $star = $nodeData['star'];
                $this->setSystem($node->id, new Star(
                    (string) $star['catalogId'],
                    $star['name'] ?? null,
                    (string) ($star['spectralType'] ?? 'G2V'),
                    (float) ($star['distanceLy'] ?? 0.0),
                    0.0,
                    0.0,
                ));
            }
        }

        // Seed edges
        foreach ($data['edges'] as $edgeData) {
            $this->edgeRepository->create(
                nodeA: (int) $edgeData['from'],
                nodeB: (int) $edgeData['to'],
                distance: (float) $edgeData['distance'],
            );
        }
    }
}
