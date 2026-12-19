<?php

declare(strict_types=1);

namespace Helm\Database;

use WP_Error;

/**
 * Centralized database schema management.
 *
 * All custom tables for the Helm plugin are defined here.
 * Uses WordPress dbDelta for idempotent table creation/updates.
 *
 * @see https://developer.wordpress.org/reference/functions/dbdelta/
 */
final class Schema
{
    // Table name constants (without prefix)
    public const TABLE_DISCOVERIES = 'helm_discoveries';
    public const TABLE_NAV_NODES = 'helm_nav_nodes';
    public const TABLE_NAV_EDGES = 'helm_nav_edges';
    public const TABLE_NAV_ROUTES = 'helm_nav_routes';
    public const TABLE_CELESTIALS = 'helm_celestials';
    public const TABLE_PRODUCTS = 'helm_products';
    public const TABLE_INVENTORY = 'helm_inventory';
    public const TABLE_SHIP_STATE = 'helm_ship_state';
    public const TABLE_SHIP_ACTIONS = 'helm_ship_actions';
    public const TABLE_BROADCAST_EVENTS = 'helm_broadcast_events';
    public const TABLE_USER_NODE = 'helm_user_node';
    public const TABLE_USER_EDGE = 'helm_user_edge';
    public const TABLE_SYSTEM_KNOWLEDGE = 'helm_system_knowledge';
    public const TABLE_FIND_SEQUENCES = 'helm_find_sequences';
    public const TABLE_SYSTEM_SCAN_WORK = 'helm_system_scan_work';
    public const TABLE_RESOURCE_DEPOSITS = 'helm_resource_deposits';
    public const TABLE_DRIVE_OBSERVATIONS = 'helm_drive_observations';
    public const TABLE_DERELICTS = 'helm_derelicts';

    /**
     * All custom tables (without prefix).
     */
    public const TABLES = [
        self::TABLE_DISCOVERIES,
        self::TABLE_NAV_NODES,
        self::TABLE_NAV_EDGES,
        self::TABLE_NAV_ROUTES,
        self::TABLE_CELESTIALS,
        self::TABLE_PRODUCTS,
        self::TABLE_INVENTORY,
        self::TABLE_SHIP_STATE,
        self::TABLE_SHIP_ACTIONS,
        self::TABLE_BROADCAST_EVENTS,
        self::TABLE_USER_NODE,
        self::TABLE_USER_EDGE,
        self::TABLE_SYSTEM_KNOWLEDGE,
        self::TABLE_SYSTEM_SCAN_WORK,
        self::TABLE_FIND_SEQUENCES,
        self::TABLE_RESOURCE_DEPOSITS,
        self::TABLE_DERELICTS,
        self::TABLE_DRIVE_OBSERVATIONS,
    ];

    /**
     * Current schema version.
     * Keep at 1 while unreleased; rebuild development tables when the layout changes.
     */
    public const VERSION = 1;

    /**
     * Option key for stored schema version.
     */
    private const VERSION_OPTION = 'helm_schema_version';

