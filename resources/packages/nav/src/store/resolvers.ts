import type { Thunk } from '@helm/types';
import type { Action } from './types';
import type { store } from './index';
import { captureNavigationScope, createGraphReadKey } from './utils';
import { readNavigationCache } from '../load-navigation';

export const getSyncResult =
	(): Thunk<Action, typeof store> =>
	async ({ dispatch, select }) => {
		if (select.getSyncStatus() !== 'idle') {
			return;
		}
		const current = captureNavigationScope();
		const dc = await dispatch.initialize();
		const result = await readNavigationCache(dc);
		if (current() && select.getSyncStatus() === 'idle') {
			dispatch({ type: 'CACHE_READ', result, storage: dc.storage });
		}
	};

export const getStarNodes =
	(): Thunk<Action, typeof store> =>
	async ({ dispatch }) => {
		await dispatch.syncNodes(false);
	};

export const hasDirectEdgeBetween =
	(fromNodeId: number, targetNodeId: number): Thunk<Action, typeof store> =>
	async ({ dispatch, resolveSelect }) => {
		await resolveSelect.getStarNodes();
		const current = captureNavigationScope();
		const dc = await dispatch.initialize();
		const hasDirectEdge = await dc.hasDirectEdgeBetween(
			fromNodeId,
			targetNodeId
		);

		if (!current()) {
			return;
		}
		await dispatch.receiveAdjacency(
			fromNodeId,
			targetNodeId,
			hasDirectEdge
		);
	};

export const getUserEdges =
	(): Thunk<Action, typeof store> =>
	async ({ dispatch, resolveSelect }) => {
		await resolveSelect.getStarNodes();
		await dispatch.syncUserEdgeGraph();
	};

export const findKnownPath =
	(fromNodeId: number, targetNodeId: number): Thunk<Action, typeof store> =>
	async ({ dispatch, resolveSelect }) => {
		await resolveSelect.getStarNodes();
		const current = captureNavigationScope();
		const dc = await dispatch.initialize();
		const path = await dc.findKnownPath(fromNodeId, targetNodeId);

		if (!current()) {
			return;
		}
		dispatch({
			type: 'KNOWN_PATH_READ_FINISHED',
			key: createGraphReadKey(fromNodeId, targetNodeId),
			path,
		});
	};
