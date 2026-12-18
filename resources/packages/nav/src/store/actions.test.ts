import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ensureRouteNodes, syncUserEdgeGraph } from './actions';
import { fetchNodesByIds } from '../fetch-nodes';

vi.mock('../fetch-nodes', () => ({ fetchNodesByIds: vi.fn() }));
vi.mock('@helm/datacore', () => ({ createDatacore: vi.fn() }));

const waypoint = {
	id: 2,
	type: 'waypoint',
	x: 1,
	y: 0,
	z: 0,
	created_at: null,
} as const;

beforeEach(() => {
	vi.stubGlobal('window', {
		helm: { settings: { userId: 1, datacoreNamespace: 'origin' } },
	});
});

afterEach(() => {
	vi.unstubAllGlobals();
});

describe('navigation positions', () => {
	it('includes isolated discoveries without duplicating route endpoints', async () => {
		const userEdges = [
			{ node_a_id: 1, node_b_id: 2 },
			{ node_a_id: 2, node_b_id: 3 },
		];
		const dc = {
			getUserEdges: vi.fn().mockResolvedValue(userEdges),
			getNodes: vi.fn().mockResolvedValue([]),
			getPrivateNodes: vi
				.fn()
				.mockResolvedValue([waypoint, { ...waypoint, id: 4 }]),
		};
		const dispatch = Object.assign(vi.fn(), {
			initialize: vi.fn().mockResolvedValue(dc),
		});
		await syncUserEdgeGraph()({ dispatch } as never);
		expect(dc.getNodes).toHaveBeenCalledWith([1, 3]);
		expect(dispatch).toHaveBeenCalledWith({
			type: 'USER_EDGE_GRAPH_SYNC_FINISHED',
			userEdges,
			edgeNodes: [waypoint, { ...waypoint, id: 4 }],
		});
	});

	it('fills ship and scan positions without adding an edge', async () => {
		const destination = { ...waypoint, id: 3 };
		const dc = { getNodes: vi.fn().mockResolvedValue([waypoint]) };
		const dispatch = Object.assign(vi.fn(), {
			initialize: vi.fn().mockResolvedValue(dc),
		});
		const select = {
			getNode: (id: number) => (id === 1 ? { id } : undefined),
		};
		const resolveSelect = { getUserEdges: vi.fn().mockResolvedValue([]) };
		vi.mocked(fetchNodesByIds).mockResolvedValueOnce([destination]);

		await ensureRouteNodes([1, 2, 3, 3])({
			dispatch,
			select,
			resolveSelect,
		} as never);

		expect(dc.getNodes).toHaveBeenCalledWith([2, 3]);
		expect(fetchNodesByIds).toHaveBeenCalledWith([3]);
		expect(dispatch).toHaveBeenCalledOnce();
		expect(dispatch).toHaveBeenCalledWith({
			type: 'RECEIVE_ROUTE_NODES',
			nodes: [waypoint, destination],
		});
	});
});