    /**
     * Create or update all database tables.
     *
     * @return bool|WP_Error True on success, \WP_Error on failure.
     */
    public static function createTables(): bool|WP_Error
    {
        global $wpdb;

        $charsetCollate = $wpdb->get_charset_collate();
        $prefix = $wpdb->prefix;

        // Build all CREATE TABLE statements
        $sql = self::getDiscoveriesTableSql($prefix, $charsetCollate)
             . self::getNavNodesTableSql($prefix, $charsetCollate)
             . self::getNavEdgesTableSql($prefix, $charsetCollate)
             . self::getNavRoutesTableSql($prefix, $charsetCollate)
             . self::getCelestialsTableSql($prefix, $charsetCollate)
             . self::getProductsTableSql($prefix, $charsetCollate)
             . self::getInventoryTableSql($prefix, $charsetCollate)
             . self::getShipStateTableSql($prefix, $charsetCollate)
             . self::getShipActionsTableSql($prefix, $charsetCollate)
             . self::getBroadcastEventsTableSql($prefix, $charsetCollate)
             . self::getUserNodeTableSql($prefix, $charsetCollate)
             . self::getUserEdgeTableSql($prefix, $charsetCollate)
             . self::getExplorationTablesSql($prefix, $charsetCollate);

        // Run dbDelta with error handling
        $wpError = self::dbDeltaWithErrorHandling($sql);

        // Verify all tables exist
        foreach (self::TABLES as $table) {
            $fullTableName = $prefix . $table;
            $exists = $wpdb->get_var(
                $wpdb->prepare('SHOW TABLES LIKE %s', $fullTableName)
            );

            if ($exists !== $fullTableName) {
                $wpError->add(
                    'missing_table',
                    sprintf('The %s table was not created.', $table)
                );
            }
        }

        if ($wpError->has_errors()) {
            return $wpError;
        }

        // Store schema version
        update_option(self::VERSION_OPTION, self::VERSION);

        return true;
    }

    /**
     * Drop all database tables.
     *
     * Use with caution - this destroys data.
     */
    public static function dropTables(): void
    {
        global $wpdb;

        // Drop in reverse order to handle foreign key constraints
        $tables = array_reverse(self::TABLES);

        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
        }

