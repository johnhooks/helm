<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use RuntimeException;

/**
 * Private knowledge and shared consumption isolated to one simulation container.
 * @phpstan-import-type Deposit from DiscoveryRepository
 * @phpstan-import-type Wreck from DiscoveryRepository
 * @phpstan-import-type Observation from DiscoveryRepository
 */
final class MemoryDiscoveryRepository implements DiscoveryRepository, TransactionalStore
{
    use RestoresTransactionState;

    /** @return array<string, mixed> */
    protected function transactionState(): array
    {
        return ['observations' => $this->observations, 'work' => $this->work, 'deposits' => $this->deposits, 'wrecks' => $this->wrecks];
    }

    /** @param array<string, mixed> $state */
    protected function restoreTransactionState(array $state): void
    {
        $this->observations = $state['observations'];
        $this->work = $state['work'];
        $this->deposits = $state['deposits'];
        $this->wrecks = $state['wrecks'];
    }


    /** @var array<int, array<int, array<string, Observation>>> */
    private array $observations = [];

    /** @var array<int, array<int, array<string, float>>> */
    private array $work = [];

    public function scanWork(int $userId, int $nodeId, string $focus, bool $forUpdate = false): float
    {
        return $this->work[$userId][$nodeId][$focus] ?? 0.0;
    }

    public function addScanWork(int $userId, int $nodeId, string $focus, float $gain): float
    {
        $total = $this->scanWork($userId, $nodeId, $focus) + $gain;
        $this->work[$userId][$nodeId][$focus] = $total;
        return $total;
    }

    /** @var array<int, array<string, Deposit>> */
    private array $deposits = [];

    /** @var array<int, array<string, Wreck>> */
    private array $wrecks = [];

    public function __construct(
        private readonly NodeRepository $nodes,
        private readonly MemoryShipRegistry $ships,
        private readonly ShipStateRepository $states,
        private readonly InventoryRepository $inventory,
    ) {
    }

    /** @return list<Observation> */
    public function known(int $userId, int $nodeId, bool $forUpdate = false): array
    {
        return array_values($this->observations[$userId][$nodeId] ?? []);
    }

    public function knownSystemIds(int $userId): array
    {
        $ids = array_keys($this->observations[$userId] ?? []);
        sort($ids);
        return $ids;
    }

    public function lockSystem(int $nodeId): void
    {
        if ($this->nodes->get($nodeId) === null) {
            throw new RuntimeException('System no longer exists.');
        }
    }

    /** @param Observation $observation */
    public function remember(int $userId, int $nodeId, array $observation): void
    {
        $key = $observation['key'];
        $at = $this->observations[$userId][$nodeId][$key]['discovered_at'] ?? Date::nowString();
        $this->observations[$userId][$nodeId][$key] = [...$observation, 'discovered_at' => $at];
    }

    /** @return Deposit|null */
    public function deposit(int $nodeId, string $key, bool $lock = false): ?array
    {
        return $this->deposits[$nodeId][$key] ?? null;
    }

    public function createDeposit(int $nodeId, string $key, string $resource, int $units): void
    {
        if (isset($this->deposits[$nodeId][$key])) {
            throw new RuntimeException('Deposit already exists.');
        }
        $this->deposits[$nodeId][$key] = [
            'node_id' => $nodeId, 'discovery_key' => $key, 'resource_slug' => $resource,
            'initial_units' => $units, 'remaining_units' => $units,
        ];
    }

    public function setRemainingUnits(int $nodeId, string $key, int $units): void
    {
        if (!isset($this->deposits[$nodeId][$key])) {
            throw new RuntimeException('Deposit does not exist.');
        }
        $this->deposits[$nodeId][$key]['remaining_units'] = $units;
    }

    /** @return Wreck|null */
    public function wreck(int $nodeId, string $key, bool $lock = false): ?array
    {
        $wreck = $this->wrecks[$nodeId][$key] ?? null;
        if ($wreck === null) {
            return null;
        }
        $identity = $this->ships->find($wreck['ship_post_id']);
        $state = $this->states->find($wreck['ship_post_id']);
        $wreck['ship'] = $identity === null || $state === null ? null : [
            'owner_id' => $identity->ownerId(), 'node_id' => $state->node_id, 'current_action_id' => $state->current_action_id,
        ];
        return $wreck;
    }

    public function createWreck(int $nodeId, string $key, DerelictBlueprint $blueprint): void
    {
        if (isset($this->wrecks[$nodeId][$key])) {
            throw new RuntimeException('Derelict already exists.');
        }
        $identity = $this->ships->create($blueprint->label, 0);
        $shipId = $identity->postId();
        if (
            !$this->states->insert($blueprint->state($shipId, $nodeId))
            || $this->inventory->insert($blueprint->module($shipId, $nodeId, $key)) === false
        ) {
            throw new RuntimeException('Unable to create derelict ship.');
        }
        $this->wrecks[$nodeId][$key] = ['node_id' => $nodeId, 'discovery_key' => $key, 'ship_post_id' => $shipId, 'status' => 'salvageable', 'ship' => null];
    }

    public function setWreckStatus(int $nodeId, string $key, string $status): void
    {
        if (!isset($this->wrecks[$nodeId][$key])) {
            throw new RuntimeException('Derelict does not exist.');
        }
        $this->wrecks[$nodeId][$key]['status'] = $status;
    }
}
