import { renderHook } from '@testing-library/react';
import type { DraftAction, ShipAction } from '@helm/actions';
import type { NavNode, UserEdge } from '@helm/types';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useNavigationEdges } from './use-navigation-edges';

const selectedState: {
	userEdges: UserEdge[];
	edgeNodes: NavNode[];
	actions: ShipAction[];
	draft: DraftAction | null;
	latestAction: ShipAction | null;
} = {
	userEdges: [],
	edgeNodes: [],
	actions: [],
	draft: null,
	latestAction: null,
};

vi.mock('@wordpress/data', async (importOriginal) => {
	const actual = await importOriginal<typeof import('@wordpress/data')>();

	return {
		...actual,
		useSelect: vi.fn((mapSelect) =>
			mapSelect(() => ({
				getDraft: () => selectedState.draft,
				getActions: (id: number) =>
					selectedState.actions.filter((a) => a.ship_post_id === id),
				getLatestAction: () => selectedState.latestAction,
				getEdgeNodes: () => selectedState.edgeNodes,
			}))
		),
		useSuspenseSelect: vi.fn((mapSelect) =>
			mapSelect(() => ({
				getUserEdges: () => selectedState.userEdges,
			}))
		),
	};
});

vi.mock('@helm/actions', () => ({
	store: {},
	isActive: (action: ShipAction) =>
		action.status === 'pending' || action.status === 'running',
	isFailed: (action: ShipAction) => action.status === 'failed',
	isFulfilled: (action: ShipAction) =>
		action.status === 'fulfilled' || action.status === 'partial',
	isJump: (value: ShipAction | DraftAction) => value.type === 'jump',
	isScanRoute: (value: ShipAction | DraftAction) =>
		value.type === 'scan_route',
}));

function createUserEdge(overrides: Partial<UserEdge> = {}): UserEdge {
	return {
		id: 7,
		node_a_id: 1,
		node_b_id: 2,
		distance: 1.5,
		discovered_at: '2026-04-20T00:00:00+00:00',
		...overrides,
	};
}

function createAction(overrides: Partial<ShipAction> = {}): ShipAction {
	return {
		id: 1,
		ship_post_id: 1,
		type: 'scan_route',
		status: 'running',
		params: {
			source_node_id: 1,
			target_node_id: 2,
		},
		result: null,
		deferred_until: null,
		created_at: '2026-04-20T00:00:00+00:00',
		updated_at: '2026-04-20T00:00:00+00:00',
		...overrides,
	};
}

function renderNavigationEdges({
	userEdges = [],
	edgeNodes = [],
	actions = [],
	draft = null,
}: {
	userEdges?: UserEdge[];
	edgeNodes?: NavNode[];
	actions?: ShipAction[];
	draft?: DraftAction | null;
}) {
	selectedState.userEdges = userEdges;
	selectedState.edgeNodes = edgeNodes;
	selectedState.actions = actions;
	selectedState.draft = draft;
	selectedState.latestAction =
		[...actions].sort((a, b) => b.id - a.id)[0] ?? null;

	return renderHook(() => useNavigationEdges()).result.current;
}

