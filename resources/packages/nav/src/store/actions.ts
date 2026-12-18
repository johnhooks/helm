import { __ } from '@wordpress/i18n';
import { createDatacore } from '@helm/datacore';
import { ErrorCode, HelmError } from '@helm/errors';
import type { Datacore, KnownPathResult } from '@helm/datacore';
import { log } from '@helm/logger';
import type { Thunk, ThunkArgs } from '@helm/types';
import type { Action } from './types';
import type { store } from './index';
import { captureNavigationScope, createGraphReadKey } from './utils';
import {
	syncUserEdgesByIds as syncUserEdgesByIdsInDatacore,
	fetchRouteNodes,
} from '../sync';
import { loadNavigation, readNavigationCache } from '../load-navigation';

type Context = ThunkArgs<Action, typeof store>;

async function readGraph(
	dc: Pick<Datacore, 'getUserEdges' | 'getNodes' | 'getPrivateNodes'>
) {
	const [userEdges, discoveries] = await Promise.all([
		dc.getUserEdges(),
		dc.getPrivateNodes(),
	]);
	// A waypoint can be known before any route reaches it.
	const ids = new Set(
		userEdges.flatMap((edge) => [edge.node_a_id, edge.node_b_id])
	);
	for (const node of discoveries) {
		ids.delete(node.id);
	}
	const endpoints = await dc.getNodes([...ids]);
	return { userEdges, edgeNodes: [...endpoints, ...discoveries] };
}

function navigationGuard(current: () => boolean) {
	const { starCatalog } = window.helm.settings;
	return () => {
		if (!current() || starCatalog !== window.helm.settings.starCatalog) {
			throw new HelmError(
				ErrorCode.CacheSyncFailed,
				__('Navigation settings changed during sync.', 'helm')
			);
		}
	};
}

// Keep the connection outside Redux. Each page owns its subscription.
let connection: Promise<Datacore> | undefined;
let identity: string | undefined;

async function openCache({ dispatch, select }: Context) {
	const { userId, datacoreNamespace, diagnostics } = window.helm.settings;
	const current = captureNavigationScope();
	const dc = await createDatacore({ userId, namespace: datacoreNamespace });
	dc.observe(
		async (reader) => {
			const result = await readNavigationCache(reader);
			if (!result || diagnostics || !select.getSyncResult()) {
				return { result };
			}
			const changed =
				!result.digest ||
				select.getSyncResult()?.digest !== result.digest;
			const nodes = changed ? await reader.getStarMap() : undefined;
			return { result, nodes, graph: await readGraph(reader) };
		},
		({ result, nodes, graph }) => {
			// A committed snapshot is valid even while a refresh is pending.
			// CACHE_READ and NAVIGATION_CHANGED preserve the refresh status.
			if (!current()) {
				return;
			}
			if (diagnostics) {
				dispatch({ type: 'CACHE_READ', result, storage: dc.storage });
			} else if (graph && result) {
				dispatch({
					type: 'NAVIGATION_CHANGED',
					result,
					nodes,
					...graph,
				});
				invalidatePaths(dispatch);
			}
		},
		(cause) => {
			if (!current()) {
				return;
			}
			const error = HelmError.safe(
				ErrorCode.CacheSyncFailed,
				__(
					'Navigation storage is unavailable. Reload Helm to reconnect.',
					'helm'
				),
				cause
			);
			log.error('nav.observation_failed', { error });
			dispatch({ type: 'SYNC_FAILED', error });
		}
	);
	return dc;
}

function invalidatePaths(dispatch: Context['dispatch']) {
	dispatch.invalidateResolutionForStoreSelector('findKnownPath');
	dispatch.invalidateResolutionForStoreSelector('hasDirectEdgeBetween');
}

export const initialize =
	(): Thunk<Action, typeof store, Datacore> => async (context) => {
		const { userId, datacoreNamespace } = window.helm.settings;
		const key = JSON.stringify([datacoreNamespace, userId]);
		if (identity !== key) {
			if (connection) {
				void connection.then(
					(dc) => dc.close(),
					() => {}
				);
				context.dispatch({ type: 'CACHE_RESET' });
				context.dispatch.invalidateResolutionForStore();
			}
			identity = key;
			connection = undefined;
		}
		connection ??= openCache(context).catch((error) => {
			if (identity === key) {
				connection = undefined;
			}
			throw error;
		});
		return connection;
	};

/**
 * Reconcile specific discovered user edges after a scan result lands.
 */
export const syncUserEdgesByIds =
	(edgeIds: number[]): Thunk<Action, typeof store> =>
	async ({ dispatch, resolveSelect }) => {
		const current = captureNavigationScope();
		try {
			const assertCurrent = navigationGuard(current);
			await resolveSelect.getStarNodes();
			const dc = await dispatch.initialize();
			// The commit observer refreshes the writer and its peers.
			await syncUserEdgesByIdsInDatacore(dc, edgeIds, assertCurrent);
			assertCurrent();
		} catch (error) {
			const helmError =
				error instanceof HelmError
					? error
					: HelmError.safe(
							ErrorCode.CacheSyncFailed,
							__('Failed to sync edge data.', 'helm'),
							error
					  );

			if (current()) {
				dispatch({ type: 'SYNC_FAILED', error: helmError });
			}
			throw helmError;
		}
	};

/**
 * Positions used by a ship or action never grant route discoveries.
 */
export const ensureRouteNodes =
	(ids: number[]): Thunk<Action, typeof store> =>
	async ({ dispatch, select, resolveSelect }) => {
		const current = captureNavigationScope();
		await resolveSelect.getUserEdges();
		const missing = [...new Set(ids)].filter((id) => !select.getNode(id));
		if (!current() || !missing.length) {
			return;
		}
		const dc = await dispatch.initialize();
		const cached = await dc.getNodes(missing);
		const known = new Set(cached.map((node) => node.id));
		const fetched = await fetchRouteNodes(
			missing.filter((id) => !known.has(id))
		);
		if (!current()) {
			return;
		}
		dispatch({
			type: 'RECEIVE_ROUTE_NODES',
			nodes: [...cached, ...fetched],
		});
	};

export const syncUserEdgeGraph =
	(): Thunk<Action, typeof store> =>
	async ({ dispatch }) => {
		const current = captureNavigationScope();
		const dc = await dispatch.initialize();
		const graph = await readGraph(dc);
		if (current()) {
			dispatch({ type: 'USER_EDGE_GRAPH_SYNC_FINISHED', ...graph });
		}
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
		const current = captureNavigationScope();
		dispatch({ type: 'SYNC_START' });

		try {
			const { starCatalog } = window.helm.settings;
			const assertCurrent = navigationGuard(current);
			const dc = await dispatch.initialize();
			const syncResult = await loadNavigation(dc, starCatalog, {
				force,
				assertCurrent,
			});

			const nodes = window.helm.settings.diagnostics
				? []
				: await dc.getStarMap();
			assertCurrent();

			dispatch({
				type: 'SYNC_FINISHED',
				nodes,
				syncResult,
			});
			invalidatePaths(dispatch);
			dispatch.invalidateResolutionForStoreSelector('getUserEdges');
		} catch (error) {
			const helmError =
				error instanceof HelmError
					? error
					: HelmError.safe(
							ErrorCode.CacheSyncFailed,
							__('Failed to sync navigation data.', 'helm'),
							error
					  );

			if (current()) {
				dispatch({ type: 'SYNC_FAILED', error: helmError });
			}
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
