import { Suspense } from 'react';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { STORE_NAME, type SyncResult } from '@helm/nav';
import { initializeDefaultState, reducer } from '@helm/nav/store/reducer';
import * as selectors from '@helm/nav/store/selectors';
import { DatacoreStatus } from './datacore-status';

afterEach(() => {
	vi.unstubAllGlobals();
});

function renderStatus(storage: 'opfs' | 'memory', result: SyncResult | null) {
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
					storage,
					result,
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
	return { getStarNodes, syncNodes };
}

it('distinguishes a fresh browser from an occupied disk cache', async () => {
	const { syncNodes } = renderStatus('opfs', null);
	expect(await screen.findByText('Not synced')).toBeVisible();
	expect(screen.getByText('Browser disk')).toBeVisible();
	expect(syncNodes).not.toHaveBeenCalled();
});

it('explains why a second tab cannot see the saved map', async () => {
	const { syncNodes } = renderStatus('memory', null);
	expect(await screen.findByText('Disk in use')).toBeVisible();
	expect(screen.getByText(/Another Helm tab/)).toBeVisible();
	expect(syncNodes).not.toHaveBeenCalled();
});

it('reads metadata on mount and only syncs when requested', async () => {
	const { getStarNodes, syncNodes } = renderStatus('opfs', {
		origin: 'local',
		digest: 'abc',
		syncedAt: '2026-01-01T00:00:00Z',
		nodes: 4,
		stars: 2,
		waypoints: 2,
		edges: 3,
	});
	expect(await screen.findByText('Catalog current')).toBeVisible();
	expect(screen.getByText('Browser disk')).toBeVisible();
	expect(getStarNodes).not.toHaveBeenCalled();
	expect(syncNodes).not.toHaveBeenCalled();
	const duration = screen.getByText('Duration');
	expect(duration).toHaveTextContent('Duration —');
	const button = screen.getByRole('button', { name: 'Sync Datacore' });
	fireEvent.click(button);
	expect(syncNodes).toHaveBeenCalledOnce();
	expect(await screen.findByText(/^\d+ ms$/)).toBeVisible();
	expect(duration).toHaveTextContent(/Duration \d+ ms/);
});
