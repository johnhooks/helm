import { useMemo } from 'react';
import { useSelect, useSuspenseSelect } from '@wordpress/data';
import {
	isActive,
	isFailed,
	isFulfilled,
	isJump,
	isScanRoute,
	store as actionsStore,
} from '@helm/actions';
import { store as navStore } from '@helm/nav';
import type { NavNode, UserEdge } from '@helm/types';
import type { Route, RouteOverlay, RouteState } from '../../types';

/**
 * Derives canonical navigation routes and transient overlays.
 *
 * This hook suspends while user edges resolve and must be used inside a
 * Suspense boundary.
 */
export function useNavigationEdges(shipId?: number): RouteState {
	const userEdges = useSuspenseSelect(
		(select) => select(navStore).getUserEdges(),
		[]
	);
	const { draft, edgeNodes, latestAction } = useSelect(
		(select) => ({
			draft: select(actionsStore).getDraft(),
			edgeNodes: select(navStore).getEdgeNodes(),
			latestAction:
				shipId === undefined
					? select(actionsStore).getLatestAction()
					: select(actionsStore).getActions(shipId)[0] ?? null,
		}),
		[shipId]
	);

	return useMemo(() => {
		const routes: Route[] = [];
		const overlays: RouteOverlay[] = [];
		const nodes: NavNode[] = edgeNodes;
		const userEdgesById = new Map<number, UserEdge>();

		for (const edge of userEdges ?? []) {
			const routeId = `known-${edge.id}`;
			userEdgesById.set(edge.id, edge);
			routes.push({
				id: routeId,
				from: edge.node_a_id,
				to: edge.node_b_id,
				type: 'route',
				state: 'idle',
			});
		}
		// Leave unconfirmed stretches open. Only discoveries become lines,
		// including while the graph cache is still catching up.
		if (draft && isScanRoute(draft)) {
			const { source_node_id: from, target_node_id: to } = draft.params;
			overlays.push({
				id: `scan_route-draft-${from}-${to}`,
				from,
				to,
				state: 'planned',
				selected: true,
				type: 'scan',
			});
		} else if (!draft && latestAction && isScanRoute(latestAction)) {
			const { result, params, id } = latestAction;
			let from = params.source_node_id;
			// The ordered discoveries may revisit an edge. The sync list
			// is deduplicated and only serves as a fallback for older results.
			const discoveries = result?.discoveries ?? [];
			const ids = discoveries.length
				? discoveries.map((item) => item.discovered_edge_id)
				: result?.discovered_edge_ids ?? [];
			for (const [index, edgeId] of ids.entries()) {
				const edge = userEdgesById.get(edgeId);
				const item = discoveries[index];
				if (item && item.from_node_id !== from) {
					break;
				}
				let to = item?.discovered_node_id ?? result?.path?.[index + 1];
				if (to === undefined && edge) {
					if (edge.node_a_id === from) {
						to = edge.node_b_id;
					}
					if (edge.node_b_id === from) {
						to = edge.node_a_id;
					}
				}
				if (to === undefined) {
					break;
				}
				overlays.push({
					id: `scan-result-${id}-${edgeId}-${index}`,
					from,
					to,
					state: 'complete',
					selected: true,
					type: 'scan',
					canonicalEdgeId: edgeId,
					canonicalRouteId: `known-${edgeId}`,
				});
				from = to;
			}
			const to = params.target_node_id;
			if (
				from !== to &&
				(isActive(latestAction) ||
					isFailed(latestAction) ||
					latestAction.status === 'partial')
			) {
				const state = isActive(latestAction) ? 'active' : 'failed';
				overlays.push({
					id: `scan_route-${state}-${id}`,
					from,
					to,
					state,
					selected: true,
					type: 'scan',
				});
			}
		}

		const jump =
			!draft && latestAction && isJump(latestAction)
				? latestAction
				: null;
		const plan = draft && isJump(draft) ? draft.params : jump?.params;
		if (plan) {
			let from = plan.from_node_id;
			const count = jump?.result?.phases?.length ?? 0;
			for (const [index, edgeId] of plan.route.entries()) {
				const edge = userEdgesById.get(edgeId);
				if (
					!edge ||
					(edge.node_a_id !== from && edge.node_b_id !== from)
				) {
					break;
				}
				const to =
					edge.node_a_id === from ? edge.node_b_id : edge.node_a_id;
				let state: RouteOverlay['state'] = 'planned';
				if (index < count) {
					state = 'complete';
				} else if (jump && isFailed(jump)) {
					state = 'failed';
				} else if (jump && isActive(jump) && index === count) {
					state = 'active';
				}
				const id = jump
					? `jump-${isFulfilled(jump) ? 'result' : state}-${
							jump.id
					  }-${index}`
					: `jump-draft-${plan.from_node_id}-${plan.target_node_id}-${index}`;
				overlays.push({
					id,
					from,
					to,
					state,
					selected: state !== 'failed' || index === count,
					type: 'jump',
					canonicalEdgeId: edgeId,
					canonicalRouteId: `known-${edgeId}`,
				});
				from = to;
			}
		}
		return { routes, overlays, nodes };
	}, [draft, edgeNodes, latestAction, userEdges]);
}
