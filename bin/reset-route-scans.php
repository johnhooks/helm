<?php

/**
 * One-off development reset before using the sweep runtime/result JSON shape.
 * Run: lando wp eval-file /app/wp-content/plugins/helm/bin/reset-route-scans.php
 * Deletes scan action history and resume memory; keeps discovered routes.
 */

use Helm\Database\Schema;
use Helm\ShipLink\ActionType;

global $wpdb;

$actions = $wpdb->prefix . Schema::TABLE_SHIP_ACTIONS;
$states = $wpdb->prefix . Schema::TABLE_SHIP_STATE;
$wpdb->query('START TRANSACTION');
try {
    $released = $wpdb->query($wpdb->prepare(
        "UPDATE {$states} s INNER JOIN {$actions} a ON s.current_action_id = a.id SET s.current_action_id = NULL WHERE a.action_type = %s",
        ActionType::ScanRoute->value,
    ));
    if ($released === false) {
        throw new RuntimeException('Could not release scanning ships: ' . $wpdb->last_error);
    }
    $deleted = $wpdb->query($wpdb->prepare("DELETE FROM {$actions} WHERE action_type = %s", ActionType::ScanRoute->value));
    if ($deleted === false) {
        throw new RuntimeException('Could not delete scan actions: ' . $wpdb->last_error);
    }
    $wpdb->query('COMMIT');
    wp_cache_flush_group('helm_ship_actions');
    WP_CLI::success(sprintf('Deleted %d route scan actions and released %d ships. Discoveries were retained.', $deleted, $released));
} catch (Throwable $error) {
    $wpdb->query('ROLLBACK');
    WP_CLI::error($error->getMessage());
}
