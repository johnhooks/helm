import type { WpRestErrorResponse } from '@helm/errors';

/**
 * Per-action-type contracts for params and results at each lifecycle stage.
 *
 * Uses declaration merging: extend ActionTypeMap to add new action types.
 */

interface ActionResultError {
	error?: WpRestErrorResponse;
}

type FailedResult<T extends ActionResultError> = Partial<T> & ActionResultError;

// -- Scan Route ---------------------------------------------------------------

interface ScanRouteParams {
	target_node_id: number;
	/**
	 * Draft origin from the selected ship; validated against its position at creation.
	 */
	source_node_id: number;
	intensity?: 'economy' | 'normal' | 'fast';
}

/**
 * Public discoveries accumulate while the scan is active. Private attempts
 * and continuation mechanics stay in server runtime state.
 */
interface ScanRouteActiveResult extends ActionResultError {
	/**
	 * Origin-to-target distance recorded by the server at launch.
	 */
	distance_ly?: number;
	progress?: ScanRouteProgress;
	path?: number[];
	discoveries?: ScanRouteDiscovery[];
	discovered_edge_ids?: number[];
	discovered_node_ids?: number[];
}

interface ScanRouteProgress {
	cycle_seconds: number;
	completed_cycles: number;
	cycle_number: number;
	discovery_depth: number;
	accumulated_work: number;
	required_work: number;
	work_progress: number;
	sweep_started_at?: string;
	sweep_seconds?: number;
	sweep_progress?: number;
	missed_sweeps?: number;
	retune_retention?: number;
	estimated_peak_seconds: number | null;
	discovery_chance: number | null;
	maximum_discovery_chance: number;
	next_cycle_cost: { power: number };
	spent: { power: number };
	stop_reason:
		| 'player_stopped'
		| 'low_discovery_chance'
		| 'resource_exhausted'
		| 'cycle_limit_reached'
		| 'revisited_node'
		| null;
	stop_message: string | null;
}

interface ScanRouteDiscovery {
	from_node_id: number;
	target_node_id: number;
	discovered_node_id: number;
	discovered_edge_id: number;
}

interface ScanRouteFulfilledResult extends ScanRouteActiveResult {
	discovered_edge_ids: number[];
	discovered_node_ids: number[];
	path: number[];
	discoveries: ScanRouteDiscovery[];
}

type ScanRouteFailedResult = FailedResult<ScanRouteActiveResult>;

interface ScanRouteContract {
	params: ScanRouteParams;
	activeResult: ScanRouteActiveResult;
	fulfilledResult: ScanRouteFulfilledResult;
	failedResult: ScanRouteFailedResult;
}

// -- Jump ---------------------------------------------------------------------

interface JumpParams {
	from_node_id: number;
	target_node_id: number;
	route: number[];
}

interface JumpRoutePhase {
	core_cost: number;
	core_before: number;
	remaining_core_life: number;
	completed_at: string;
	due_at?: string;
}

interface JumpActiveResult extends ActionResultError {
	phases?: JumpRoutePhase[];
	current_node_id?: number;
	remaining_core_life?: number;
	core_before?: number;
}

interface JumpFulfilledResult extends JumpActiveResult {
	remaining_core_life: number;
	core_before: number;
}

type JumpFailedResult = FailedResult<JumpActiveResult>;

interface JumpContract {
	params: JumpParams;
	activeResult: JumpActiveResult;
	fulfilledResult: JumpFulfilledResult;
	failedResult: JumpFailedResult;
}

export type SystemScanFocus = 'survey' | 'system';

interface SearchRates {
	sustained?: boolean;
	endurance_seconds?: number;
	resource_rate?: number;
	salvage_rate?: number;
}
interface SearchWork {
	resource_work?: number;
	salvage_work?: number;
}

interface ScanReadings {
	retained_work: number;
	initial_power: number;
	maximum_power: number;
	recharge_per_hour: number;
}

