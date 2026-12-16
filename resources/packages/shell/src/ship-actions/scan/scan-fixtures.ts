import type { ShipAction } from '@helm/actions';

export function runningScan(): ShipAction<'scan_route'> {
	const now = Date.now();
	const updated = now - 120_000;
	return {
		id: 101,
		ship_post_id: 42,
		type: 'scan_route',
		status: 'running',
		params: { source_node_id: 1, target_node_id: 7 },
		created_at: new Date(updated - 20 * 300_000).toISOString(),
		updated_at: new Date(updated).toISOString(),
		deferred_until: new Date(updated + 300_000).toISOString(),
		result: {
			distance_ly: 11.9,
			path: [1, 2],
			discoveries: [
				{
					from_node_id: 1,
					target_node_id: 7,
					discovered_node_id: 2,
					discovered_edge_id: 101,
				},
			],
			discovered_edge_ids: [101],
			discovered_node_ids: [2],
			progress: {
				cycle_seconds: 300,
				completed_cycles: 20,
				cycle_number: 21,
				discovery_depth: 1,
				accumulated_work: 45,
				required_work: 60,
				work_progress: 0.75,
				sweep_started_at: new Date(updated - 9 * 300_000).toISOString(),
				sweep_seconds: 3600,
				missed_sweeps: 0,
				estimated_peak_seconds: 780,
				discovery_chance: 0.127,
				maximum_discovery_chance: 0.3675,
				next_cycle_cost: { power: 2.5 },
				spent: { power: 50 },
				stop_reason: null,
				stop_message: null,
			},
		},
	};
}

export function firstCycleScan() {
	const now = Date.now();
	return {
		...runningScan(),
		created_at: new Date(now - 120_000).toISOString(),
		updated_at: new Date(now - 120_000).toISOString(),
		result: {
			path: [1],
			discoveries: [],
			discovered_edge_ids: [],
			discovered_node_ids: [],
			progress: {
				cycle_seconds: 420,
				completed_cycles: 0,
				cycle_number: 1,
				discovery_depth: 0,
				accumulated_work: 0,
				required_work: 72,
				work_progress: 0,
				estimated_peak_seconds: 37800,
				discovery_chance: 0.001,
				maximum_discovery_chance: 0.6,
				next_cycle_cost: { power: 1 },
				spent: { power: 0 },
				stop_reason: null,
				stop_message: null,
			},
		},
	} satisfies ShipAction<'scan_route'>;
}

export function stoppedScan(
	action: ShipAction<'scan_route'>
): ShipAction<'scan_route'> {
	const progress =
		action.result?.progress ?? firstCycleScan().result.progress;
	return {
		...action,
		status: action.result?.discoveries?.length ? 'partial' : 'fulfilled',
		updated_at: new Date().toISOString(),
		deferred_until: null,
		result: {
			...action.result,
			progress: {
				...progress,
				cycle_number: progress.completed_cycles,
				estimated_peak_seconds: null,
				discovery_chance: null,
				next_cycle_cost: { power: 0 },
				stop_reason: 'player_stopped',
				stop_message: 'Scan stopped by the player.',
			},
		},
	};
}
