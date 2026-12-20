<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\lucatume\DI52\ServiceProvider;
use Helm\Stars\Contracts\CatalogRepository;
use Helm\Stars\Contracts\StarSearchRepository;

/**
 * Service provider for Stars components.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->when(StarCatalog::class)
            ->needs('$catalogPath')
            ->give(HELM_PATH . 'data/stars_100ly.json');

        $this->container->singleton(StarSearchRepository::class, WpdbStarSearchRepository::class);
        $this->container->singletonDecorators(CatalogRepository::class, [
            CachedCatalogRepository::class,
            WpdbCatalogRepository::class,
        ]);

        // Export and --check must compare against the database even after an out-of-band import.
        $this->container->when(CatalogExport::class)
            ->needs(CatalogRepository::class)
            ->give(WpdbCatalogRepository::class);

        $this->container->singleton(CatalogInvalidator::class);
        $this->container->singleton(CatalogExport::class);
        $this->container->singleton(PublicMap::class);
        $this->container->singleton(StarCatalog::class);
        $this->container->singleton(StarRepository::class);
        $this->container->singleton(StarBatchGenerator::class);
    }

    public function boot(): void
    {
        $invalidate = $this->container->callback(CatalogInvalidator::class, 'invalidate');
        add_action('helm_star_catalog_changed', $invalidate);
        add_action('helm_stars_generation_complete', $invalidate);

        add_action('wp_after_insert_post', $this->container->callback(CatalogInvalidator::class, 'postChanged'), 10, 4);
        add_action('deleted_post', $this->container->callback(CatalogInvalidator::class, 'postDeleted'), 10, 2);
        $metaChanged = $this->container->callback(CatalogInvalidator::class, 'metaChanged');
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, $metaChanged, 10, 3);
        }

        add_action('wp_enqueue_scripts', [PublicMap::class, 'registerScript'], 5);
        add_filter('rest_helm_star_collection_params', [PublicMap::class, 'collectionParams']);
        add_filter('rest_helm_star_query', [PublicMap::class, 'filterByCatalogId'], 10, 2);

        add_action(
            StarBatchGenerator::HOOK_GENERATE_BATCH,
            $this->container->callback(StarBatchGenerator::class, 'handleBatch'),
            10,
            2
        );
    }
}