describe('useNavigationEdges', () => {
	beforeEach(() => {
		selectedState.userEdges = [];
		selectedState.edgeNodes = [];
		selectedState.actions = [];
		selectedState.draft = null;
		selectedState.latestAction = null;
	});

	it('returns known graph edges', () => {
		expect(
			renderNavigationEdges({
				userEdges: [createUserEdge({ id: 9 })],
			}).routes
		).toEqual([
			{
				id: 'known-9',
				from: 1,
				to: 2,
				type: 'route',
				state: 'idle',
			},
		]);
	});

	it('adds draft scan and jump states while drafts exist', () => {
		expect(
			renderNavigationEdges({
				draft: {
					type: 'scan_route',
					params: {
						source_node_id: 1,
						target_node_id: 4,
					},
				},
			}).overlays.at(-1)
		).toMatchObject({
			id: 'scan_route-draft-1-4',
			type: 'scan',
		});

		expect(
			renderNavigationEdges({
				userEdges: [
					createUserEdge({ id: 50, node_a_id: 1, node_b_id: 5 }),
				],
				draft: {
					type: 'jump',
					params: {
						from_node_id: 1,
						target_node_id: 5,
						route: [50],
					},
				},
			}).overlays.at(-1)
		).toMatchObject({
			id: 'jump-draft-1-5-0',
			type: 'jump',
		});
	});

	it('identifies active scan and jump states independently of UI preferences', () => {
		const { overlays } = renderNavigationEdges({
			userEdges: [createUserEdge({ id: 80, node_a_id: 8, node_b_id: 9 })],
			actions: [
				createAction({
					id: 3,
					type: 'jump',
					status: 'pending',
					params: {
						from_node_id: 8,
						target_node_id: 9,
						route: [80],
					},
				}),
			],
		});

		expect(overlays.at(-1)).toMatchObject({
			id: 'jump-active-3-0',
			from: 8,
			to: 9,
			state: 'active',
			selected: true,
			type: 'jump',
		});
	});

	it('keeps the whole active jump route selected while activating only the current edge', () => {
		const { overlays } = renderNavigationEdges({
			userEdges: [
				createUserEdge({ id: 80, node_a_id: 8, node_b_id: 9 }),
				createUserEdge({ id: 81, node_a_id: 9, node_b_id: 10 }),
				createUserEdge({ id: 82, node_a_id: 10, node_b_id: 11 }),
			],
			actions: [
				createAction({
					id: 3,
					type: 'jump',
					status: 'running',
					params: {
						from_node_id: 8,
						target_node_id: 11,
						route: [80, 81, 82],
					},
					result: {
						phases: [
							{
								core_cost: 2,
								core_before: 100,
								remaining_core_life: 98,
								completed_at: '2026-04-20T00:00:00+00:00',
							},
						],
					},
				}),
			],
		});

		expect(overlays).toMatchObject([
			{
				id: 'jump-complete-3-0',
				state: 'complete',
				selected: true,
			},
			{
				id: 'jump-active-3-1',
				state: 'active',
				selected: true,
			},
			{
				id: 'jump-planned-3-2',
				state: 'planned',
				selected: true,
			},
		]);
	});

	it('renders failed jump routes with completed progress and subtle failed future legs', () => {
		const { overlays } = renderNavigationEdges({
			userEdges: [
				createUserEdge({ id: 80, node_a_id: 8, node_b_id: 9 }),
				createUserEdge({ id: 81, node_a_id: 9, node_b_id: 10 }),
				createUserEdge({ id: 82, node_a_id: 10, node_b_id: 11 }),
			],
			actions: [
				createAction({
					id: 5,
					type: 'jump',
					status: 'failed',
					params: {
						from_node_id: 8,
						target_node_id: 11,
						route: [80, 81, 82],
					},
					result: {
						phases: [
							{
								core_cost: 2,
								core_before: 100,
								remaining_core_life: 98,
								completed_at: '2026-04-20T00:00:00+00:00',
							},
						],
					},
				}),
			],
		});

		expect(overlays).toMatchObject([
			{
				id: 'jump-complete-5-0',
				state: 'complete',
				selected: true,
			},
			{
				id: 'jump-failed-5-1',
				state: 'failed',
				selected: true,
			},
			{
				id: 'jump-failed-5-2',
				state: 'failed',
				selected: false,
			},
		]);
	});

	it('dismisses scan results when a newer draft or action appears', () => {
		const fulfilled = createAction({
			id: 2,
			status: 'fulfilled',
			result: {
				discovered_edge_ids: [99],
				discovered_node_ids: [],
				path: [1, 2],
				discoveries: [],
			},
		});

		expect(
			renderNavigationEdges({
				userEdges: [createUserEdge({ id: 99 })],
				actions: [fulfilled],
			}).overlays.at(-1)
		).toMatchObject({
			type: 'scan',
		});

		expect(
			renderNavigationEdges({
				actions: [fulfilled],
				draft: {
					type: 'scan_route',
					params: {
						source_node_id: 1,
						target_node_id: 3,
					},
				},
			}).overlays.some(
				(edge) =>
					edge.type === 'scan' && edge.id.startsWith('scan-result-')
			)
		).toBe(false);

		expect(
			renderNavigationEdges({
				actions: [
					fulfilled,
					createAction({
						id: 4,
						type: 'survey',
						status: 'running',
						params: {},
					}),
				],
			}).overlays.some(
				(edge) =>
					edge.type === 'scan' && edge.id.startsWith('scan-result-')
			)
		).toBe(false);
	});

	it('retains the latest fulfilled jump until a newer navigation state appears', () => {
		const { overlays } = renderNavigationEdges({
			userEdges: [createUserEdge({ id: 44, node_a_id: 1, node_b_id: 2 })],
			actions: [
				createAction({
					id: 4,
					type: 'jump',
					status: 'fulfilled',
					params: {
						from_node_id: 1,
						target_node_id: 2,
						route: [44],
					},
					result: {
						phases: [
							{
								core_cost: 2,
								core_before: 100,
								remaining_core_life: 98,
								completed_at: '2026-04-20T00:00:00+00:00',
							},
						],
						remaining_core_life: 98,
						core_before: 100,
					},
				}),
			],
		});

		expect(overlays.at(-1)).toMatchObject({
			id: 'jump-result-4-0',
			type: 'jump',
			state: 'complete',
			canonicalEdgeId: 44,
		});
	});

	it('returns nav store edge nodes for route positioning', () => {
		expect(
			renderNavigationEdges({
				edgeNodes: [
					{
						id: 10,
						type: 'waypoint',
						x: 1,
						y: 2,
						z: 3,
						created_at: null,
					},
				],
				actions: [
					createAction({
						id: 4,
						status: 'fulfilled',
						result: {
							discovered_edge_ids: [99],
							discovered_node_ids: [10],
							path: [1, 10, 2],
							phases: [],
						},
					}),
				],
			}).nodes
		).toEqual([
			{
				id: 10,
				type: 'waypoint',
				x: 1,
				y: 2,
				z: 3,
				created_at: null,
			},
		]);
	});

	it('uses nav store edge nodes for route positioning without scan result nodes', () => {
		expect(
			renderNavigationEdges({
				edgeNodes: [
					{
						id: 20,
						type: 'waypoint',
						x: 4,
						y: 5,
						z: 6,
						created_at: '2026-04-20T00:00:00+00:00',
					},
				],
				actions: [
					createAction({
						id: 4,
						status: 'fulfilled',
						result: {
							discovered_edge_ids: [99],
							discovered_node_ids: [10],
							path: [1, 10, 2],
							phases: [],
						},
					}),
				],
			}).nodes
		).toEqual([
			{
				id: 20,
				type: 'waypoint',
				x: 4,
				y: 5,
				z: 6,
				created_at: '2026-04-20T00:00:00+00:00',
			},
		]);
	});

	it('records failed scan and jump attempts until replaced', () => {
		expect(
			renderNavigationEdges({
				actions: [
					createAction({
						id: 6,
						status: 'failed',
						params: {
							source_node_id: 3,
							target_node_id: 5,
						},
						result: null,
					}),
				],
			}).overlays.at(-1)
		).toMatchObject({
			id: 'scan_route-failed-6',
			type: 'scan',
			state: 'failed',
			selected: true,
			from: 3,
			to: 5,
		});
	});

	it('handles mixed sets with at least one hundred known edges', () => {
		const userEdges = Array.from({ length: 100 }, (_, index) =>
			createUserEdge({
				id: index + 1,
				node_a_id: index + 1,
				node_b_id: index + 2,
			})
		);
		const { routes, overlays } = renderNavigationEdges({
			userEdges,
			actions: [
				createAction({
					id: 20,
					type: 'jump',
					status: 'running',
					params: {
						from_node_id: 50,
						target_node_id: 51,
						route: [50],
					},
				}),
			],
		});

		expect(overlays).toHaveLength(1);
		expect(routes).toHaveLength(100);
		expect(overlays.at(-1)).toMatchObject({
			type: 'jump',
			state: 'active',
		});
	});

	it('reconstructs a partial path even before the graph cache resolves', () => {
		const scan = createAction({
			status: 'partial',
			params: { source_node_id: 1, target_node_id: 9 },
			result: {
				path: [1, 2, 3],
				discovered_edge_ids: [10, 11],
				discoveries: [],
				discovered_node_ids: [2, 3],
			},
		});
		expect(
			renderNavigationEdges({ actions: [scan] }).overlays
		).toMatchObject([
			{ from: 1, to: 2, state: 'complete' },
			{ from: 2, to: 3, state: 'complete' },
			{ from: 3, to: 9, state: 'failed' },
		]);
	});
	it('never bridges a disconnected graph edge or displays work from another ship', () => {
		const scan = createAction({ result: { discovered_edge_ids: [7] } });
		renderNavigationEdges({
			actions: [scan],
			userEdges: [createUserEdge({ node_a_id: 55, node_b_id: 56 })],
		});
		expect(
			renderHook(() => useNavigationEdges(1)).result.current.overlays
		).toMatchObject([{ from: 1, to: 2, state: 'active' }]);
		expect(
			renderHook(() => useNavigationEdges(9)).result.current.overlays
		).toEqual([]);
	});
});
