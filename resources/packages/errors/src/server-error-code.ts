/**
 * Server-side error codes mirroring the PHP ErrorCode enum.
 *
 * Used to match against errors received from the server via REST responses.
 * These are never used to construct PluginErrors in client code.
 * All codes use dot notation: helm.{domain}.{error}
 */
export enum ServerErrorCode {
	SimulationInvalidConfiguration = 'helm.simulation.invalid_configuration',

	// Ability input errors
	InputShipIdRequired = 'helm.input.ship_id_required',
	InputActionIdRequired = 'helm.input.action_id_required',

	// System catalog errors
	SystemNotFound = 'helm.system.not_found',
	SystemSurveyConflict = 'helm.system.survey_conflict',
	SystemExplorationReadFailed = 'helm.system.exploration_read_failed',

	// Action errors
	ActionNotFound = 'helm.action.not_found',
	ActionReadFailed = 'helm.action.read_failed',
	ActionNotReady = 'helm.action.not_ready',
	ActionClaimFailed = 'helm.action.claim_failed',
	ActionInProgress = 'helm.action.in_progress',
	ActionNoHandler = 'helm.action.no_handler',
	ActionNoResolver = 'helm.action.no_resolver',
	ActionInsertFailed = 'helm.action.insert_failed',
	ActionCancellationUnsupported = 'helm.action.cancellation_unsupported',
	ActionFailed = 'helm.action.failed',
	ActionCancelled = 'helm.action.cancelled',

	// Navigation errors
	NavigationInvalidNode = 'helm.navigation.invalid_node',
	NavigationInvalidTarget = 'helm.navigation.invalid_target',
	NavigationMissingTarget = 'helm.navigation.missing_target',
	NavigationNoRoute = 'helm.navigation.no_route',
	NavigationNodeReadFailed = 'helm.navigation.node_read_failed',
	NavigationRouteReadFailed = 'helm.navigation.route_read_failed',
	NavigationEdgeReadFailed = 'helm.navigation.edge_read_failed',
	NavigationSearchLimit = 'helm.navigation.search_limit',
	NavigationRouteLost = 'helm.navigation.route_lost',
	NavigationAlreadyAtTarget = 'helm.navigation.already_at_target',
	NavigationBeyondRange = 'helm.navigation.beyond_range',
	NavigationInsufficientFuel = 'helm.navigation.insufficient_fuel',
	NavigationScanStopped = 'helm.navigation.scan_stopped',
	NavigationScanHistoryReadFailed = 'helm.navigation.scan_history_read_failed',
	NavigationScanFailed = 'helm.navigation.scan_failed',

	// Ship errors
	ShipNotFound = 'helm.ship.not_found',
	ShipNoPosition = 'helm.ship.no_position',
	ShipInvalidState = 'helm.ship.invalid_state',
	ShipInsufficientPower = 'helm.ship.insufficient_power',
	ShipInsufficientCore = 'helm.ship.insufficient_core',
	ShipSystemsNotFound = 'helm.ship.systems_not_found',
	ClockUnavailable = 'helm.clock.unavailable',
	ShipReadFailed = 'helm.ship.read_failed',
	ShipUpdateFailed = 'helm.ship.update_failed',
	ShipInvalidPowerMode = 'helm.ship.invalid_power_mode',

	// Loadout errors
	LoadoutConflict = 'helm.loadout.conflict',
	LoadoutBusy = 'helm.loadout.busy',
	LoadoutUnavailable = 'helm.loadout.unavailable',

	// Broadcast errors
	BroadcastChannelForbidden = 'helm.broadcast.channel_forbidden',
	BroadcastTooManyChannels = 'helm.broadcast.too_many_channels',
	BroadcastUnavailable = 'helm.broadcast.unavailable',

	// Product errors
	ProductNotFound = 'helm.product.not_found',

	// Star errors
	StarNotFound = 'helm.star.not_found',
	StarCatalogNotFound = 'helm.star.catalog_not_found',
	StarCatalogInvalid = 'helm.star.catalog_invalid',

	// Node errors
	NodeNotFound = 'helm.node.not_found',

	// Station errors
	StationNotFound = 'helm.station.not_found',

	// Anomaly errors
	AnomalyNotFound = 'helm.anomaly.not_found',

	// Origin errors
	OriginNotInitialized = 'helm.origin.not_initialized',
	OriginAlreadyInitialized = 'helm.origin.already_initialized',
}
