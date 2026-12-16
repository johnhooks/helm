<?php

declare(strict_types=1);

use Helm\Database\Schema;
use Helm\Products\ProductSeeder;
use Helm\Products\WpdbProductRepository;

if (! is_wp_version_compatible('7.2') || ! is_php_version_compatible('8.5')) {
    throw new RuntimeException('Helm tests require WordPress 7.2 and PHP 8.5 or later.');
}

// The default Ipsum theme registers its design guide in the core site category.
// WordPress test helpers normally remove the core categories before registration.
remove_action('wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1);

// Wpunit suite bootstrap file.
//
// IMPORTANT: Avoid DDL (CREATE TABLE, TRUNCATE, ALTER) here.
// DDL causes implicit commits in MySQL, which can break WPLoader's
// transaction-based test isolation.
//
// Ensure all tables exist (e.g. after environment restart or schema change).
// Schema::createTables() uses dbDelta which is idempotent.
if (Schema::needsUpgrade() || !Schema::tablesExist()) {
    // Drop and recreate tables for major schema changes (dbDelta can't remove columns)
    Schema::dropTables();
    Schema::createTables();
}

// Clean stale data from custom tables left by prior test runs.
// Uses DELETE (DML) instead of TRUNCATE (DDL) to avoid implicit commits.
global $wpdb;
foreach (Schema::TABLES as $table) {
    $wpdb->query("DELETE FROM {$wpdb->prefix}{$table}");
}

// Re-seed products so they're available for all tests.
// Must run after cleanup since DELETE removes seeded rows.
$seeder = new ProductSeeder(
    new WpdbProductRepository()
);
$seeder->seed();
