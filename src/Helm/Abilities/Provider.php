<?php

declare(strict_types=1);

namespace Helm\Abilities;

use Helm\Abilities\Player\CancelAction;
use Helm\Abilities\Player\PreviewJump;
use Helm\Abilities\Player\ListObservations;
use Helm\Abilities\Player\SearchStars;
use Helm\Abilities\Player\ListKnownNodes;
use Helm\Abilities\Player\SwapComponent;
use Helm\Abilities\Player\InspectLoadout;
use Helm\Abilities\Player\InspectCargo;
use Helm\Abilities\Player\PreviewRouteScan;
use Helm\Abilities\Player\ConfigureShip;
use Helm\Abilities\Player\ExploreSystem;
use Helm\Abilities\Player\GetAction;
use Helm\Abilities\Player\InspectShip;
use Helm\Abilities\Player\Jump;
use Helm\Abilities\Player\ListKnownEdges;
use Helm\Abilities\Player\ListActions;
use Helm\Abilities\Player\ListScanTargets;
use Helm\Abilities\Player\ListShips;
use Helm\Abilities\Player\PlanRoute;
use Helm\Abilities\Player\ScanRoute;
use Helm\Abilities\System\GetProduct;
use Helm\Abilities\Simulation\SimulateScan;
use Helm\Abilities\System\InspectSystem;
use Helm\Abilities\System\ListProducts;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\lucatume\DI52\ServiceProvider;

/**
 * Register player operations with the WordPress Abilities API.
 */
final class Provider extends ServiceProvider
{
    private const ABILITIES = [
        ExploreSystem::class,
        ListShips::class,
        InspectShip::class,
        ListScanTargets::class,
        ListKnownEdges::class,
        PlanRoute::class,
        SimulateScan::class,
        ScanRoute::class,
        Jump::class,
        GetAction::class,
        ListActions::class,
        CancelAction::class,
        PreviewJump::class,
        ListObservations::class,
        SearchStars::class,
        ListKnownNodes::class,
        SwapComponent::class,
        InspectLoadout::class,
        InspectCargo::class,
        PreviewRouteScan::class,
        ConfigureShip::class,
        InspectSystem::class,
        ListProducts::class,
        GetProduct::class,
    ];

    public function register(): void
    {
        $this->container->singleton(PlayerPermissions::class);
        foreach (self::ABILITIES as $ability) {
            $this->container->singleton($ability);
        }
    }

    public function boot(): void
    {
        if (defined('HELM_MCP_ENABLED') && HELM_MCP_ENABLED && wp_get_environment_type() === 'local') {
            add_action('mcp_adapter_init', [new McpServer(), 'register']);
            add_filter('mcp_adapter_tool_call_result', [new McpServer(), 'formatError'], 10, 3);
        }

        add_action('wp_abilities_api_categories_init', [$this, 'registerCategory']);
        foreach (self::ABILITIES as $ability) {
            add_action('wp_abilities_api_init', $this->container->callback($ability, 'register'));
        }
    }

    public function registerCategory(): void
    {
        wp_register_ability_category('helm', [
            'label' => __('Helm', 'helm'),
            'description' => __('Operate your ships and explore known space.', 'helm'),
        ]);
    }
}
