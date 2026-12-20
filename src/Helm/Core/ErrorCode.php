<?php

declare(strict_types=1);

namespace Helm\Core;

use WP_Error;

/**
 * Centralized error codes for the Helm system.
 *
 * All error codes use dot notation: helm.{domain}.{error}
 * Use the code() method to get the full prefixed string.
 *
 * @see docs/dev/errors.md for documentation
 */
enum ErrorCode: string
{
    case SimulationInvalidConfiguration = 'simulation.invalid_configuration';

    // Ability input errors
    case InputShipIdRequired = 'input.ship_id_required';
    case InputActionIdRequired = 'input.action_id_required';

    // System catalog errors
    case SystemNotFound = 'system.not_found';
    case SystemSurveyConflict = 'system.survey_conflict';
    case SystemExplorationReadFailed = 'system.exploration_read_failed';

    // Action errors
    case ActionNotFound = 'action.not_found';
    case ActionReadFailed = 'action.read_failed';
    case ActionNotReady = 'action.not_ready';
    case ActionClaimFailed = 'action.claim_failed';
    case ActionInProgress = 'action.in_progress';
    case ActionNoHandler = 'action.no_handler';
    case ActionNoResolver = 'action.no_resolver';
    case ActionInsertFailed = 'action.insert_failed';
    case ActionCancellationUnsupported = 'action.cancellation_unsupported';
    case ActionFailed = 'action.failed';
    case ActionCancelled = 'action.cancelled';

    // Navigation errors
    case NavigationInvalidNode = 'navigation.invalid_node';
    case NavigationInvalidTarget = 'navigation.invalid_target';
    case NavigationMissingTarget = 'navigation.missing_target';
    case NavigationNoRoute = 'navigation.no_route';
    case NavigationNodeReadFailed = 'navigation.node_read_failed';
    case NavigationRouteReadFailed = 'navigation.route_read_failed';
    case NavigationEdgeReadFailed = 'navigation.edge_read_failed';
    case NavigationSearchLimit = 'navigation.search_limit';
    case NavigationRouteLost = 'navigation.route_lost';
    case NavigationAlreadyAtTarget = 'navigation.already_at_target';
    case NavigationBeyondRange = 'navigation.beyond_range';
    case NavigationInsufficientFuel = 'navigation.insufficient_fuel';
    case NavigationScanStopped = 'navigation.scan_stopped';
    case NavigationScanHistoryReadFailed = 'navigation.scan_history_read_failed';
    case NavigationScanFailed = 'navigation.scan_failed';

    // Ship errors
    case ShipNotFound = 'ship.not_found';
    case ShipNoPosition = 'ship.no_position';
    case ShipInvalidState = 'ship.invalid_state';
    case ShipInsufficientPower = 'ship.insufficient_power';
    case ShipInsufficientCore = 'ship.insufficient_core';
    case ShipSystemsNotFound = 'ship.systems_not_found';
    case ShipReadFailed = 'ship.read_failed';
    case ShipUpdateFailed = 'ship.update_failed';
    case ShipInvalidPowerMode = 'ship.invalid_power_mode';

    // Loadout errors
    case LoadoutConflict = 'loadout.conflict';
    case LoadoutBusy = 'loadout.busy';
    case LoadoutUnavailable = 'loadout.unavailable';

    // Broadcast errors
    case BroadcastChannelForbidden = 'broadcast.channel_forbidden';
    case BroadcastTooManyChannels = 'broadcast.too_many_channels';
    case ClockUnavailable = 'clock.unavailable';
    case BroadcastUnavailable = 'broadcast.unavailable';

    // Product errors
    case ProductNotFound = 'product.not_found';

    // Star errors
    case StarNotFound = 'star.not_found';
    case StarCatalogNotFound = 'star.catalog_not_found';
    case StarCatalogInvalid = 'star.catalog_invalid';

    // Node errors
    case NodeNotFound = 'node.not_found';

    // Station errors
    case StationNotFound = 'station.not_found';

    // Anomaly errors
    case AnomalyNotFound = 'anomaly.not_found';

    // Origin errors
    case OriginNotInitialized = 'origin.not_initialized';
    case OriginAlreadyInitialized = 'origin.already_initialized';

    /**
     * Get the full error code with helm. prefix.
     */
    public function code(): string
    {
        return 'helm.' . $this->value;
    }

    /**
     * Create a WP_Error with this error code.
     *
     * @param string $message Error message
     * @param mixed $data Optional additional data
     */
    public function error(string $message, mixed $data = null): WP_Error
    {
        return new WP_Error($this->code(), $message, $data);
    }

    /**
     * Get the HTTP status code for this error.
     */
    public function httpStatus(): int
    {
        return match ($this) {
            // Not found
            self::ShipNotFound,
            self::ActionNotFound,
            self::StarNotFound,
            self::StarCatalogNotFound,
            self::NodeNotFound,
            self::SystemNotFound,
            self::StationNotFound,
            self::AnomalyNotFound,
            self::ShipSystemsNotFound,
            self::ProductNotFound => 404,

            // Forbidden
            self::BroadcastChannelForbidden => 403,

            // Conflict
            self::ActionInProgress,
            self::SystemSurveyConflict,
            self::LoadoutConflict,
            self::LoadoutBusy,
            self::LoadoutUnavailable => 409,

            // Service unavailable
            self::ClockUnavailable,
            self::BroadcastUnavailable => 503,

            // Server error
            self::SystemExplorationReadFailed,
            self::NavigationNodeReadFailed,
            self::NavigationRouteReadFailed,
            self::NavigationEdgeReadFailed,
            self::NavigationScanHistoryReadFailed,
            self::StarCatalogInvalid,
            self::ShipReadFailed,
            self::ShipUpdateFailed,
            self::ActionReadFailed,
            self::ActionInsertFailed => 500,

            // Unprocessable (validation)
            self::NavigationInvalidNode,
            self::NavigationInvalidTarget,
            self::NavigationMissingTarget,
            self::NavigationNoRoute,
            self::NavigationAlreadyAtTarget,
            self::NavigationBeyondRange,
            self::NavigationInsufficientFuel,
            self::NavigationScanFailed,
            self::NavigationRouteLost,
            self::ShipNoPosition,
            self::ShipInvalidState,
            self::ShipInsufficientCore,
            self::ShipInvalidPowerMode => 422,

            // Bad request (default)
            default => 400,
        };
    }

    /**
     * Check if a WP_Error has this error code.
     */
    public function matches(WP_Error $error): bool
    {
        return $error->get_error_code() === $this->code();
    }
}
