<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\lucatume\DI52\ServiceProvider;

/**
 * Service provider for REST API controllers.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(ExplorationController::class);
        $this->container->singleton(ProductsController::class);
        $this->container->singleton(ShipActionsController::class);
        $this->container->singleton(ShipController::class);
        $this->container->singleton(ShipSystemsController::class);
        $this->container->singleton(NodesController::class);
        $this->container->singleton(EdgesController::class);
        $this->container->singleton(TelemetryController::class);
        $this->container->singleton(BroadcastController::class);
    }

    public function boot(): void
    {
        add_action('rest_api_init', $this->container->callback(ExplorationController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(ProductsController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(ShipActionsController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(ShipController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(ShipSystemsController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(NodesController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(EdgesController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(TelemetryController::class, 'register'));
        add_action('rest_api_init', $this->container->callback(BroadcastController::class, 'register'));
    }
}
