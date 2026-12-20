<?php

declare(strict_types=1);

namespace Helm\Origin;

use Helm\Lib\Clock;
use Helm\Lib\GameClock;
use Helm\lucatume\DI52\ServiceProvider;

/**
 * Service provider for Origin components.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Clock::class);
        $this->container->singleton(GameClock::class);
        $this->container->singleton(Origin::class);
    }

    public function boot(): void
    {
        // Origin uses wp_options, no setup needed
    }
}
