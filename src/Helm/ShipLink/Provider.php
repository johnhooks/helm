<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\ShipLink\Actions\Jump\Resolver as JumpResolver;
use Helm\ShipLink\Actions\Jump\DriveWatch;
use Helm\ShipLink\Contracts\LoadoutFactory;
use Helm\Lib\MethodInvoker;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\lucatume\DI52\ServiceProvider;

/**
 * Service provider for ShipLink components.
 *
 * Registers the ShipLink architecture: factory, resolver, repositories.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(ShipStateRepository::class, WpdbShipStateRepository::class);
        $this->container->singleton(ActionRepository::class, WpdbActionRepository::class);
        $this->container->singleton(LoadoutFactory::class, WpdbLoadoutFactory::class);
        $this->container->singleton(ShipAccess::class);
        $this->container->singleton(ActionHistory::class);
        $this->container->singleton(ShipFactory::class);
        $this->container->singleton(MethodInvoker::class);
        $this->container->singleton(ActionFactory::class);
        $this->container->singleton(JumpResolver::class, function (): JumpResolver {
            return new JumpResolver($this->container->get(DriveWatch::class));
        });
        $this->container->singleton(ActionResolver::class);
        $this->container->singleton(ActionProcessor::class);
    }

    public function boot(): void
    {
        add_action(ActionProcessor::HOOK, $this->container->callback(ActionProcessor::class, 'processReady'));

        // Deferred to `init` because Action Scheduler registers its API
        // functions (as_has_scheduled_action, etc.) on that hook.
        if (is_admin() || (defined('WP_CLI') && WP_CLI)) {
            add_action('init', $this->container->callback(ActionProcessor::class, 'ensureScheduled'));
        }
    }
}
