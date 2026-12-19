<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Discovery\Systems\Observation;
use Helm\Discovery\Systems\SalvageEligibility;
use Helm\Discovery\Systems\SearchKind;
use Helm\Discovery\Systems\SearchProgress;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use RuntimeException;

/**
 * Private knowledge and shared consumption isolated to one simulation container.
 * @phpstan-import-type Deposit from DiscoveryRepository
 * @phpstan-import-type Wreck from DiscoveryRepository
 */
final class MemoryDiscoveryRepository implements DiscoveryRepository, TransactionalStore
{
    use RestoresTransactionState;

    /** @return array<string, mixed> */
    protected function transactionState(): array
    {
        return [
            'progress' => $this->progress,
            'sequences' => $this->sequences,
            'observations' => $this->observations,
            'deposits' => $this->deposits,
            'wrecks' => $this->wrecks,
        ];
    }

    /** @param array<string, mixed> $state */
    protected function restoreTransactionState(array $state): void
    {
        $this->observations = $state['observations'];
        $this->progress = $state['progress'];
        $this->sequences = $state['sequences'];
        $this->deposits = $state['deposits'];
        $this->wrecks = $state['wrecks'];
    }

    /** @var array<int, array<int, array<string, Observation>>> */
    private array $observations = [];

    public function scanWork(int $userId, int $nodeId, string $focus, bool $forUpdate = false): float
    {
        return ($this->progress[$userId][$nodeId][$focus] ?? new SearchProgress())->work;
    }

    public function addScanWork(int $userId, int $nodeId, string $focus, float $gain): float
    {
        $previous = $this->progress[$userId][$nodeId][$focus] ?? new SearchProgress();
        $total = $previous->work + $gain;
        $this->progress[$userId][$nodeId][$focus] = new SearchProgress($total, $previous->finds, $previous->nextWork);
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
        private readonly SalvageEligibility $eligibility,
    ) {
    }

    /** @return list<Observation> */
    public function known(int $userId, int $nodeId): array
    {
        return array_values($this->observations[$userId][$nodeId] ?? []);
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    public function knownKeys(int $userId, int $nodeId, array $keys, bool $forUpdate = false): array
    {
        $known = $this->observations[$userId][$nodeId] ?? [];
        return array_values(array_filter($keys, static fn (string $key): bool => isset($known[$key])));
    }

    public function knownByKey(int $userId, int $nodeId, string $key): ?Observation
    {
        return $this->observations[$userId][$nodeId][$key] ?? null;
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

    /** @var array<int, array<int, array<string, SearchProgress>>> */
    private array $progress = [];

    /** @var array<int, array<string, int>> */
    private array $sequences = [];

    public function progress(int $userId, int $nodeId, SearchKind $kind): SearchProgress
    {
        return $this->progress[$userId][$nodeId][$kind->value] ?? new SearchProgress();
    }

    public function saveProgress(int $userId, int $nodeId, SearchKind $kind, SearchProgress $progress): void
    {
        $this->progress[$userId][$nodeId][$kind->value] = $progress;
    }

    public function allocateIndex(int $nodeId, SearchKind $kind): int
    {
        $this->sequences[$nodeId][$kind->value] ??= 0;
        return ++$this->sequences[$nodeId][$kind->value];
    }

    /** @return list<string> */
    public function availableKeys(int $userId, int $nodeId, SearchKind $kind): array
    {
        $keys = [];
        $records = $kind === SearchKind::Resources ? $this->deposits : $this->wrecks;
        foreach ($records[$nodeId] ?? [] as $key => $record) {
            if (isset($this->observations[$userId][$nodeId][$key])) {
                continue;
            }
            if (isset($record['remaining_units'])) {
                if ($record['remaining_units'] > 0) {
                    $keys[] = $key;
                }
                continue;
            }
            $wreck = $this->wreck($nodeId, $key);
            if (
                $wreck !== null && $this->eligibility->allows($wreck, $nodeId)
                && $this->inventory->findAtLocation(0, LocationType::Ship, $wreck['ship_post_id']) !== []
            ) {
                $keys[] = $key;
            }
        }
        sort($keys, SORT_STRING);
        return $keys;
    }

    /** @return array<string, int> */
    public function reserves(int $userId, int $nodeId): array
    {
        $reserves = [];
        foreach ($this->observations[$userId][$nodeId] ?? [] as $key => $observation) {
            if (isset($this->deposits[$nodeId][$key])) {
                $reserves[$key] = $this->deposits[$nodeId][$key]['remaining_units'];
            }
        }
        return $reserves;
    }

    public function remember(int $userId, int $nodeId, Observation $observation): bool
    {
        $key = $observation->key;
        if (isset($this->observations[$userId][$nodeId][$key])) {
            return false;
        }
        $this->observations[$userId][$nodeId][$key] = $observation;
        return true;
    }

    public function updateObservation(int $userId, int $nodeId, Observation $observation): void
    {
        $key = $observation->key;
        $existing = $this->knownByKey($userId, $nodeId, $key);
        if ($existing !== null) {
            $this->observations[$userId][$nodeId][$key] = new Observation(
                $key,
                $observation->kind,
                $observation->label,
                $observation->details,
                $existing->discoveredAt,
            );
        }
    }

    /** @return Deposit|null */
    public function deposit(int $nodeId, string $key, bool $lock = false): ?array
    {
        return $this->deposits[$nodeId][$key] ?? null;
    }

    /** @return Deposit */
    public function ensureDeposit(int $nodeId, string $key, string $resource, int $units): array
    {
        return $this->deposits[$nodeId][$key] ??= [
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
