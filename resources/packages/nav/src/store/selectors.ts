import { createSelector } from '@wordpress/data';
import { assert, ErrorCode } from '@helm/errors';
import type { HelmError } from '@helm/errors';
import type { KnownPathResult } from '@helm/datacore';
import type { NavNode, StarNode, UserEdge } from '@helm/types';
import type { State, SyncResult } from './types';
import { createGraphReadKey, getNodeName } from './utils';

export const getStarNodes = createSelector(
	(state: State): StarNode[] => Object.values(state.stars.byId),
	(state: State) => [state.stars.byId]
);

export const getNode = (
	state: State,
	nodeId: number
): StarNode | NavNode | undefined =>
	state.stars.byId[nodeId] ?? state.graph.edgeNodes[nodeId];

/**
 * Select a nav node by ID.
 *
 * @throws {HelmError} ErrorCode.NavNodeNotFound when the node is missing.
 */
export const expectNode = (
	state: State,
	nodeId: number
): StarNode | NavNode => {
	const node = getNode(state, nodeId);
	assert(node, ErrorCode.NavNodeNotFound, `Nav node not found: ${nodeId}`);
	return node;
};

export const getCacheStorage = (state: State) => state.storage;

export const getSyncStatus = (state: State): State['stars']['syncStatus'] =>
	state.stars.syncStatus;

export const getSyncResult = (state: State): SyncResult | null =>
	state.stars.syncResult;

export const getError = (state: State): HelmError | null => state.stars.error;

export const getUserEdges = (state: State): UserEdge[] | undefined =>
	state.graph.userEdges ?? undefined;

export const getEdgeNodes = createSelector(
	(state: State): NavNode[] => Object.values(state.graph.edgeNodes),
	(state: State) => [state.graph.edgeNodes]
);

export const hasDirectEdgeBetween = (
	state: State,
	fromNodeId: number,
	targetNodeId: number
): boolean | undefined =>
	state.graph.adjacency[createGraphReadKey(fromNodeId, targetNodeId)];

export const findKnownPath = (
	state: State,
	fromNodeId: number,
	targetNodeId: number
): KnownPathResult | undefined =>
	state.graph.paths[createGraphReadKey(fromNodeId, targetNodeId)];

export const getKnownPathNodeNames = createSelector(
	(state: State, fromNodeId: number, targetNodeId: number): string[] => {
		const path = findKnownPath(state, fromNodeId, targetNodeId);

		return (path?.nodeIds ?? [])
			.map((nodeId) => getNode(state, nodeId))
			.map((node) => (node ? getNodeName(node) : null))
			.filter((name): name is string => name !== null);
	},
	(state: State, fromNodeId: number, targetNodeId: number) => {
		const path = findKnownPath(state, fromNodeId, targetNodeId);

		return [
			path,
			...(path?.nodeIds ?? []).map((nodeId) => getNode(state, nodeId)),
		];
	}
);
