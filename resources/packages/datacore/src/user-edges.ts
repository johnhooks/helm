import type { UserEdge } from '@helm/types';
import { type Database, request } from './db';
import type { KnownPathResult } from './types';

type PilotEdge = UserEdge & { userId: number };

function ordered(rows: PilotEdge[]): UserEdge[] {
	return rows
		.sort((a, b) => {
			if (a.discovered_at === b.discovered_at) {
				return a.id - b.id;
			}
			return a.discovered_at < b.discovered_at ? -1 : 1;
		})
		.map(({ id, node_a_id, node_b_id, distance, discovered_at }) => ({
			id,
			node_a_id,
			node_b_id,
			distance,
			discovered_at,
		}));
}

export function createUserEdgesRepository(db: Database, userId: number) {
	async function atNode(tx: IDBTransaction, nodeId: number) {
		const edges = tx.objectStore('edges');
		const key = [userId, nodeId];
		const [a, b]: [PilotEdge[], PilotEdge[]] = await Promise.all([
			request(edges.index('node_a_id').getAll(key)),
			request(edges.index('node_b_id').getAll(key)),
		]);
		return ordered([
			...a,
			...b.filter((edge) => edge.node_a_id !== nodeId),
		]);
	}
	function getUserEdgesAtNode(nodeId: number) {
		return db.read((tx) => atNode(tx, nodeId));
	}
	function insertUserEdges(rows: UserEdge[]) {
		return db.write(async (tx) => {
			const edges = tx.objectStore('edges');
			await Promise.all(
				rows.map((edge) => request(edges.put({ ...edge, userId })))
			);
		});
	}
	return {
		insertUserEdge: (edge: UserEdge) => insertUserEdges([edge]),
		insertUserEdges,
		clearUserEdges() {
			return db.write(async (tx) => {
				const edges = tx.objectStore('edges');
				const keys = await request(
					edges.index('userId').getAllKeys(userId)
				);
				await Promise.all(
					keys.map((key) => request(edges.delete(key)))
				);
			});
		},
		countUserEdges() {
			return db.read((tx) =>
				request(tx.objectStore('edges').index('userId').count(userId))
			);
		},
		getUserEdges() {
			return db.read(async (tx) =>
				ordered(
					await request(
						tx.objectStore('edges').index('userId').getAll(userId)
					)
				)
			);
		},
		getUserEdgesAtNode,
		async hasUserEdgesAtNode(nodeId: number) {
			return (await getUserEdgesAtNode(nodeId)).length > 0;
		},
		async getConnectedNodeIds(nodeId: number) {
			const rows = await getUserEdgesAtNode(nodeId);
			const ids = new Set(
				rows.map((edge) =>
					edge.node_a_id === nodeId ? edge.node_b_id : edge.node_a_id
				)
			);
			return [...ids].sort((a, b) => a - b);
		},
		async hasDirectEdgeBetween(from: number, to: number) {
			return (await getUserEdgesAtNode(from)).some((edge) =>
				edge.node_a_id === from
					? edge.node_b_id === to
					: edge.node_a_id === to
			);
		},
		findKnownPath(from: number, to: number) {
			return db.read((tx) =>
				findShortestPath(from, to, (id) => atNode(tx, id))
			);
		},
	};
}

type Neighbor = {
	nodeId: number;
	edgeId: number;
	distance: number;
};

type PreviousStep = {
	nodeId: number;
	edgeId: number;
};

async function findShortestPath(
	fromNodeId: number,
	targetNodeId: number,
	loadEdgesAtNode: (nodeId: number) => Promise<UserEdge[]>
): Promise<KnownPathResult> {
	const adjacency = new Map<number, Neighbor[]>();
	const distances = new Map<number, number>([[fromNodeId, 0]]);
	const previous = new Map<number, PreviousStep>();
	const visited = new Set<number>();
	const loadedNodes = new Set<number>();
	const queue = new Set<number>([fromNodeId]);

	while (queue.size > 0) {
		const currentNodeId = closestQueuedNode(queue, distances);
		if (currentNodeId === null) {
			break;
		}

		queue.delete(currentNodeId);
		if (visited.has(currentNodeId)) {
			continue;
		}

		if (currentNodeId === targetNodeId) {
			break;
		}

		visited.add(currentNodeId);
		const currentDistance = distances.get(currentNodeId) ?? Infinity;
		const neighbors = await getNeighbors(
			adjacency,
			loadedNodes,
			currentNodeId,
			loadEdgesAtNode
		);

		for (const neighbor of neighbors) {
			if (visited.has(neighbor.nodeId)) {
				continue;
			}

			const nextDistance = currentDistance + neighbor.distance;
			if (nextDistance < (distances.get(neighbor.nodeId) ?? Infinity)) {
				distances.set(neighbor.nodeId, nextDistance);
				previous.set(neighbor.nodeId, {
					nodeId: currentNodeId,
					edgeId: neighbor.edgeId,
				});
				queue.add(neighbor.nodeId);
			}
		}
	}

	const totalDistance = distances.get(targetNodeId);
	if (totalDistance === undefined) {
		return noPath();
	}

	const nodeIds = [targetNodeId];
	const edgeIds: number[] = [];
	let currentNodeId = targetNodeId;

	while (currentNodeId !== fromNodeId) {
		const step = previous.get(currentNodeId);
		if (!step) {
			return noPath();
		}

		nodeIds.unshift(step.nodeId);
		edgeIds.unshift(step.edgeId);
		currentNodeId = step.nodeId;
	}

	return {
		reachable: true,
		direct: edgeIds.length === 1,
		nodeIds,
		edgeIds,
		totalDistance,
		nextNodeId: nodeIds[1] ?? null,
	};
}

async function getNeighbors(
	adjacency: Map<number, Neighbor[]>,
	loadedNodes: Set<number>,
	nodeId: number,
	loadEdgesAtNode: (nodeId: number) => Promise<UserEdge[]>
): Promise<Neighbor[]> {
	if (!loadedNodes.has(nodeId)) {
		const edges = await loadEdgesAtNode(nodeId);
		for (const edge of edges) {
			addNeighbor(adjacency, edge.node_a_id, {
				nodeId: edge.node_b_id,
				edgeId: edge.id,
				distance: edge.distance,
			});
			addNeighbor(adjacency, edge.node_b_id, {
				nodeId: edge.node_a_id,
				edgeId: edge.id,
				distance: edge.distance,
			});
		}
		loadedNodes.add(nodeId);
	}

	return adjacency.get(nodeId) ?? [];
}

function addNeighbor(
	adjacency: Map<number, Neighbor[]>,
	nodeId: number,
	neighbor: Neighbor
): void {
	const neighbors = adjacency.get(nodeId) ?? [];
	if (
		neighbors.some(
			(existing) =>
				existing.edgeId === neighbor.edgeId &&
				existing.nodeId === neighbor.nodeId
		)
	) {
		return;
	}
	neighbors.push(neighbor);
	adjacency.set(nodeId, neighbors);
}

function closestQueuedNode(
	queue: Set<number>,
	distances: Map<number, number>
): number | null {
	let closestNodeId: number | null = null;
	let closestDistance = Infinity;

	for (const nodeId of queue) {
		const distance = distances.get(nodeId) ?? Infinity;
		if (distance < closestDistance) {
			closestNodeId = nodeId;
			closestDistance = distance;
		}
	}

	return closestNodeId;
}

function noPath(): KnownPathResult {
	return {
		reachable: false,
		direct: false,
		nodeIds: [],
		edgeIds: [],
		totalDistance: 0,
		nextNodeId: null,
	};
}
