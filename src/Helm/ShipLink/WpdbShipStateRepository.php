<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Core\ErrorCode;
use Helm\Database\LockUnavailableException;
use Helm\Database\QueryFailure;
use Helm\Database\Schema;
use Helm\Database\WriteFailure;
use Helm\Exceptions\HelmException;
use Helm\Lib\Date;
use Helm\Lib\HydratesModels;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\ShipState;
use Helm\Ships\ShipPost;
use mysqli;

/**
 * Repository for ship state table operations.
 *
 * Handles CRUD operations for the helm_ship_state custom table.
 */
final class WpdbShipStateRepository implements ShipStateRepository
{
    use HydratesModels;

    /**
     * Find ship state by post ID.
     */
    public function find(int $shipPostId): ?ShipState
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE ship_post_id = %d",
                $shipPostId
            ),
            ARRAY_A
        );

        if ($wpdb->last_error !== '') {
            throw new QueryFailure("Unable to read state for ship {$shipPostId}: {$wpdb->last_error}");
        }

        if ($row === null) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function requireOperational(int $shipPostId): ShipState
    {
        global $wpdb;

        // A missing node must remain distinguishable from a missing ship state.
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT s.*, n.id AS position_id FROM %i s
             LEFT JOIN %i n ON n.id = s.node_id
             WHERE s.ship_post_id = %d',
            Schema::table(Schema::TABLE_SHIP_STATE),
            Schema::table(Schema::TABLE_NAV_NODES),
            $shipPostId
        ), ARRAY_A);

        if ($wpdb->last_error !== '') {
            throw new QueryFailure("Unable to read operational state for ship {$shipPostId}: {$wpdb->last_error}");
        }

        if ($row === null) {
            throw new HelmException(ErrorCode::ShipInvalidState, __('Ship state is unavailable.', 'helm'));
        }
        if ($row['position_id'] === null) {
            throw new HelmException(ErrorCode::ShipNoPosition, __('Ship position is unavailable.', 'helm'));
        }

        unset($row['position_id']);
        return $this->hydrate($row);
    }

    /**
     * Find ship state for a user.
     */
    public function findForUser(int $userId): ?ShipState
    {
        $ship = ShipPost::findForUser($userId);

        if ($ship === null) {
            return null;
        }

        return $this->find($ship->postId());
    }

    /**
     * Check if state exists for a ship.
     */
    public function exists(int $shipPostId): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE ship_post_id = %d",
                $shipPostId
            )
        );

        if ($wpdb->last_error !== '') {
            throw new QueryFailure("Unable to check state for ship {$shipPostId}: {$wpdb->last_error}");
        }

        return (int) $count > 0;
    }

    /**
     * Insert a new ship state record.
     */
    public function insert(ShipState $state): bool
    {
        global $wpdb;

        $now = Date::now();
        $state->created_at = $now;
        $state->updated_at = $now;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;
        $row = $this->serializeToDbRow($state->toArray(), $state);

        $inserted = $wpdb->insert($table, $row);

        if ($inserted === false) {
            $cause = $wpdb->last_error !== '' ? $wpdb->last_error : 'database write failed';
            throw new WriteFailure("Unable to initialize state for ship {$state->ship_post_id}: {$cause}");
        }

        $state->syncOriginal();
        return true;
    }

    /**
     * Update an existing ship state record.
     *
     * Uses dirty tracking for efficient partial updates.
     */
    public function update(ShipState $state): bool
    {
        global $wpdb;

        $dirty = $state->getDirty();

        if ($dirty === []) {
            return true;
        }

        $state->updated_at = Date::now();
        $dirty = $state->getDirty();

        $row = $this->serializeToDbRow($dirty, $state);
        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $result = $wpdb->update(
            $table,
            $row,
            ['ship_post_id' => $state->ship_post_id]
        );

        if ($result === false) {
            throw new WriteFailure("Unable to update state for ship {$state->ship_post_id}: {$wpdb->last_error}");
        }

        $state->syncOriginal();
        return true;
    }

    /**
     * Save ship state (insert or update).
     */
    public function save(ShipState $state): bool
    {
        if (!$this->exists($state->ship_post_id)) {
            return $this->insert($state);
        }

        return $this->update($state);
    }

    /**
     * Delete ship state by post ID.
     */
    public function delete(int $shipPostId): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $result = $wpdb->delete($table, ['ship_post_id' => $shipPostId]);

        return $result !== false;
    }

    /**
     * Get all ships at a specific node.
     *
     * @return array<ShipState>
     */
    public function findAtNode(int $nodeId): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE node_id = %d",
                $nodeId
            ),
            ARRAY_A
        );

        if ($wpdb->last_error !== '') {
            throw new QueryFailure("Unable to read ships at node {$nodeId}: {$wpdb->last_error}");
        }

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Get ships with a current action.
     *
     * @return array<ShipState>
     */
    public function findWithCurrentAction(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $rows = $wpdb->get_results(
            "SELECT * FROM {$table} WHERE current_action_id IS NOT NULL",
            ARRAY_A
        );

        if ($wpdb->last_error !== '') {
            throw new QueryFailure("Unable to read ships with active actions: {$wpdb->last_error}");
        }

        return array_map(
            fn(array $row) => $this->hydrate($row),
            $rows
        );
    }

    /**
     * Update just the node_id for a ship.
     */
    public function updateNodeId(int $shipPostId, ?int $nodeId): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $result = $wpdb->update(
            $table,
            [
                'node_id'    => $nodeId,
                'updated_at' => Date::nowString(),
            ],
            ['ship_post_id' => $shipPostId]
        );

        return $result !== false;
    }

    /**
     * Update just the current_action_id for a ship.
     */
    public function updateCurrentAction(int $shipPostId, ?int $actionId): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $result = $wpdb->update(
            $table,
            [
                'current_action_id' => $actionId,
                'updated_at'        => Date::nowString(),
            ],
            ['ship_post_id' => $shipPostId]
        );

        return $result !== false;
    }

    /**
     * Lock a ship's state row for update within a transaction.
     *
     * Returns the current_action_id (null if slot is free).
     * Uses NOWAIT to fail immediately if locked by another transaction.
     * Must be called within an active transaction.
     *
     * @throws LockUnavailableException If row is locked by another transaction.
     * @throws QueryFailure If the lock query failed.
     */
    public function lockForUpdate(int $shipPostId): ?int
    {
        global $wpdb;

        $table = $wpdb->prefix . Schema::TABLE_SHIP_STATE;

        $previous = $wpdb->suppress_errors(true);
        try {
            $currentActionId = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT current_action_id FROM {$table} WHERE ship_post_id = %d FOR UPDATE NOWAIT",
                    $shipPostId
                )
            );
            $error = $wpdb->last_error;
        } finally {
            $wpdb->suppress_errors($previous);
        }
        if ($error !== '') {
            $errno = $wpdb->dbh instanceof mysqli ? $wpdb->dbh->errno : 0;
            if (LockUnavailableException::isContention($errno)) {
                throw new LockUnavailableException('Ship is locked by another operation', $errno);
            }
            throw new QueryFailure("Unable to lock state for ship {$shipPostId}: {$error}", $errno);
        }

        return $currentActionId !== null ? (int) $currentActionId : null;
    }

    /**
     * Hydrate a model from a database row.
     *
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ShipState
    {
        /** @var ShipState */
        return $this->hydrateModel(ShipState::class, $row);
    }
}
