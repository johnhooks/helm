<?php

declare(strict_types=1);

namespace Helm\Database;

use Helm\Database\Contracts\Transactions;
use Helm\lucatume\DI52\ServiceProvider;
use Helm\PostTypes\TaxonomySeeder;
use Helm\Products\ProductSeeder;
use Helm\StellarWP\Models\Config as ModelsConfig;
use WP_Error;

/**
 * Database service provider.
 *
 * Handles database table creation on plugin activation.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Schema::class);
        $this->container->singleton(Transactions::class, WpdbTransactions::class);

        // Configure StellarWP Models library
        ModelsConfig::setHookPrefix('helm');
    }

    public function boot(): void
    {
        add_action('admin_init', [$this, 'maybeUpgradeSchema']);
    }

    /**
     * Check if schema needs upgrade and run it.
     */
    public function maybeUpgradeSchema(): void
    {
        if (Schema::needsUpgrade()) {
            $this->install();
        }
    }

    public function install(): bool|WP_Error
    {
        $result = Schema::createTables();
        if (is_wp_error($result)) {
            return $result;
        }

        $this->container->get(ProductSeeder::class)->seed();
        $this->container->get(TaxonomySeeder::class)->seed();

        return true;
    }
}
