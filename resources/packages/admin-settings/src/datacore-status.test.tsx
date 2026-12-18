import { Suspense } from 'react';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { STORE_NAME } from '@helm/nav';
import { initializeDefaultState, reducer } from '@helm/nav/store/reducer';
import * as selectors from '@helm/nav/store/selectors';
import { DatacoreStatus } from './datacore-status';

afterEach(() => {
	vi.unstubAllGlobals();
});

it('reads metadata on mount and only syncs when requested', async () => {
	vi.stubGlobal('helm', {
		settings: { starCatalog: { origin: 'local', sha256: 'abc' } },
	});
	const getStarNodes = vi.fn();
	const syncNodes = vi.fn(() => ({ type: 'SYNC_START' }));
	const registry = createRegistry({
		[STORE_NAME]: {
			initialState: initializeDefaultState(),
			reducer,
			selectors,
			actions: { syncNodes },
			resolvers: {
				getStarNodes,
				getSyncResult: () => ({
					type: 'CACHE_READ',
					storage: 'opfs',
					result: {
						origin: 'local',
						digest: 'abc',
						syncedAt: '2026-01-01T00:00:00Z',
						nodes: 4,
						stars: 2,
						waypoints: 2,
						edges: 3,
					},
				}),
			},
		},
	});
	render(
		<RegistryProvider value={registry}>
			<Suspense fallback="Loading">
				<DatacoreStatus />
			</Suspense>
		</RegistryProvider>
	);
	expect(await screen.findByText('Catalog current')).toBeVisible();
	expect(screen.getByText('Browser disk')).toBeVisible();
	expect(getStarNodes).not.toHaveBeenCalled();
	expect(syncNodes).not.toHaveBeenCalled();
	fireEvent.click(screen.getByRole('button', { name: 'Sync Datacore' }));
	expect(syncNodes).toHaveBeenCalledOnce();
	expect(await screen.findByText(/Synced in/)).toBeVisible();
});
