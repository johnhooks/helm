import type { ShipAction } from '../store/types';

/**
 * Only the ordered path of this attempt can confirm its destination.
 */
export function getScanRoute({
	params,
	result,
	status,
}: ShipAction<'scan_route'>) {
	const { source_node_id: origin, target_node_id: target } = params;
	const ordered = result?.path?.length
		? result.path
		: result?.discoveries?.map((step) => step.discovered_node_id) ?? [];
	const path =
		ordered.length && ordered[0] === origin
			? ordered
			: [origin, ...ordered];
	// Edge IDs alone tell us how many legs were found, but not where they end.
	const legs = path.length - 1 || result?.discovered_edge_ids?.length || 0;
	const confirmed =
		status === 'fulfilled' &&
		!result?.progress?.stop_reason &&
		path.length > 1 &&
		path.at(-1) === target;
	return { path, legs, confirmed };
}
