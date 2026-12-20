<?php

declare(strict_types=1);

namespace Helm\ShipLink\Contracts;

use DateTimeImmutable;
use Helm\ShipLink\ActionClaims;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Models\Action;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use ValueError;

/**
 * Repository contract for ship action operations.
 */
interface ActionRepository
{
    /**
     * Find an action by ID.
     *
     * @param int $id
     * @return Action|null Null if the lookup succeeded and the action was absent.
     * @throws RuntimeException If the lookup failed.
     * @throws ValueError|JsonException|InvalidArgumentException If the stored action cannot be decoded.
     */
    public function find(int $id): ?Action;

    /**
     * Read fresh action state under a row lock. Caller must hold a transaction.
     */
    public function findForUpdate(int $id): ?Action;

    /** Latest scan of this corridor by this ship, for retained discovery depth. */
    public function findLatestScan(int $shipId, int $origin, int $target): ?Action;

    /**
     * Find actions for a ship with cursor-based pagination.
     *
     * @param int $shipPostId
     * @param int $perPage
     * @param int|null $before
     * @return array{actions: array<Action>, has_more: bool}
     */
    public function findForShipPaginated(int $shipPostId, int $perPage = 20, ?int $before = null): array;

    /**
     * Find all actions for a ship.
     *
     * @param int $shipPostId
     * @param int|null $limit
     * @return array<Action>
     */
    public function findForShip(int $shipPostId, ?int $limit = null): array;

    /**
     * Find the current (non-complete) action for a ship.
     *
     * @param int $shipPostId
     * @return Action|null
     */
    public function findCurrentForShip(int $shipPostId): ?Action;

    /**
     * Find all pending actions ready to process.
     *
     * @return array<Action>
     */
    public function findPending(): array;

    /**
     * Find all running actions.
     *
     * @return array<Action>
     */
    public function findRunning(): array;

    /**
     * Find actions that are deferred until a specific time or earlier.
     *
     * Includes pending actions and phase-waiting running actions whose
     * processing lock is clear.
     *
     * @param DateTimeImmutable $until
     * @return array<Action>
     */
    public function findDeferredUntil(DateTimeImmutable $until): array;

    /**
     * Find actions by status.
     *
     * @param ActionStatus $status
     * @param int|null $limit
     * @return array<Action>
     */
    public function findByStatus(ActionStatus $status, ?int $limit = null): array;

    /**
     * Insert a new action.
     *
     * @param Action $action
     * @return bool
     */
    public function insert(Action $action): bool;

    /**
     * Update an existing action.
     *
     * @param Action $action
     * @return bool
     */
    public function update(Action $action): bool;

    /**
     * Save an action (insert or update).
     *
     * @param Action $action
     * @return bool
     */
    public function save(Action $action): bool;

    /**
     * Delete an action by ID.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool;

    /**
     * Delete all actions for a ship.
     *
     * @param int $shipPostId
     * @return int Number of deleted records
     */
    public function deleteForShip(int $shipPostId): int;

    /**
     * Delete completed actions older than a certain age.
     *
     * @param DateTimeImmutable $olderThan
     * @return int Number of deleted records
     */
    public function deleteOldCompleted(DateTimeImmutable $olderThan): int;

    /**
     * Count actions by status.
     *
     * @return array<string, int>
     */
    public function countByStatus(): array;

    /**
     * Count total actions.
     *
     * @return int
     */
    public function count(): int;

    /**
     * Claim a batch of ready actions for processing.
     *
     * Uses SKIP LOCKED for non-blocking concurrent access.
     * Ready actions include pending actions and phase-waiting running actions.
     * Actions are atomically marked as Running before being returned.
     *
     * Unreadable rows count toward the limit and remain blocked for repair.
     */
    public function claimReady(int $limit): ActionClaims;

    /**
     * @return list<int> Open action IDs awaiting operator intervention.
     */
    public function blockedIds(): array;

    /**
     * Re-enable a blocked checkpoint without moving its game deadline.
     */
    public function resume(int $id): bool;

    /**
     * Atomically claim a single action for processing.
     *
     * Claims pending actions and phase-ready running actions.
     *
     * @param int $actionId
     * @return bool True if the action was successfully claimed
     */
    public function claim(int $actionId): bool;

    /**
     * Release the supplied claim if it still belongs to this worker.
     *
     * @param Action $action
     * @return bool True if released or the claim has already ended
     */
    public function release(Action $action): bool;

    /**
     * Release an action for retry at a later time.
     *
     * @param Action $action
     * @param DateTimeImmutable $retryAt
     * @return bool True if the action was released
     */
    public function releaseForRetry(Action $action, DateTimeImmutable $retryAt): bool;
}
