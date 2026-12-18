import type { Thunk } from '@helm/types';
import type { Action } from './types';
import type { store } from './index';
import { createGraphReadKey } from './utils';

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
