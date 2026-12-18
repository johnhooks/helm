import { describe, expect, it, vi } from 'vitest';
import {
	findKnownPath,
	getStarNodes,
	getSyncResult,
	getUserEdges,
	hasDirectEdgeBetween,
} from './resolvers';

const resolveSelect = { getStarNodes: vi.fn().mockResolvedValue([]) };

describe('getSyncResult resolver', () => {
	it('reads local metadata without starting a map sync', async () => {
		const dc = {
			storage: 'opfs',
			getMeta: vi.fn().mockResolvedValue(null),
		};
		const dispatch = Object.assign(vi.fn(), {
			initialize: vi.fn().mockResolvedValue(dc),
			syncNodes: vi.fn(),
		});
		const select = { getSyncStatus: () => 'idle' };
		await getSyncResult()({ dispatch, select } as never);
		expect(dispatch.syncNodes).not.toHaveBeenCalled();
		expect(dispatch).toHaveBeenCalledWith({
			type: 'CACHE_READ',
			storage: 'opfs',
			result: null,
		});
	});
});

describe('getStarNodes resolver', () => {
	it('allows the Bridge to reuse a validated snapshot', async () => {
		const dispatch = { syncNodes: vi.fn() };
		await getStarNodes()({ dispatch, resolveSelect } as never);
		expect(dispatch.syncNodes).toHaveBeenCalledWith(false);
	});
});

describe('graph read resolvers', () => {
	it('waits for navigation sync before reading the pilot graph', async () => {
		const dispatch = { syncUserEdgeGraph: vi.fn() };
		await getUserEdges()({ dispatch, resolveSelect } as never);
		expect(
			resolveSelect.getStarNodes.mock.invocationCallOrder[0]
		).toBeLessThan(dispatch.syncUserEdgeGraph.mock.invocationCallOrder[0]);
	});

	it('reads direct edge state', async () => {
		const dc = {
			hasDirectEdgeBetween: vi.fn().mockResolvedValue(true),
		};
		const dispatch = Object.assign(vi.fn(), {
			initialize: vi.fn().mockResolvedValue(dc),
			receiveAdjacency: vi.fn(),
		});

		await hasDirectEdgeBetween(1, 2)({ dispatch, resolveSelect } as never);

		expect(dc.hasDirectEdgeBetween).toHaveBeenCalledWith(1, 2);
		expect(dispatch.receiveAdjacency).toHaveBeenCalledWith(1, 2, true);
	});

	it('reads known path state', async () => {
		const path = {
			reachable: true,
			direct: false,
			nodeIds: [1, 4, 3],
			edgeIds: [7, 8],
			totalDistance: 3.5,
			nextNodeId: 4,
		};
		const dc = {
			findKnownPath: vi.fn().mockResolvedValue(path),
		};
		const dispatch = Object.assign(vi.fn(), {
			initialize: vi.fn().mockResolvedValue(dc),
		});

		await findKnownPath(1, 3)({ dispatch, resolveSelect } as never);

		expect(dc.findKnownPath).toHaveBeenCalledWith(1, 3);
		expect(dispatch).toHaveBeenCalledWith({
			type: 'KNOWN_PATH_READ_FINISHED',
			key: '1:3',
			path,
		});
	});
});
