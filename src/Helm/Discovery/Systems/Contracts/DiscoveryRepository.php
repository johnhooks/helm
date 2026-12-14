<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Contracts;

use Helm\Discovery\Systems\Generation\DerelictBlueprint;

/**
 * Private observations and shared consumption state. Writes run in an action transaction.
 * Database row IDs and timestamps are not part of shared target snapshots.
 *
 * @phpstan-type Deposit array{node_id: int, discovery_key: string, resource_slug: string, initial_units: int, remaining_units: int}
 * @phpstan-type Observation array{key: string, kind: string, label: string, details: array<string, mixed>, discovered_at?: string}
 * @phpstan-type WreckShip array{owner_id: int, node_id: int|null, current_action_id: int|null}
 * @phpstan-type Wreck array{node_id: int, discovery_key: string, ship_post_id: int, status: string, ship: WreckShip|null}
 */
interface DiscoveryRepository
{
    /**
     * Use forUpdate after lockSystem to see the latest committed survey progress.
     * @return list<Observation>
     */
    public function known(int $userId, int $nodeId, bool $forUpdate = false): array;

    /** @return list<int> */
    public function knownSystemIds(int $userId): array;

    public function lockSystem(int $nodeId): void;

    /** Current read under lockSystem when mutating. Work is measured in reference study hours. */
    public function scanWork(int $userId, int $nodeId, string $focus, bool $forUpdate = false): float;

    /** Atomically accumulate work and return the new total within the caller's transaction. */
    public function addScanWork(int $userId, int $nodeId, string $focus, float $gain): float;

    /** @param Observation $observation */
    public function remember(int $userId, int $nodeId, array $observation): void;

    /** @return Deposit|null */
    public function deposit(int $nodeId, string $key, bool $lock = false): ?array;

    /** Caller holds the system lock in its transaction before first materialization. */
    public function createDeposit(int $nodeId, string $key, string $resource, int $units): void;

    public function setRemainingUnits(int $nodeId, string $key, int $units): void;

    /** Return the record with its current ship identity/state snapshot, or null if absent.
     * @return Wreck|null
     */
    public function wreck(int $nodeId, string $key, bool $lock = false): ?array;

    /** Allocate a real ship identity using the shared starting-condition blueprint. */
    public function createWreck(int $nodeId, string $key, DerelictBlueprint $blueprint): void;

    public function setWreckStatus(int $nodeId, string $key, string $status): void;
}
