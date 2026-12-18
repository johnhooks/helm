import type { Thunk } from '@helm/types';
import type { Action } from './types';
import type { store } from './index';
import { createGraphReadKey } from './utils';
import { readNavigationCache } from '../load-navigation';

export const getSyncResult =
	(): Thunk<Action, typeof store> =>
	async ({ dispatch, select }) => {
		if (select.getSyncStatus() !== 'idle') {
			return;
		}
		const dc = await dispatch.initialize();
		const result = await readNavigationCache(dc);
		if (select.getSyncStatus() === 'idle') {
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
		const dc = await dispatch.initialize();
		const hasDirectEdge = await dc.hasDirectEdgeBetween(
			fromNodeId,
			targetNodeId
		);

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
		const dc = await dispatch.initialize();
		const path = await dc.findKnownPath(fromNodeId, targetNodeId);

		dispatch({
			type: 'KNOWN_PATH_READ_FINISHED',
			key: createGraphReadKey(fromNodeId, targetNodeId),
			path,
		});
	};
