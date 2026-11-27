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

// -- Map & lookup -------------------------------------------------------------

/**
 * Maps action type strings to their typed contracts.
 *
 * Extend this interface via declaration merging to register new action types.
 */
export interface ActionTypeMap {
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
