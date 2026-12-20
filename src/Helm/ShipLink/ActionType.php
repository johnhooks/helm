<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\ShipLink\Contracts\CheckpointHandler;
use Helm\ShipLink\Actions\AcquisitionCancellationHandler;
use Helm\ShipLink\Actions\Mine\Handler as MineHandler;
use Helm\ShipLink\Actions\Salvage\Handler as SalvageHandler;
use Helm\ShipLink\Actions\Mine\Resolver as MineResolver;
use Helm\ShipLink\Actions\Salvage\Resolver as SalvageResolver;
use Helm\ShipLink\Actions\Mine\Validator as MineValidator;
use Helm\ShipLink\Actions\Salvage\Validator as SalvageValidator;
use Helm\ShipLink\Actions\SystemScan\Validator as SystemScanValidator;
use Helm\ShipLink\Actions\SystemScan\Handler as SystemScanHandler;
use Helm\ShipLink\Actions\SystemScan\Resolver as SystemScanResolver;
use Helm\ShipLink\Actions\SystemScan\CancellationHandler as SystemScanCancellationHandler;
use Helm\ShipLink\Actions\Jump\Handler as JumpHandler;
use Helm\ShipLink\Actions\Jump\Resolver as JumpResolver;
use Helm\ShipLink\Actions\Jump\Validator as JumpValidator;
use Helm\ShipLink\Actions\ScanRoute\CancellationHandler as ScanRouteCancellationHandler;
use Helm\ShipLink\Actions\ScanRoute\Handler as ScanRouteHandler;
use Helm\ShipLink\Actions\ScanRoute\Resolver as ScanRouteResolver;
use Helm\ShipLink\Actions\ScanRoute\Validator as ScanRouteValidator;
use Helm\ShipLink\Contracts\ActionValidator;
use Helm\ShipLink\Contracts\ActionHandler;

/**
 * Action types that can be processed by ShipLink.
 */
enum ActionType: string
{
    // Navigation
    case ScanRoute = 'scan_route';
    case Jump = 'jump';

    // Exploration
    case Survey = 'survey';
    case ScanPlanet = 'scan_planet';

    // Resources
    case Mine = 'mine';
    case Salvage = 'salvage';
    case Refine = 'refine';

    // Trade
    case Buy = 'buy';
    case Sell = 'sell';
    case Transfer = 'transfer';

    // Ship
    case Repair = 'repair';
    case Upgrade = 'upgrade';

    /**
     * Check if this action requires time to complete (must be queued).
     */
    public function requiresTime(): bool
    {
        return match ($this) {
            self::ScanRoute,
            self::Jump,
            self::Survey,
            self::ScanPlanet,
            self::Mine,
            self::Salvage,
            self::Refine,
            self::Repair => true,

            self::Buy,
            self::Sell,
            self::Transfer,
            self::Upgrade => false,
        };
    }

    /**
     * Get the validator class for this action type.
     *
     * @return class-string<ActionValidator>|null
     */
    public function getValidatorClass(): ?string
    {
        return match ($this) {
            self::Jump => JumpValidator::class,
            self::ScanRoute => ScanRouteValidator::class,
            self::Survey => SystemScanValidator::class,
            self::Mine => MineValidator::class,
            self::Salvage => SalvageValidator::class,
            default => null,
        };
    }

    /**
     * Get the handler class for this action type.
     *
     * @return class-string<ActionHandler>|null
     */
    public function getHandlerClass(): ?string
    {
        return match ($this) {
            self::Jump => JumpHandler::class,
            self::ScanRoute => ScanRouteHandler::class,
            self::Survey => SystemScanHandler::class,
            self::Mine => MineHandler::class,
            self::Salvage => SalvageHandler::class,
            default => null,
        };
    }

    /**
     * Get the resolver class for this action type.
     *
     * @return class-string<CheckpointHandler>|null
     */
    public function getResolverClass(): ?string
    {
        return match ($this) {
            self::Jump => JumpResolver::class,
            self::ScanRoute => ScanRouteResolver::class,
            self::Survey => SystemScanResolver::class,
            self::Mine => MineResolver::class,
            self::Salvage => SalvageResolver::class,
            default => null,
        };
    }

    /**
     * @return class-string<ActionHandler>|null
     */
    public function getCancellationHandlerClass(): ?string
    {
        return match ($this) {
            self::ScanRoute => ScanRouteCancellationHandler::class,
            self::Survey => SystemScanCancellationHandler::class,
            self::Mine, self::Salvage => AcquisitionCancellationHandler::class,
            default => null,
        };
    }

    /**
     * Check if this action resolves across multiple deferred phases.
     */
    public function isMultiphase(): bool
    {
        return match ($this) {
            self::Jump,
            self::ScanRoute,
            self::Survey,
            self::Mine,
            self::Salvage => true,
            default => false,
        };
    }

    /**
     * Get human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::ScanRoute => __('Route Scan', 'helm'),
            self::Jump => __('Jump', 'helm'),
            self::Survey => __('System Survey', 'helm'),
            self::ScanPlanet => __('Planet Scan', 'helm'),
            self::Mine => __('Mining', 'helm'),
            self::Salvage => __('Salvage', 'helm'),
            self::Refine => __('Refining', 'helm'),
            self::Buy => __('Purchase', 'helm'),
            self::Sell => __('Sale', 'helm'),
            self::Transfer => __('Transfer', 'helm'),
            self::Repair => __('Repair', 'helm'),
            self::Upgrade => __('Upgrade', 'helm'),
        };
    }
}
