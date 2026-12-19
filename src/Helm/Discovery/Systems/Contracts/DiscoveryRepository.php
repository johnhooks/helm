<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Contracts;

use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Discovery\Systems\Observation;
use Helm\Discovery\Systems\SearchKind;
use Helm\Discovery\Systems\SearchProgress;

/**
 * Private observations and shared consumption state. Writes run in an action transaction.
 * Database row IDs and timestamps are not part of shared target snapshots.
 *
 * @phpstan-type Deposit array{node_id: int, discovery_key: string, resource_slug: string, initial_units: int, remaining_units: int}
 * @phpstan-type WreckShip array{owner_id: int, node_id: int|null, current_action_id: int|null}
 * @phpstan-type Wreck array{node_id: int, discovery_key: string, ship_post_id: int, status: string, ship: WreckShip|null}
 */
interface DiscoveryRepository
{
    /** @return list<Observation> */
    public function known(int $userId, int $nodeId): array;

    /**
     * Return exact matches in candidate order. Use a current read only under the system lock.
     *
     * @param list<string> $keys
     * @return list<string>
     */
    public function knownKeys(int $userId, int $nodeId, array $keys, bool $forUpdate = false): array;

    public function knownByKey(int $userId, int $nodeId, string $key): ?Observation;

    /** @return list<int> */
    public function knownSystemIds(int $userId): array;

    public function lockSystem(int $nodeId): void;

    /** Current read under lockSystem when mutating. Work is measured in reference study hours. */
    public function scanWork(int $userId, int $nodeId, string $focus, bool $forUpdate = false): float;

    /** Atomically accumulate work and return the new total within the caller's transaction. */
    public function addScanWork(int $userId, int $nodeId, string $focus, float $gain): float;

    /** Read the pilot's private threshold under the system lock. */
    public function progress(int $userId, int $nodeId, SearchKind $kind): SearchProgress;

    public function saveProgress(int $userId, int $nodeId, SearchKind $kind, SearchProgress $progress): void;

    /** Allocate only when creating a find inside the locked transaction. */
    public function allocateIndex(int $nodeId, SearchKind $kind): int;

    /** @return list<string> Snapshot of eligible keys. Recheck the chosen target under lock. */
    public function availableKeys(int $userId, int $nodeId, SearchKind $kind): array;

    /** @return array<string, int> Current reserves for known deposits only. */
    public function reserves(int $userId, int $nodeId): array;

    /**
     * Record a first observation atomically. Return false when already known.
     */
    public function remember(int $userId, int $nodeId, Observation $observation): bool;

    /** Update existing knowledge, retaining the first discovery time. */
    public function updateObservation(int $userId, int $nodeId, Observation $observation): void;

    /** @return Deposit|null */
    public function deposit(int $nodeId, string $key, bool $lock = false): ?array;

    /**
     * Ensure a deposit exists under the system lock. Never refill existing stock.
     * @return Deposit
     */
    public function ensureDeposit(int $nodeId, string $key, string $resource, int $units): array;

    public function setRemainingUnits(int $nodeId, string $key, int $units): void;

    /** Return the record with its current ship identity/state snapshot, or null if absent.
     * @return Wreck|null
     */
    public function wreck(int $nodeId, string $key, bool $lock = false): ?array;

    /** Allocate a real ship identity using the shared starting-condition blueprint. */
    public function createWreck(int $nodeId, string $key, DerelictBlueprint $blueprint): void;

    public function setWreckStatus(int $nodeId, string $key, string $status): void;
}
