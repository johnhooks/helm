import { Suspense } from 'react';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { STORE_NAME as actions } from '@helm/actions';
import { STORE_NAME as nav } from '@helm/nav';
import { initializeDefaultState, reducer } from '@helm/nav/store/reducer';
import * as selectors from '@helm/nav/store/selectors';
import { Timeline } from './game';

vi.mock('@helm/ships', async (original) => ({
	...(await original<typeof import('@helm/ships')>()),
	useShip: () => ({ shipId: 42 }),
}));

it('opens a timeline deep link with cached actions before navigation has loaded', async () => {
	const history = [
		{
			id: 1,
			ship_post_id: 42,
			type: 'scan_route',
			status: 'fulfilled',
			params: { source_node_id: 1, target_node_id: 7 },
			result: { path: [1, 2, 7] },
			created_at: '2026-12-01T12:00:00Z',
			updated_at: '2026-12-01T13:00:00Z',
			deferred_until: null,
		},
	];
	const registry = createRegistry({
		[nav]: {
			initialState: initializeDefaultState(),
			reducer,
			selectors,
			resolvers: {
				getStarNodes: () => ({
					type: 'SYNC_FINISHED',
					nodes: [{ node_id: 7, title: 'Tau Ceti' }],
				}),
				getUserEdges: () => ({
					type: 'USER_EDGE_GRAPH_SYNC_FINISHED',
					userEdges: [],
					edgeNodes: [{ id: 2, type: 'waypoint' }],
				}),
			},
		},
		[actions]: {
			reducer: () => null,
			selectors: {
				getActions: () => history,
				getDraft: () => null,
				getQueryMeta: () => undefined,
				canLoadMore: () => false,
				isLoading: () => false,
			},
		},
	});
	render(
		<RegistryProvider value={registry}>
			<Suspense fallback="Loading navigation">
				<Timeline />
			</Suspense>
		</RegistryProvider>
	);
	expect(screen.getByText('Loading navigation')).toBeVisible();
	expect(await screen.findByText('Tau Ceti')).toBeVisible();
	fireEvent.click(screen.getByRole('button', { name: /Details/ }));
	expect(screen.getByText('Waypoint #2')).toBeVisible();
});
