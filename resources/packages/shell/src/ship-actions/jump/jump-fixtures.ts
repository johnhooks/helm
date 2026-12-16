import type { ShipAction } from '@helm/actions';

export function runningJump(): ShipAction<'jump'> {
	const now = Date.now();
	const previous = new Date(now - 3 * 3600_000).toISOString();
	return {
		id: 201,
		ship_post_id: 42,
		type: 'jump',
		status: 'running',
		params: { from_node_id: 1, target_node_id: 7, route: [101, 102] },
		created_at: new Date(now - 7 * 3600_000).toISOString(),
		updated_at: previous,
		deferred_until: new Date(now + 3600_000).toISOString(),
		result: {
			phases: [
				{
					core_cost: 3.75,
					core_before: 100,
					remaining_core_life: 96,
					completed_at: previous,
					due_at: previous,
				},
			],
			current_node_id: 2,
			remaining_core_life: 96,
			core_before: 100,
		},
	};
}
