<?php

declare(strict_types=1);

namespace Helm\Simulation;

use Helm\Navigation\Contracts\RandomSource;
use Helm\Events\Contracts\Event;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Origin\Origin;
use Helm\Origin\OriginConfig;
use Helm\lucatume\DI52\Container;

/** Build an isolated container without rebinding live repositories or emitting live events. */
final class Environment
{
    public static function create(string $seed): Container
    {
        $container = new Container();
        $container->singleton(Origin::class, Origin::detached(new OriginConfig('simulation', $seed)));
        $container->singleton(EventDispatcher::class, new class implements EventDispatcher {
            public function dispatch(Event $event): void
            {
            }
        });
        $provider = new Provider($container);
        $provider->register();
        $provider->boot();
        $container->singleton(RandomSource::class, new SimulationRandomSource($seed));
        return $container;
    }
}
