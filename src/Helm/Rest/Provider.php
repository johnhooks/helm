<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\lucatume\DI52\ServiceProvider;

/**
 * Service provider for REST API controllers.
 */
final class Provider extends ServiceProvider
{
    public const string REST_NAMESPACE = 'helm/v1';

    private const array CONTROLLERS = [
        ExplorationController::class,
        ProductsController::class,
        ShipActionsController::class,
        ShipController::class,
        ShipSystemsController::class,
        NodesController::class,
        CatalogController::class,
        EdgesController::class,
        TelemetryController::class,
        BroadcastController::class,
    ];

    public function register(): void
    {
        $this->container->singleton(ShipPermissions::class);
        foreach (self::CONTROLLERS as $controller) {
            $this->container->singleton($controller);
        }
    }

    public function boot(): void
    {
        add_filter('rest_pre_serve_request', $this->container->callback(CatalogController::class, 'serve'), 10, 3);
        add_filter('rest_post_dispatch', $this->container->callback(TelemetryController::class, 'logDeniedRequest'), 10, 3);

        foreach (self::CONTROLLERS as $controller) {
            add_action('rest_api_init', $this->container->callback($controller, 'register'));
        }
    }
}
