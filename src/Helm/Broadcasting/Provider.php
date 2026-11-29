<?php

declare(strict_types=1);

namespace Helm\Broadcasting;

use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Events\Dispatcher;
use Helm\lucatume\DI52\ServiceProvider;

/**
 * Service provider for broadcast delivery components.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(EventRepository::class, WpdbEventRepository::class);
        $this->container->singleton(Broadcaster::class);
        $this->container->singleton(Heartbeat::class);
        $this->container->singleton(EventStream::class);
        $this->container->singleton(ReverbSettings::class, static fn (): ReverbSettings => ReverbSettings::current());
        $this->container->singleton(ReverbTransport::class, fn (): ReverbTransport => new ReverbTransport(
            $this->container->get(ReverbSettings::class)
        ));
        $this->container->singleton(ReverbPublisher::class);
    }

    public function boot(): void
    {
        add_action('shutdown', $this->container->callback(ReverbPublisher::class, 'flush'), PHP_INT_MAX);
        add_action(Dispatcher::HOOK, $this->container->callback(Broadcaster::class, 'handleEvent'));
        add_filter('heartbeat_received', $this->container->callback(Heartbeat::class, 'handle'), 10, 2);
    }
}