export interface SystemScanQuote extends SearchRates {
	continuous: boolean;
	cycle_seconds: number;
	work_per_hour: number;
	power_per_hour: number;
}

export interface SystemOperationQuote {
	cycle_seconds: number;
	power_cost: number;
	max_quantity?: number;
}

export interface SystemDiscovery {
	key: string;
	kind: 'planet' | 'belt' | 'deposit' | 'wreck';
	label: string;
	details: Record<string, string | number>;
	discovered_at?: string;
	last_observed_at?: string;
	// Elapsed time in this scan, only on action findings.
	elapsed_seconds?: number;
}

interface OperationAccounting extends ActionResultError {
	continuous?: boolean;
	cycle_seconds?: number;
	spent_power?: number;
	completed_cycles?: number;
}

interface SystemScanResult
	extends OperationAccounting,
		SearchRates,
		SearchWork {
	work_per_hour?: number;
	power_per_hour?: number;
	survey_work?: number;
	discoveries?: SystemDiscovery[];
	survey_complete?: boolean;
	survey_discovered?: number;
	survey_total?: number;
	stop_reason?: 'player_stopped' | 'power_depleted' | 'survey_complete';
}

interface RecoveryResult extends OperationAccounting {
	power_cost?: number;
	stop_reason?:
		| 'player_stopped'
		| 'power_depleted'
		| 'cargo_full'
		| 'target_exhausted'
		| 'target_unavailable';
}

interface MineResult extends RecoveryResult {
	resource?: string;
	quantity?: number;
	remaining_units?: number;
	max_quantity?: number;
}

interface SalvageResult extends RecoveryResult {
	wreck_ship_id?: number;
	items?: { inventory_id: number; product_id: number; label: string }[];
	message?: string;
}

interface SystemScanContract {
	params: { node_id: number; focus?: SystemScanFocus };
	activeResult: SystemScanResult;
	fulfilledResult: SystemScanResult;
	failedResult: FailedResult<SystemScanResult>;
}

interface MineContract {
	params: { node_id: number; discovery_key: string; quantity?: number };
	activeResult: MineResult;
	fulfilledResult: MineResult;
	failedResult: FailedResult<MineResult>;
}

interface SalvageContract {
	params: { node_id: number; discovery_key: string };
	activeResult: SalvageResult;
	fulfilledResult: SalvageResult;
	failedResult: FailedResult<SalvageResult>;
}

// -- Map & lookup -------------------------------------------------------------

/**
 * Maps action type strings to their typed contracts.
 *
 * Extend this interface via declaration merging to register new action types.
 */
export interface ActionTypeMap {
	survey: SystemScanContract;
	mine: MineContract;
	salvage: SalvageContract;
	scan_route: ScanRouteContract;
	jump: JumpContract;
}

export interface DefaultActionContract {
	params: Record<string, unknown>;
	activeResult: Record<string, unknown>;
	fulfilledResult: Record<string, unknown>;
	failedResult: Record<string, unknown>;
}

/**
 * Resolves the contract for an action type string.
 * Known types get their full contract; unknown types fall back to DefaultActionContract.
 */
export type ActionContract<T extends string> = T extends keyof ActionTypeMap
	? ActionTypeMap[T]
	: DefaultActionContract;

/**
 * Private system snapshot and authoritative quotes; reading never creates an action.
 */
export interface SystemExploration {
	node_id: number;
	current_node_id: number | null;
	survey_complete: boolean;
	discoveries: SystemDiscovery[];
	scans: Record<
		SystemScanFocus,
		SystemScanQuote & SearchWork & Partial<ScanReadings>
	>;
	operations: Record<'mine' | 'salvage', SystemOperationQuote>;
	systems: { node_id: number; label: string }[];
}

export interface SystemScanPreview
	extends SystemScanQuote,
		SearchWork,
		ScanReadings {
	node_id: number;
	focus: SystemScanFocus;
	survey_complete: boolean;
}
