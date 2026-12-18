import { __ } from '@wordpress/i18n';
import { createDatacore } from '@helm/datacore';
import { ErrorCode, HelmError } from '@helm/errors';
import type { Datacore, KnownPathResult } from '@helm/datacore';
import type { Thunk } from '@helm/types';
import type { Action } from './types';
import type { store } from './index';
import { createGraphReadKey } from './utils';
import {
	syncNodes as syncNodesToDatacore,
	syncUserEdgesByIds as syncUserEdgesByIdsInDatacore,
	fetchRouteNodes,
} from '../sync';
import { loadNavigation } from '../load-navigation';

/**
 * Module-level datacore singleton — not stored in Redux state.
 *
 * This is a live Web Worker connection. Actions write to it,
 * selectors never see it.
 */
let datacore: Datacore | null = null;
let initPromise: Promise<Datacore> | null = null;

/**
 * Boot the datacore (idempotent).
 *
 * Returns the Datacore instance for callers that need direct access
 * (e.g. settings page reading meta). Most consumers should use
 * selectors instead.
 */
export const initialize =
	(): Thunk<Action, typeof store, Datacore> => async () => {
		if (datacore) {
			return datacore;
		}

		if (initPromise) {
			return initPromise;
		}

		initPromise = createDatacore({
			workerUrl: window.helm.settings.workerUrl,
			userId: window.helm.settings.userId,
		});

		try {
			datacore = await initPromise;
			return datacore;
		} catch (error) {
			initPromise = null;
			throw error;
		}
	};

/**
 * Reconcile specific discovered user edges after a scan result lands.
 */
export const syncUserEdgesByIds =
	(edgeIds: number[]): Thunk<Action, typeof store> =>
	async ({ dispatch, resolveSelect }) => {
		try {
			await resolveSelect.getStarNodes();
			const dc = await dispatch.initialize();
			const result = await syncUserEdgesByIdsInDatacore(dc, edgeIds);
			if (result.refreshed) {
				await dispatch.syncUserEdgeGraph();
			}
		} catch (error) {
			const helmError =
				error instanceof HelmError
					? error
					: HelmError.safe(
							ErrorCode.CacheSyncFailed,
							__('Failed to sync edge data.', 'helm'),
							error
					  );

			dispatch({ type: 'SYNC_FAILED', error: helmError });
			throw helmError;
		}
	};

/**
 * Positions used by a ship or action never grant route discoveries.
 */
export const ensureRouteNodes =
	(ids: number[]): Thunk<Action, typeof store> =>
	async ({ dispatch, select, resolveSelect }) => {
		await resolveSelect.getUserEdges();
		const missing = [...new Set(ids)].filter((id) => !select.getNode(id));
		if (!missing.length) {
			return;
		}
		const dc = await dispatch.initialize();
		const cached = await dc.getNodes(missing);
		const known = new Set(cached.map((node) => node.id));
		const fetched = await fetchRouteNodes(
			missing.filter((id) => !known.has(id))
		);
		dispatch({
			type: 'RECEIVE_ROUTE_NODES',
			nodes: [...cached, ...fetched],
		});
	};

export const syncUserEdgeGraph =
	(): Thunk<Action, typeof store> =>
	async ({ dispatch }) => {
		const dc = await dispatch.initialize();
		const userEdges = await dc.getUserEdges();
		const nodeIds = [
			...new Set(
				userEdges.flatMap((edge) => [edge.node_a_id, edge.node_b_id])
			),
		];
		const edgeNodes = await dc.getNodes(nodeIds);

		dispatch({
			type: 'USER_EDGE_GRAPH_SYNC_FINISHED',
			userEdges,
			edgeNodes,
		});
	};

/**
 * Cache whether two nav nodes are adjacent in the current user's known graph.
 *
 * @internal
 */
export function receiveAdjacency(
	fromNodeId: number,
	targetNodeId: number,
	adjacent: boolean
): Action {
	return {
		type: 'RECEIVE_ADJACENCY',
		key: createGraphReadKey(fromNodeId, targetNodeId),
		adjacent,
	};
}

/**
 * Cache a known path in the current user's known graph.
 *
 * @internal
 */
export function receiveKnownPath(
	fromNodeId: number,
	targetNodeId: number,
	path: KnownPathResult
): Action {
	return {
		type: 'KNOWN_PATH_READ_FINISHED',
		key: createGraphReadKey(fromNodeId, targetNodeId),
		path,
	};
}

/**
 * Resolve the Bridge catalog or run the explicit settings page refresh.
 */
export const syncNodes =
	(force = true): Thunk<Action, typeof store> =>
	async ({ dispatch }) => {
		dispatch({ type: 'SYNC_START' });

		try {
			const { userId, starCatalog } = window.helm.settings;
			const assertCurrent = () => {
				const settings = window.helm.settings;
				if (
					userId !== settings.userId ||
					starCatalog !== settings.starCatalog
				) {
					throw new HelmError(
						ErrorCode.CacheSyncFailed,
						__('Navigation settings changed during sync.', 'helm')
					);
				}
			};
			const dc = await dispatch.initialize();
			const syncResult = force
				? await syncNodesToDatacore(dc, { assertCurrent })
				: await loadNavigation(dc, starCatalog, assertCurrent);

			const nodes = await dc.getStarMap();
			assertCurrent();

			dispatch({
				type: 'SYNC_FINISHED',
				nodes,
				syncResult,
			});
		} catch (error) {
			const helmError =
				error instanceof HelmError
					? error
					: HelmError.safe(
							ErrorCode.CacheSyncFailed,
							__('Failed to sync navigation data.', 'helm'),
							error
					  );

			dispatch({ type: 'SYNC_FAILED', error: helmError });
			throw helmError;
		}
	};

/**
 * Get the underlying Datacore instance.
 *
 * Initializes if needed. For callers that need direct datacore access
 * (e.g. reading meta values).
 */
export const getDatacore =
	(): Thunk<Action, typeof store, Datacore> =>
	async ({ dispatch }) => {
		return dispatch.initialize();
	};
