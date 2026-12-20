<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use DateTimeImmutable;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\ShipLink\ActionClaims;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use BadMethodCallException;

/**
 * In-memory action repository for simulation.
 */
final class MemoryActionRepository implements ActionRepository, TransactionalStore
{
    use RestoresTransactionState;

    public function __construct(private readonly GameClock $gameClock)
    {
    }

    /** @return array<string, mixed> */
    protected function transactionState(): array
    {
        return ['actions' => $this->actions, 'nextId' => $this->nextId];
    }

    /** @param array<string, mixed> $state */
    protected function restoreTransactionState(array $state): void
    {
        $this->actions = $state['actions'];
        $this->nextId = $state['nextId'];
    }


    /** @var array<int, Action> Indexed by action ID */
    private array $actions = [];

    private int $nextId = 1;

    public function find(int $id): ?Action
    {
        return $this->actions[$id] ?? null;
    }

    public function findForUpdate(int $id): ?Action
    {
        return $this->find($id);
    }

    public function findLatestScan(int $shipId, int $origin, int $target): ?Action
    {
        foreach (array_reverse($this->actions) as $action) {
            if (
                $action->ship_post_id === $shipId && $action->type === ActionType::ScanRoute
                && ($action->params['source_node_id'] ?? null) === $origin
                && ($action->params['target_node_id'] ?? null) === $target
            ) {
                return $action;
            }
        }
        return null;
    }

    public function findForShipPaginated(int $shipPostId, int $perPage = 20, ?int $before = null): array
    {
        throw new BadMethodCallException('MemoryActionRepository::findForShipPaginated() is not implemented.');
    }

    public function findForShip(int $shipPostId, ?int $limit = null): array
    {
        throw new BadMethodCallException('MemoryActionRepository::findForShip() is not implemented.');
    }

    public function findCurrentForShip(int $shipPostId): ?Action
    {
        throw new BadMethodCallException('MemoryActionRepository::findCurrentForShip() is not implemented.');
    }

    public function findPending(): array
    {
        return array_values(array_filter(
            $this->actions,
            fn (Action $a) => $a->status === ActionStatus::Pending && $a->isReady(Date::now(), $this->gameClock->now()),
        ));
    }

    public function findRunning(): array
    {
        throw new BadMethodCallException('MemoryActionRepository::findRunning() is not implemented.');
    }

    public function findDeferredUntil(DateTimeImmutable $until): array
    {
        return array_values(array_filter(
            $this->actions,
            static fn (Action $a) => (
                $a->status === ActionStatus::Pending
                && $a->deferred_until !== null
                && $a->deferred_until <= $until
            ) || (
                $a->status === ActionStatus::Running
                && $a->processing_at === null
                && $a->deferred_until !== null
                && $a->deferred_until <= $until
            ),
        ));
    }

    public function findByStatus(ActionStatus $status, ?int $limit = null): array
    {
        throw new BadMethodCallException('MemoryActionRepository::findByStatus() is not implemented.');
    }

    public function insert(Action $action): bool
    {
        $now = $this->gameClock->now();
        $action->id = $this->nextId++;
        $action->created_at ??= $now;
        $action->updated_at = $now;

        $this->actions[$action->id] = $action;
        $action->syncOriginal();

        return true;
    }

    public function update(Action $action): bool
    {
        if ($action->id === null || !isset($this->actions[$action->id])) {
            return false;
        }

        $action->updated_at = $this->gameClock->now();
        $this->actions[$action->id] = $action;
        $action->syncOriginal();

        return true;
    }

    public function save(Action $action): bool
    {
        if ($action->id === null) {
            return $this->insert($action);
        }

        return $this->update($action);
    }

    public function delete(int $id): bool
    {
        if (!isset($this->actions[$id])) {
            return false;
        }

        unset($this->actions[$id]);

        return true;
    }

    public function deleteForShip(int $shipPostId): int
    {
        throw new BadMethodCallException('MemoryActionRepository::deleteForShip() is not implemented.');
    }

    public function deleteOldCompleted(DateTimeImmutable $olderThan): int
    {
        throw new BadMethodCallException('MemoryActionRepository::deleteOldCompleted() is not implemented.');
    }

    public function countByStatus(): array
    {
        throw new BadMethodCallException('MemoryActionRepository::countByStatus() is not implemented.');
    }

    public function count(): int
    {
        return count($this->actions);
    }

    /**
     * Claim ready actions — filter pending and phase-ready running work.
     */
    public function claimReady(int $limit): ActionClaims
    {
        $now = Date::now();
        $gameNow = $this->gameClock->at($now);
        $ready = array_filter($this->actions, static fn (Action $action): bool => $action->isReady($now, $gameNow));
        usort($ready, static fn (Action $a, Action $b): int =>
            [$a->deferred_until, $a->id] <=> [$b->deferred_until, $b->id]);
        $claimed = [];

        foreach (array_slice($ready, 0, $limit) as $action) {
            $action->start();
            $action->updated_at = $this->gameClock->now();
            $action->syncOriginal();
            $claimed[] = $action;
        }

        return new ActionClaims($claimed);
    }

    /**
     * Get the earliest deferred_until timestamp among pending or phase-waiting running actions.
     *
     * Used by Simulation::advanceUntilIdle() to jump the clock forward.
     */
    public function nextDeferredUntil(): ?DateTimeImmutable
    {
        $earliest = null;

        foreach ($this->actions as $action) {
            if ($action->status->isFinalState() || $action->isBlocked()) {
                continue;
            }

            $next = max($action->deferred_until, $action->retry_at);
            if ($action->processing_at !== null) {
                $expires = Date::addSeconds($action->processing_at, Action::LEASE_SECONDS + 1);
                $next = max($next, $expires);
            }

            if ($next === null) {
                continue;
            }

            if ($earliest === null || $next < $earliest) {
                $earliest = $next;
            }
        }

        return $earliest;
    }

    /**
     * Claim a single pending or phase-ready running action.
     */
    public function claim(int $actionId): bool
    {
        $action = $this->find($actionId);
        $now = Date::now();
        if ($action === null || ! $action->isReady($now, $this->gameClock->at($now))) {
            return false;
        }

        $action->start();
        $action->updated_at = $this->gameClock->now();
        $action->syncOriginal();

        return true;
    }

    public function release(Action $action): bool
    {
        $current = $this->find($action->id);
        if (
            $action->processing_at === null
            || $current?->processing_at === null
            || ($current->processing_at <=> $action->processing_at) !== 0
        ) {
            return true;
        }
        $releasedAt = $this->gameClock->now();
        $current->recordClaimRelease($releasedAt);
        if ($current !== $action) {
            $action->recordClaimRelease($releasedAt);
        }
        return true;
    }

    public function releaseForRetry(Action $action, DateTimeImmutable $retryAt): bool
    {
        $current = $this->find($action->id);
        if (
            $current === null
            || $action->processing_at === null
            || ($current->processing_at <=> $action->processing_at) !== 0
        ) {
            return false;
        }

        $current->releaseForRetry($retryAt);
        return $this->update($current);
    }

    public function blockedIds(): array
    {
        $ids = [];
        foreach ($this->actions as $action) {
            if ($action->isBlocked()) {
                $ids[] = $action->id;
            }
        }

        return $ids;
    }

    public function resume(int $id): bool
    {
        $action = $this->find($id);
        if ($action === null || $action->isProcessing() || !in_array($id, $this->blockedIds(), true)) {
            return false;
        }

        $action->attempts = 0;
        $action->retry_at = Date::now();
        return $this->update($action);
    }
}
