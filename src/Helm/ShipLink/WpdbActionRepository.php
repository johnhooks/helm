<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use DateTimeImmutable;
use Helm\Database\QueryFailure;
use Helm\Database\Schema;
use Helm\Database\WriteFailure;
use Helm\Database\Transaction;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Lib\HydratesModels;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\StellarWP\Models\Model;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use ValueError;

/**
 * Repository for ship actions table operations.
 *
 * Handles CRUD operations for the helm_ship_actions custom table.
 */
final class WpdbActionRepository implements ActionRepository
{
    use HydratesModels;

    public function __construct(private readonly GameClock $gameClock)
    {
    }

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

        if ($wpdb->last_error !== '') {
            throw new RuntimeException("Could not load ship action {$id}: " . $wpdb->last_error);
        }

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
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Unable to lock an action checkpoint.');
        }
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
        if ($wpdb->last_error !== '') {
            throw new RuntimeException("Could not read latest scan for ship {$shipId} from {$origin} to {$target}: " . $wpdb->last_error);
        }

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

        if ($wpdb->last_error !== '') {
            $cursor = $before ?? 'latest';
            throw new QueryFailure("Unable to read action history for ship {$shipPostId} before {$cursor}: {$wpdb->last_error}");
        }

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

        $eligible = $this->eligible(Date::now());
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE status = %s AND {$eligible} ORDER BY created_at ASC",
                $table,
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

        $now = $this->gameClock->now();
        $action->created_at ??= $now;
        $action->updated_at = $now;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;
        $row = $this->serializeToDbRow($action->toArray(), $action, self::COLUMN_MAP);

        if ($action->status->isFinalState()) {
            $row['recorded_at'] = Date::nowString();
        }
        $result = $wpdb->insert($table, $row);

        if ($result === false) {
            throw new WriteFailure("Unable to insert action for ship {$action->ship_post_id}: {$wpdb->last_error}");
        }

        $action->id = (int) $wpdb->insert_id;
        $action->syncOriginal();
        return true;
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

        // Explicitly write game time even when a same-second update looks clean.
        // Otherwise MySQL's ON UPDATE clause can replace it with wall time.
        $action->updated_at = $this->gameClock->now();
        $dirty['updated_at'] = $action->updated_at;

        $row = $this->serializeToDbRow($dirty, $action, self::COLUMN_MAP);
        $table = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;

        if ($action->status->isFinalState()) {
            $row['recorded_at'] = Date::nowString();
        }
        $result = $wpdb->update(
            $table,
            $row,
            ['id' => $action->id]
        );

        if ($result === false) {
            throw new WriteFailure("Unable to update action {$action->id}: {$wpdb->last_error}");
        }

        $action->syncOriginal();
        wp_cache_delete($action->id, self::CACHE_GROUP);
        return true;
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
                   AND COALESCE(recorded_at, updated_at) < %s",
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
     * Keep single and batch claims in sync with Action::isReady().
     */
    private function eligible(DateTimeImmutable $now): string
    {
        global $wpdb;

        return $wpdb->prepare(
            "status IN (%s, %s)
             AND (deferred_until IS NULL OR deferred_until <= %s)
             AND (processing_at IS NULL OR processing_at < %s)
             AND (retry_at IS NULL OR retry_at <= %s)
             AND (attempts < %d OR retry_at IS NOT NULL)
             AND (status = %s OR deferred_until IS NOT NULL OR processing_at IS NOT NULL OR retry_at IS NOT NULL)",
            ActionStatus::Pending->value,
            ActionStatus::Running->value,
            Date::toString($this->gameClock->at($now)),
            Date::toString(Date::subSeconds($now, Action::LEASE_SECONDS)),
            Date::toString($now),
            Action::MAX_ATTEMPTS,
            ActionStatus::Pending->value
        );
    }

    /** @return list<int> */
    private function readyIds(string $table, string $eligible, int $limit, int $offset): array
    {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE {$eligible} ORDER BY deferred_until, id LIMIT %d OFFSET %d",
            $table,
            $limit,
            $offset
        ));
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Unable to list ready actions.');
        }

        return array_values(array_map('intval', $ids));
    }

    /**
     * A locking scan of idx_ready can block another worker changing pending
     * to running, even for rows skipped by SKIP LOCKED. Use the index only
     * to list candidates. Lock by primary key and recheck eligibility.
     *
     * @return list<array<string, mixed>>
     */
    private function lockReadyRows(string $table, DateTimeImmutable $now, int $limit): array
    {
        global $wpdb;
        $eligible = $this->eligible($now);
        $rows = [];
        $offset = 0;
        while (count($rows) < $limit) {
            $remaining = $limit - count($rows);
            $ids = $this->readyIds($table, $eligible, $remaining, $offset);
            if ($ids === []) {
                break;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $locked = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i FORCE INDEX (PRIMARY) WHERE id IN ({$placeholders}) AND {$eligible}
                 ORDER BY deferred_until, id FOR UPDATE SKIP LOCKED",
                $table,
                ...$ids
            ), ARRAY_A);
            if ($wpdb->last_error !== '' || $locked === null) {
                throw new RuntimeException('Unable to lock ready actions.');
            }
            foreach ($locked as $row) {
                $rows[$row['id']] = $row;
            }
            if (count($ids) < $remaining) {
                break;
            }
            // Only read another page when a competing worker took some rows.
            $offset += count($ids);
        }
        return array_values($rows);
    }

    public function claimReady(int $limit): ActionClaims
    {
        return Transaction::run(function () use ($limit): ActionClaims {
            global $wpdb;

            $table = Schema::table(Schema::TABLE_SHIP_ACTIONS);
            $now = Date::now();
            $stamp = Date::toString($now);
            $gameStamp = Date::toString($this->gameClock->at($now));
            $rows = $this->lockReadyRows($table, $now, $limit);
            if ($rows === []) {
                return new ActionClaims([]);
            }

            $ids = array_column($rows, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = %s, processing_at = %s, updated_at = %s WHERE id IN ({$placeholders})",
                $table,
                ActionStatus::Running->value,
                $stamp,
                $gameStamp,
                ...$ids
            ));

            if ($updated !== count($rows)) {
                throw new RuntimeException('Unable to persist all action claims.');
            }

            $claims = [];
            $unreadable = [];
            foreach ($rows as $row) {
                wp_cache_delete((int) $row['id'], self::CACHE_GROUP);
                $row['status'] = ActionStatus::Running->value;
                $row['processing_at'] = $stamp;
                $row['updated_at'] = $gameStamp;
                try {
                    $claims[] = $this->hydrate($row);
                } catch (ValueError | JsonException | InvalidArgumentException $error) {
                    $unreadable[(int) $row['id']] = $error;
                    // A stored row that cannot be decoded needs repair. Keep its original data.
                    $blocked = $wpdb->update(
                        $table,
                        ['processing_at' => null, 'retry_at' => null, 'attempts' => Action::MAX_ATTEMPTS],
                        ['id' => $row['id'], 'processing_at' => $stamp]
                    );
                    if ($blocked !== 1) {
                        throw new RuntimeException('Unable to block an unreadable ship action.', 0, $error);
                    }
                }
            }

            return new ActionClaims($claims, $unreadable);
        });
    }

    public function claim(int $actionId): bool
    {
        global $wpdb;

        $now = Date::now();
        $eligible = $this->eligible($now);
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = %s, processing_at = %s, updated_at = %s
             WHERE id = %d AND {$eligible}",
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            ActionStatus::Running->value,
            Date::toString($now),
            Date::toString($this->gameClock->at($now)),
            $actionId
        ));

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
        $releasedAt = $this->gameClock->now();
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
        global $wpdb;

        if ($action->processing_at === null) {
            return false;
        }

        $updated = $wpdb->update(
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            [
                'processing_at' => null,
                'retry_at' => Date::toString($retryAt),
                'attempts' => $action->nextAttempt(),
                'updated_at' => Date::toString($this->gameClock->now()),
            ],
            ['id' => $action->id, 'processing_at' => Date::toString($action->processing_at)]
        );
        if ($updated === false) {
            throw new RuntimeException('Unable to defer the failed checkpoint.');
        }

        if ($updated === 1) {
            $action->releaseForRetry($retryAt);
            wp_cache_delete($action->id, self::CACHE_GROUP);
        }

        return $updated === 1;
    }

    /**
     * @return list<int>
     */
    public function blockedIds(): array
    {
        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE status IN (%s, %s) AND attempts >= %d AND retry_at IS NULL ORDER BY id",
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            ActionStatus::Pending->value,
            ActionStatus::Running->value,
            Action::MAX_ATTEMPTS
        ));

        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Unable to read blocked ship actions.');
        }

        return array_values(array_map('intval', $ids));
    }

    public function resume(int $id): bool
    {
        global $wpdb;

        $now = Date::nowString();
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET attempts = 0, retry_at = %s, updated_at = %s
             WHERE id = %d AND status IN (%s, %s) AND processing_at IS NULL AND attempts >= %d AND retry_at IS NULL",
            Schema::table(Schema::TABLE_SHIP_ACTIONS),
            $now,
            Date::toString($this->gameClock->now()),
            $id,
            ActionStatus::Pending->value,
            ActionStatus::Running->value,
            Action::MAX_ATTEMPTS
        ));

        if ($updated === false) {
            throw new RuntimeException('Unable to resume the blocked ship action.');
        }

        if ($updated === 1) {
            wp_cache_delete($id, self::CACHE_GROUP);
        }

        return $updated === 1;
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
