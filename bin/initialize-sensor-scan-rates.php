<?php

/**
 * Initialize the previously unused sensor rate from the development catalog.
 * Run: lando wp eval-file /app/wp-content/plugins/helm/bin/initialize-sensor-scan-rates.php
 * Only fills NULL rates; existing rates, product IDs, and inventory stay intact.
 */

use Helm\Database\Schema;

global $wpdb;

$catalog = json_decode(file_get_contents(HELM_PATH . 'data/products/sensor.json'), true, 512, JSON_THROW_ON_ERROR);
$updated = 0;
foreach ($catalog['items'] as $sensor) {
    $count = $wpdb->query($wpdb->prepare(
        "UPDATE %i SET rate = %f WHERE type = 'sensor' AND slug = %s AND version = %d AND rate IS NULL",
        Schema::table(Schema::TABLE_PRODUCTS),
        $sensor['rate'],
        $sensor['slug'],
        $sensor['version'],
    ));
    if ($count === false) {
        WP_CLI::error('Could not initialize sensor rate: ' . $wpdb->last_error);
    }
    $updated += $count;
}
wp_cache_flush_group('helm_products');
WP_CLI::success(sprintf('Initialized %d sensor scan rates. Existing rates were retained.', $updated));
