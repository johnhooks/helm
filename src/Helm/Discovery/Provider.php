<?php

declare(strict_types=1);

namespace Helm\Discovery;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository as SystemDiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\DiscoveryService as SystemDiscoveryService;
use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Discovery\Systems\WpdbDiscoveryRepository;
use Helm\Discovery\Systems\WpdbSystemCatalog;
use Helm\Discovery\Systems\SystemExploration;
use Helm\lucatume\DI52\ServiceProvider;

/**
 * Registers star-visit records and private system discoveries.
 *
 * Table creation is handled by Database\Provider.
 */
final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(SystemExploration::class);
        $this->container->singleton(DiscoveryRepository::class);
        $this->container->singleton(DiscoveryService::class);

        $this->container->singleton(SystemDiscoveryRepository::class, WpdbDiscoveryRepository::class);
        $this->container->singleton(SystemCatalog::class, WpdbSystemCatalog::class);
        $this->container->singleton(CandidateGenerator::class);
        $this->container->singleton(SystemDiscoveryService::class);
    }

    public function boot(): void
    {
        // Table creation is now handled by Database\Provider
    }
}
