<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use DateTimeImmutable;
use Helm\Database\Schema;
use Helm\Database\Transaction;
use Helm\Lib\Date;
use Helm\Lib\HydratesModels;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\StellarWP\Models\Model;

/**
 * Repository for ship actions table operations.
 *
 * Handles CRUD operations for the helm_ship_actions custom table.
 */
final class WpdbActionRepository implements ActionRepository
{
    use HydratesModels;

    /**
     * Column mapping for property names to database columns.
     */
    private const COLUMN_MAP = ['type' => 'action_type'];

    private const CACHE_GROUP = 'helm_ship_actions';

    /**
     * Find an action by ID.
     */
    public function find(int $id): ?Action
    {
        /** @var array<string, mixed>|false $cached */
        $cached = wp_cache_get($id, self::CACHE_GROUP);

        if (is_array($cached)) {
            return $this->hydrate($cached);
        }

        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );

        if ($row === null) {
            return null;
        }

        wp_cache_set($id, $row, self::CACHE_GROUP);

        return $this->hydrate($row);
    }

    public function findForUpdate(int $id): ?Action
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id = %d FOR UPDATE',
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            $id,
        ), ARRAY_A);
        return $row === null ? null : $this->hydrate($row);
    }

    public function findLatestScan(int $shipId, int $origin, int $target): ?Action
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE ship_post_id = %d AND action_type = 'scan_route'
            AND JSON_EXTRACT(params, '$.source_node_id') = %d
            AND JSON_EXTRACT(params, '$.target_node_id') = %d ORDER BY id DESC LIMIT 1",
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            $shipId,
            $origin,
            $target
        ), ARRAY_A);
        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Find actions for a ship with cursor-based pagination.
     *
     * @return array{actions: array<Action>, has_more: bool}
     */
    public function findForShipPaginated(int $shipPostId, int $perPage = 20, ?int $before = null): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        if ($before !== null) {
            $sql = $wpdb->prepare(
                "SELECT * FROM {$table} WHERE ship_post_id = %d AND id < %d ORDER BY id DESC LIMIT %d",
                $shipPostId,
                $before,
                $perPage + 1
            );
        } else {
            $sql = $wpdb->prepare(
                "SELECT * FROM {$table} WHERE ship_post_id = %d ORDER BY id DESC LIMIT %d",
                $shipPostId,
                $perPage + 1
            );
        }

        $rows = $wpdb->get_results($sql, ARRAY_A);

        $hasMore = count($rows) > $perPage;

        if ($hasMore) {
            array_pop($rows);
        }

        return [
            'actions'  => array_map(fn(array $row) => $this->hydrate($row), $rows),
            'has_more' => $hasMore,
        ];
    }

    /**
     * Find all actions for a ship.
     *
     * @return array<Action>
     */
    public function findForShip(int $shipPostId, ?int $limit = null): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE ship_post_id = %d ORDER BY created_at DESC",
            $shipPostId
        );

        if ($limit !== null) {
            $sql .= $wpdb->prepare(' LIMIT %d', $limit);
        }

        $rows = $wpdb->get_results($sql, ARRAY_A);

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Find the current (non-complete) action for a ship.
     */
    public function findCurrentForShip(int $shipPostId): ?Action
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE ship_post_id = %d
                   AND status IN (%s, %s)
                 ORDER BY created_at DESC
                 LIMIT 1",
                $shipPostId,
                ActionStatus::Pending->value,
                ActionStatus::Running->value
            ),
            ARRAY_A
        );

        if ($row === null) {
            return null;
        }

        return $this->hydrate($row);
    }

    /**
     * Find all pending actions ready to process.
     *
     * @return array<Action>
     */
    public function findPending(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE status = %s
                   AND (deferred_until IS NULL OR deferred_until <= NOW())
                 ORDER BY created_at ASC",
                ActionStatus::Pending->value
            ),
            ARRAY_A
        );

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Find all running actions.
     *
     * @return array<Action>
     */
    public function findRunning(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE status = %s ORDER BY created_at ASC",
                ActionStatus::Running->value
            ),
            ARRAY_A
        );

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Find actions that are deferred until a specific time or earlier.
     *
     * @return array<Action>
     */
    public function findDeferredUntil(DateTimeImmutable $until): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE status IN (%s, %s)
                   AND deferred_until IS NOT NULL
                   AND deferred_until <= %s
                   AND (status = %s OR processing_at IS NULL)
                 ORDER BY deferred_until ASC",
                ActionStatus::Pending->value,
                ActionStatus::Running->value,
                $until->format('Y-m-d H:i:s'),
                ActionStatus::Pending->value
            ),
            ARRAY_A
        );

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Find actions by status.
     *
     * @return array<Action>
     */
    public function findByStatus(ActionStatus $status, ?int $limit = null): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE status = %s ORDER BY created_at DESC",
            $status->value
        );

        if ($limit !== null) {
            $sql .= $wpdb->prepare(' LIMIT %d', $limit);
        }

        $rows = $wpdb->get_results($sql, ARRAY_A);

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Insert a new action.
     */
    public function insert(Action $action): bool
    {
        global $wpdb;

        $now = Date::now();
        $action->created_at = $now;
        $action->updated_at = $now;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;
        $row = $this->serializeToDbRow($action->toArray(), $action, self::COLUMN_MAP);

        $result = $wpdb->insert($table, $row);

        if ($result !== false) {
            $action->id = (int) $wpdb->insert_id;
            $action->syncOriginal();
        }

        return $result !== false;
    }

    /**
     * Update an existing action.
     */
    public function update(Action $action): bool
    {
        global $wpdb;

        $dirty = $action->getDirty();

        if ($dirty === []) {
            return true;
        }

        $action->updated_at = Date::now();
        $dirty = $action->getDirty();

        $row = $this->serializeToDbRow($dirty, $action, self::COLUMN_MAP);
        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $result = $wpdb->update(
            $table,
            $row,
            ['id' => $action->id]
        );

        if ($result !== false) {
            $action->syncOriginal();
            wp_cache_delete($action->id, self::CACHE_GROUP);
        }

        return $result !== false;
    }

    /**
     * Save an action (insert or update).
     */
    public function save(Action $action): bool
    {
        if ($action->id === null) {
            return $this->insert($action);
        }

        return $this->update($action);
    }

    /**
     * Delete an action by ID.
     */
    public function delete(int $id): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $result = $wpdb->delete($table, ['id' => $id]);

        if ($result !== false) {
            wp_cache_delete($id, self::CACHE_GROUP);
        }

        return $result !== false;
    }

    /**
     * Delete all actions for a ship.
     */
    public function deleteForShip(int $shipPostId): int
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $result = $wpdb->delete($table, ['ship_post_id' => $shipPostId]);

        return $result !== false ? $result : 0;
    }

    /**
     * Delete completed actions older than a certain age.
     *
     * @return int Number of deleted records
     */
    public function deleteOldCompleted(DateTimeImmutable $olderThan): int
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $result = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE status IN (%s, %s, %s)
                   AND updated_at < %s",
                ActionStatus::Fulfilled->value,
                ActionStatus::Partial->value,
                ActionStatus::Failed->value,
                $olderThan->format('Y-m-d H:i:s')
            )
        );

        return $result !== false ? (int) $result : 0;
    }

    /**
     * Count actions by status.
     *
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $rows = $wpdb->get_results(
            "SELECT status, COUNT(*) as count FROM {$table} GROUP BY status",
            ARRAY_A
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['count'];
        }

        return $counts;
    }

    /**
     * Count total actions.
     */
    public function count(): int
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    /**
     * Claim a batch of ready actions for processing.
     *
     * Uses SKIP LOCKED for non-blocking concurrent access.
     * Actions are atomically marked as Running before being returned.
     *
     * @return array<Action> Claimed actions (already marked as Running)
     */
    public function claimReady(int $limit = 50): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;
        $now = Date::now();
        $nowString = Date::toString($now);
        $staleThreshold = Date::toString(Date::subMinutes($now, 5));

        // Transaction for atomic claim (uses savepoints when nested)
        Transaction::begin();

        // Select ready actions with row-level locking, skipping locked rows.
        // Ready = pending elapsed work, phase-waiting running work, or stale locks.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE (
                     status = %s
                     AND (deferred_until IS NULL OR deferred_until <= %s)
                     AND (processing_at IS NULL OR processing_at < %s)
                 ) OR (
                     status = %s
                     AND processing_at IS NULL
                     AND deferred_until IS NOT NULL
                     AND deferred_until <= %s
                 ) OR (
                     status = %s
                     AND processing_at < %s
                 )
                 ORDER BY deferred_until ASC, id ASC
                 LIMIT %d
                 FOR UPDATE SKIP LOCKED",
                ActionStatus::Pending->value,
                $nowString,
                $staleThreshold,
                ActionStatus::Running->value,
                $nowString,
                ActionStatus::Running->value,
                $staleThreshold,
                $limit
            ),
            ARRAY_A
        );

        if ($rows === null || $rows === []) {
            Transaction::commit();
            return [];
        }

        // Get the IDs we selected
        $ids = array_map(fn(array $row) => (int) $row['id'], $rows);
        $idPlaceholders = implode(',', array_fill(0, count($ids), '%d'));

        // Update all claimed rows to Running status
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table}
                 SET status = %s, processing_at = %s, updated_at = %s
                 WHERE id IN ({$idPlaceholders})",
                ActionStatus::Running->value,
                $nowString,
                $nowString,
                ...$ids
            )
        );

        foreach ($ids as $id) {
            wp_cache_delete($id, self::CACHE_GROUP);
        }

        Transaction::commit();

        // Hydrate and return the actions with updated status
        return array_map(function (array $row) use ($nowString): Action {
            $row['status'] = ActionStatus::Running->value;
            $row['processing_at'] = $nowString;
            return $this->hydrate($row);
        }, $rows);
    }

    /**
     * Atomically claim a single action for processing.
     *
     * Claims pending actions and phase-ready running actions.
     */
    public function claim(int $actionId): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        $nowString = Date::nowString();
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table}
                 SET status = %s, processing_at = %s, updated_at = %s
                 WHERE id = %d
                   AND (
                       (
                           status = %s
                           AND (deferred_until IS NULL OR deferred_until <= %s)
                       ) OR (
                           status = %s
                           AND processing_at IS NULL
                           AND deferred_until IS NOT NULL
                           AND deferred_until <= %s
                       )
                   )",
                ActionStatus::Running->value,
                $nowString,
                $nowString,
                $actionId,
                ActionStatus::Pending->value,
                $nowString,
                ActionStatus::Running->value,
                $nowString
            )
        );

        if ($updated === 1) {
            wp_cache_delete($actionId, self::CACHE_GROUP);
        }

        return $updated === 1;
    }

    /**
     * Release the processing lock on an action.
     */
    public function release(Action $action): bool
    {
        global $wpdb;
        if ($action->processing_at === null) {
            return true;
        }

        // A worker may release only the lease it received from the queue.
        $releasedAt = Date::now();
        $updated = $wpdb->update(
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            ['processing_at' => null, 'updated_at' => Date::toString($releasedAt)],
            ['id' => $action->id, 'processing_at' => Date::toString($action->processing_at)]
        );
        if ($updated === 1) {
            $action->recordClaimRelease($releasedAt);
            wp_cache_delete($action->id, self::CACHE_GROUP);
        }
        return $updated !== false;
    }

    /**
     * Release an action and defer it for a later retry.
     */
    public function releaseForRetry(Action $action, DateTimeImmutable $retryAt): bool
    {
        $action->releaseForRetry($retryAt);
        return $this->update($action);
    }

    /**
     * Hydrate a model from a database row.
     *
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Action
    {
        // Map DB column name to model property name
        if (isset($row['action_type'])) {
            $row['type'] = $row['action_type'];
            unset($row['action_type']);
        }

        $model = Action::fromData(
            $row,
            Model::BUILD_MODE_IGNORE_MISSING | Model::BUILD_MODE_IGNORE_EXTRA
        );
        $model->syncOriginal();

        return $model;
    }
}
