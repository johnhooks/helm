<?php

declare(strict_types=1);

namespace Helm\Logistics;

use Helm\lucatume\DI52\ServiceProvider;

final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(CargoSpace::class);
    }
}