        delete_option(self::VERSION_OPTION);
    }

    /**
     * Check if all tables exist.
     */
    public static function tablesExist(): bool
    {
        global $wpdb;

        foreach (self::TABLES as $table) {
            $fullTableName = $wpdb->prefix . $table;
            $exists = $wpdb->get_var(
                $wpdb->prepare('SHOW TABLES LIKE %s', $fullTableName)
            );

            if ($exists !== $fullTableName) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the current stored schema version.
     */
    public static function getStoredVersion(): int
    {
        return (int) get_option(self::VERSION_OPTION, 0);
    }

    /**
     * Check if schema needs upgrade.
     */
    public static function needsUpgrade(): bool
    {
        return self::getStoredVersion() < self::VERSION;
    }

    /**
     * Get full table name with prefix.
     */
    public static function table(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    /**
     * Run dbDelta with error handling.
     *
     * Based on iThemes Security Pro's pattern.
     */
    private static function dbDeltaWithErrorHandling(string $sql): WP_Error
    {
        global $wpdb, $EZSQL_ERROR;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $errorCount = is_array($EZSQL_ERROR) ? count($EZSQL_ERROR) : 0;
        $showedErrors = $wpdb->show_errors(false);

        dbDelta($sql);

        if ($showedErrors) {
            $wpdb->show_errors();
        }

        $wpError = new WP_Error();

        if (is_array($EZSQL_ERROR)) {
            for ($i = $errorCount, $max = count($EZSQL_ERROR); $i < $max; $i++) {
                $error = $EZSQL_ERROR[$i];

                // Filter out DESCRIBE queries (used by dbDelta to check schema)
                if (
                    ($error['error_str'] ?? '') === ''
                    || ($error['query'] ?? '') === ''
                    || str_starts_with($error['query'], 'DESCRIBE ')
                ) {
                    continue;
                }

                $wpError->add('db_delta_error', $error['error_str']);
            }
        }

        return $wpError;
    }

    /**
     * Discoveries table SQL.
     */
    private static function getDiscoveriesTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_discoveries (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    star_id varchar(64) NOT NULL,
    ship_id varchar(64) NOT NULL,
    contents_hash varchar(64) NOT NULL,
    is_first tinyint(1) NOT NULL DEFAULT 0,
    discovered_at int(10) unsigned NOT NULL,
    PRIMARY KEY  (id),
    KEY star_id (star_id),
    KEY ship_id (ship_id),
    KEY is_first (is_first)
) {$charsetCollate};
";
    }

    /**
     * Navigation nodes table SQL.
     */
    private static function getNavNodesTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_nav_nodes (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    type tinyint unsigned NOT NULL DEFAULT 2,
    visibility tinyint unsigned NOT NULL DEFAULT 0,
    x double NOT NULL,
    y double NOT NULL,
    z double NOT NULL,
    hash varchar(64) DEFAULT NULL,
    algorithm_version smallint(5) unsigned NOT NULL DEFAULT 1,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    UNIQUE KEY hash (hash),
    KEY type (type),
    KEY coords (x,y,z)
) {$charsetCollate};
";
    }

    /**
     * Navigation edges table SQL.
     */
    private static function getNavEdgesTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_nav_edges (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    node_a_id bigint(20) unsigned NOT NULL,
    node_b_id bigint(20) unsigned NOT NULL,
    distance double NOT NULL,
    discovered_by_ship_id varchar(50) DEFAULT NULL,
    traversal_count int(10) unsigned NOT NULL DEFAULT 0,
    algorithm_version smallint(5) unsigned NOT NULL DEFAULT 1,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    UNIQUE KEY node_pair (node_a_id,node_b_id),
    KEY node_a_id (node_a_id),
    KEY node_b_id (node_b_id),
    KEY traversal_count (traversal_count)
) {$charsetCollate};
";
    }

    /**
     * Navigation routes table SQL.
     */
    private static function getNavRoutesTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_nav_routes (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(255) DEFAULT NULL,
    start_node_id bigint(20) unsigned NOT NULL,
    end_node_id bigint(20) unsigned NOT NULL,
    path longtext NOT NULL,
    total_distance double NOT NULL,
    jump_count smallint(5) unsigned NOT NULL,
    discovered_by_ship_id varchar(50) NOT NULL,
    traversal_count int(10) unsigned NOT NULL DEFAULT 1,
    visibility varchar(20) NOT NULL DEFAULT 'private',
    algorithm_version smallint(5) unsigned NOT NULL DEFAULT 1,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    KEY start_end (start_node_id,end_node_id),
    KEY visibility (visibility),
    KEY discovered_by_ship_id (discovered_by_ship_id)
) {$charsetCollate};
";
    }

    /**
     * Celestials pivot table SQL.
     *
     * Links navigation nodes to content (stars, stations, anomalies).
     * Polymorphic: content_type determines which CPT table to join.
     */
    private static function getCelestialsTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_celestials (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    node_id bigint(20) unsigned NOT NULL,
    content_type varchar(32) NOT NULL,
    content_id bigint(20) unsigned NOT NULL,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    UNIQUE KEY node_content (node_id,content_type,content_id),
    KEY node_id (node_id),
    KEY content_lookup (content_type,content_id)
) {$charsetCollate};
";
    }

    /**
     * Products table SQL.
     *
     * Catalog of component definitions, seeded from JSON.
     * Versioned so balance changes create new rows while old components keep their reference.
     */
    private static function getProductsTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_products (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    slug varchar(64) NOT NULL,
    type varchar(32) NOT NULL,
    label varchar(128) NOT NULL,
    version smallint(5) unsigned NOT NULL DEFAULT 1,
    hp int(10) unsigned DEFAULT NULL,
    footprint smallint(5) unsigned NOT NULL DEFAULT 0,
    rate float DEFAULT NULL,
    `range` float DEFAULT NULL,
    capacity float DEFAULT NULL,
    chance float DEFAULT NULL,
    mult_a float DEFAULT NULL,
    mult_b float DEFAULT NULL,
    mult_c float DEFAULT NULL,
    mult_d float DEFAULT NULL,
    mult_e float DEFAULT NULL,
    mult_f float DEFAULT NULL,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    UNIQUE KEY slug_version (slug,version),
    KEY type (type)
) {$charsetCollate};
";
    }

    /**
     * Inventory table SQL.
     *
     * Tracks all items owned by users - both fitted and stored.
     * - slot IS NULL = loose item (cargo/storage)
     * - slot = 'core' etc = fitted in that slot
     *
     * Lifecycle data (life, usage_count) is stored inline for components.
     * Meta stores provenance (created_by, origin, origin_ref, owner_history).
     */
    private static function getInventoryTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_inventory (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    user_id bigint(20) unsigned NOT NULL,
    product_id bigint(20) unsigned NOT NULL,
    location_type tinyint unsigned NOT NULL,
    location_id bigint(20) unsigned DEFAULT NULL,
    slot varchar(20) DEFAULT NULL,
    quantity int unsigned NOT NULL DEFAULT 1,
    life int(10) unsigned DEFAULT NULL,
    usage_count int(10) unsigned NOT NULL DEFAULT 0,
    meta JSON DEFAULT NULL,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    KEY user_id (user_id),
    KEY product_id (product_id),
    KEY location (location_type,location_id),
    UNIQUE KEY fitted_slot (location_type,location_id,slot)
) {$charsetCollate};
";
    }

    /**
     * Ship state table SQL.
     *
     * Operational state that changes constantly: power, location, hull.
     * Cargo is tracked in helm_inventory (location_type=Ship, slot=NULL).
     * Credits are stored on the user, not the ship.
     *
     * Regenerating resources (power, shields) use "full_at" timestamps -
     * current value is calculated from time remaining until full.
     */
    private static function getShipStateTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_ship_state (
    ship_post_id bigint(20) unsigned NOT NULL,
    power_mode smallint(5) unsigned NOT NULL DEFAULT 2,
    power_full_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    power_max float NOT NULL DEFAULT 100.0,
    shields_full_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    shields_max float NOT NULL DEFAULT 100.0,
    hull_integrity float NOT NULL DEFAULT 100.0,
    hull_max float NOT NULL DEFAULT 100.0,
    node_id bigint(20) unsigned DEFAULT NULL,
    current_action_id bigint(20) unsigned DEFAULT NULL,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY  (ship_post_id),
    KEY node_id (node_id),
    KEY current_action_id (current_action_id)
) {$charsetCollate};
";
    }

    /**
     * Ship actions table SQL.
     *
     * Tracks queued, running, and completed ship actions.
     *
     * Status values:
     * - pending: queued, waiting to start
     * - running: currently being processed
     * - fulfilled: completed successfully
     * - partial: completed with partial results
     * - failed: completed with error
     *
     * Queue columns:
     * - deferred_until: when action becomes ready for processing
     * - processing_at: timestamp lock for concurrent workers (NULL = available)
     * - retry_at: earliest technical retry, independent of game time
     * - attempts: consecutive technical failures at this checkpoint
     */
    private static function getShipActionsTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_ship_actions (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    ship_post_id bigint(20) unsigned NOT NULL,
    action_type varchar(32) NOT NULL,
    params JSON DEFAULT NULL,
    status varchar(16) NOT NULL DEFAULT 'pending',
    deferred_until datetime DEFAULT NULL,
    processing_at datetime DEFAULT NULL,
    retry_at datetime DEFAULT NULL,
    attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
    result JSON DEFAULT NULL,
    runtime_state JSON DEFAULT NULL,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    KEY ship_post_id (ship_post_id),
    KEY ship_status (ship_post_id,status),
    KEY idx_ready (status,deferred_until,processing_at)
) {$charsetCollate};
";
    }

    /**
     * Broadcast events table SQL.
     *
     * Durable delivery stream for client-facing broadcasts. The event id is the
     * client cursor. Channels define who may receive the event; authorization is
     * enforced by the transport when polling or subscribing to channels.
     *
     * resource_type/resource_id optionally identify the primary domain resource
     * the event is about, such as a ship, ship_action, station, or navigation
     * discovery. They are for lookup and diagnostics, not delivery authority.
     */
    private static function getBroadcastEventsTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_broadcast_events (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    channel varchar(191) NOT NULL,
    event_type varchar(64) NOT NULL,
    payload JSON NOT NULL,
    resource_type varchar(64) DEFAULT NULL,
    resource_id bigint(20) unsigned DEFAULT NULL,
    created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    KEY channel_id (channel,id),
    KEY event_type_id (event_type,id),
    KEY resource (resource_type,resource_id,id),
    KEY created_at (created_at)
) {$charsetCollate};
";
    }

    private static function getUserNodeTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_user_node (
    user_id bigint(20) unsigned NOT NULL,
    node_id bigint(20) unsigned NOT NULL,
    discovered_at datetime NOT NULL,
    PRIMARY KEY  (user_id,node_id),
    KEY node_id (node_id)
) {$charsetCollate};
";
    }

    /**
     * User edge discoveries table SQL.
     *
     * Per-player record of which edges a WordPress user knows about.
     * Edges themselves are global in helm_nav_edges; this join captures
     * the fog-of-war layer. Populated by the scan resolver whenever a
     * player's ship resolves edges in a scan result.
     *
     * INSERT IGNORE semantics preserve the original discovered_at on
     * re-scans so freshness signals to the client only change when the
     * user genuinely learned something new.
     */
    private static function getUserEdgeTableSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_user_edge (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    user_id bigint(20) unsigned NOT NULL,
    edge_id bigint(20) unsigned NOT NULL,
    discovered_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    UNIQUE KEY user_edge (user_id,edge_id),
    KEY edge_id (edge_id)
) {$charsetCollate};
";
    }
    private static function getExplorationTablesSql(string $prefix, string $charsetCollate): string
    {
        return "
CREATE TABLE {$prefix}helm_drive_observations (
    action_id bigint(20) unsigned NOT NULL,
    leg int unsigned NOT NULL,
    observer_id bigint(20) unsigned NOT NULL,
    user_id bigint(20) unsigned NOT NULL,
    local_node bigint(20) unsigned NOT NULL,
    observed_at datetime NOT NULL,
    PRIMARY KEY  (action_id,leg,observer_id),
    KEY history (user_id,observer_id,observed_at)
) {$charsetCollate};
CREATE TABLE {$prefix}helm_find_sequences (
    node_id bigint(20) unsigned NOT NULL,
    kind varchar(16) NOT NULL,
    last_index bigint(20) unsigned NOT NULL,
    PRIMARY KEY  (node_id,kind)
) {$charsetCollate};
CREATE TABLE {$prefix}helm_system_scan_work (
    user_id bigint(20) unsigned NOT NULL,
    node_id bigint(20) unsigned NOT NULL,
    focus varchar(16) NOT NULL,
    work double NOT NULL DEFAULT 0,
    finds bigint(20) unsigned NOT NULL DEFAULT 0,
    next_work double NOT NULL DEFAULT 0,
    PRIMARY KEY  (user_id,node_id,focus)
) {$charsetCollate};
CREATE TABLE {$prefix}helm_system_knowledge (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    user_id bigint(20) unsigned NOT NULL,
    node_id bigint(20) unsigned NOT NULL,
    discovery_key varchar(96) NOT NULL,
    observation JSON NOT NULL,
    discovered_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_observed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id),
    UNIQUE KEY player_discovery (user_id,node_id,discovery_key),
    KEY player_system (user_id,node_id)
) {$charsetCollate};
CREATE TABLE {$prefix}helm_resource_deposits (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    node_id bigint(20) unsigned NOT NULL,
    discovery_key varchar(96) NOT NULL,
    resource_slug varchar(64) NOT NULL,
    initial_units int unsigned NOT NULL,
    remaining_units int unsigned NOT NULL,
    PRIMARY KEY  (id),
    KEY available_deposits (node_id,remaining_units),
    UNIQUE KEY system_deposit (node_id,discovery_key)
) {$charsetCollate};
CREATE TABLE {$prefix}helm_derelicts (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    node_id bigint(20) unsigned NOT NULL,
    discovery_key varchar(96) NOT NULL,
    ship_post_id bigint(20) unsigned NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'salvageable',
    PRIMARY KEY  (id),
    KEY available_wrecks (node_id,status),
    UNIQUE KEY system_derelict (node_id,discovery_key),
    UNIQUE KEY ship_post_id (ship_post_id)
) {$charsetCollate};
";
    }
}
