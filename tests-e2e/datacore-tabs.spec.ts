import { expect, test, type BrowserContext, type Page } from '@playwright/test';
import { makeApiNode, makeStar } from './factories';
import type { UserEdge } from '@helm/types';

async function open(page: Page, settings = false) {
	await page.goto('/');
	return page.evaluate(async (diagnostics) => {
		window.helm.settings = {
			userId: 1,
			diagnostics: diagnostics ? {} : undefined,
		} as HelmSettings;
		const { read } = window.helm.navigation;
		if (diagnostics) {
			return (await read.getSyncResult())?.edges;
		}
		await read.getStarNodes();
		await read.getUserEdges();
		return (await read.findKnownPath(1, 2))?.reachable;
	}, settings);
}

function graph(page: Page) {
	return page.evaluate(async () => {
		const { read } = window.helm.navigation;
		return {
			edges: (await read.getUserEdges())?.length,
			path: (await read.findKnownPath(1, 2))?.totalDistance,
			direct: await read.hasDirectEdgeBetween(1, 2),
		};
	});
}

test('a discovery delivered to one Bridge updates the other Bridge and Settings', async ({
	context,
	page,
}) => {
	const other = await context.newPage();
	const settings = await context.newPage();
	const edges: UserEdge[] = [];
	let downloads = 0;
	let title = 'Sol';
	await context.route('**/helm/v1/nodes*', (route) => {
		downloads++;
		return route.fulfill({
			json: [1, 2].map((id) => ({
				...makeApiNode(id, [
					makeStar({
						id,
						node_id: id,
						title: id === 1 ? title : 'Target',
					}),
				]),
				type: 'system',
			})),
		});
	});
	await context.route('**/helm/v1/edges*', (route) =>
		route.fulfill({
			headers: {
				'X-WP-Total': String(edges.length),
				'X-Helm-Edge-Last-Discovered': edges[0]?.discovered_at ?? '',
			},
			json: edges,
		})
	);
	expect(await Promise.all([open(page), open(other)])).toEqual([
		false,
		false,
	]);
	await open(settings, true);
	const count = () =>
		settings.evaluate(
			() => window.helm.navigation.select.getSyncResult()?.edges
		);
	for (const [i, writer] of [page, other].entries()) {
		const distance = i + 1;
		edges[0] = {
			id: 1,
			node_a_id: 1,
			node_b_id: 2,
			distance,
			discovered_at: '2026-01-01 00:00:00',
		};
		await writer.evaluate(() =>
			window.helm.navigation.actions.syncUserEdgesByIds([1])
		);
		for (const reader of [page, other]) {
			await expect
				.poll(() => graph(reader))
				.toEqual({ edges: 1, path: distance, direct: true });
		}
		await expect.poll(count).toBe(1);
	}
	expect(downloads).toBe(1);
	await page.close();
	title = 'Updated';
	await settings.evaluate(() => window.helm.navigation.actions.syncNodes());
	await expect
		.poll(() =>
			other.evaluate(
				() => window.helm.navigation.select.getStarNodes()[0]?.title
			)
		)
		.toBe(title);
	expect(downloads).toBe(2);
});

test('a tab that misses the broadcast catches up on focus', async ({
	context,
	page,
}) => {
	const settings = await context.newPage();
	await settings.addInitScript(() => {
		window.BroadcastChannel = class extends BroadcastChannel {
			constructor(name: string) {
				super(name);
				this.addEventListener('message', (event) =>
					event.stopImmediatePropagation()
				);
			}
		};
	});
	await open(settings, true);
	await page.goto('/');
	await page.evaluate(async () => {
		const dc = await window.helm.datacore.createDatacore({ userId: 1 });
		await dc.transaction(async (tx) => {
			await tx.setMeta('cache.edge_count', '3');
			await tx.setMeta('cache.synced_at', '2026-01-01T00:00:00Z');
		});
		await dc.close();
	});
	expect(
		await settings.evaluate(() =>
			window.helm.navigation.select.getSyncResult()
		)
	).toBeNull();
	await settings.evaluate(() => window.dispatchEvent(new Event('focus')));
	await expect
		.poll(() =>
			settings.evaluate(
				() => window.helm.navigation.select.getSyncResult()?.edges
			)
		)
		.toBe(3);
});

test('an old connection releases the database on version change', async ({
	page,
}) => {
	await page.goto('/');
	const result = await page.evaluate(async () => {
		const dc = await window.helm.datacore.createDatacore({
			userId: 1,
			namespace: 'upgrade',
		});
		const failures: string[] = [];
		dc.observe(
			async () => null,
			() => {},
			(cause) => failures.push(String(cause))
		);
		await new Promise<void>((resolve, reject) => {
			const upgrade = indexedDB.open('helm-navigation:upgrade', 2);
			upgrade.onsuccess = () => {
				upgrade.result.close();
				resolve();
			};
			upgrade.onerror = () => reject(upgrade.error);
			upgrade.onblocked = () => reject(new Error('upgrade blocked'));
		});
		return failures;
	});
	expect(result).toEqual([expect.stringContaining('Reload Helm')]);
});

test('denied storage reports the cause and can be retried', async ({
	page,
}) => {
	await page.goto('/');
	const result = await page.evaluate(async () => {
		const originalOpen = indexedDB.open;
		indexedDB.open = () => {
			throw new DOMException('Denied', 'SecurityError');
		};
		const { createDatacore } = window.helm.datacore;
		const error = await createDatacore({ userId: 1 }).then(
			() => null,
			(cause) => [cause.message, cause.cause.name]
		);
		indexedDB.open = originalOpen;
		const dc = await createDatacore({ userId: 1 });
		await dc.close();
		return { error, storage: dc.storage };
	});
	expect(result).toEqual({
		error: ['helm.datacore.open_failed', 'SecurityError'],
		storage: 'indexeddb',
	});
});

test('a targeted response cannot write discoveries after switching pilots', async ({
	page,
}) => {
	await page.route('**/helm/v1/nodes*', (route) =>
		route.fulfill({
			json: [1, 2].map((id) => ({ ...makeApiNode(id), type: 'system' })),
		})
	);
	await page.route('**/helm/v1/edges*', async (route) => {
		if (!route.request().url().includes('include=')) {
			return route.fulfill({ json: [] });
		}
		await page.evaluate(() => {
			window.helm.settings.userId = 2;
		});
		return route.fulfill({
			headers: { 'X-WP-Total': '1' },
			json: [
				{
					id: 1,
					node_a_id: 1,
					node_b_id: 2,
					distance: 1,
					discovered_at: '2026-01-01 00:00:00',
				},
			],
		});
	});
	await open(page);
	const result = await page.evaluate(async () => {
		const { actions } = window.helm.navigation;
		const first = await actions.initialize();
		const failed = await actions.syncUserEdgesByIds([1]).then(
			() => false,
			() => true
		);
		const firstEdges = await first.getUserEdges();
		const second = await actions.initialize();
		return { failed, firstEdges, secondEdges: await second.getUserEdges() };
	});
	expect(result).toEqual({ failed: true, firstEdges: [], secondEdges: [] });
});

test('first hydration preserves the old OPFS directory and other site data', async ({
	page,
}) => {
	await page.goto('/');
	await page.evaluate(async () => {
		const root = await navigator.storage.getDirectory();
		const old = await root.getDirectoryHandle('helm-datacore', {
			create: true,
		});
		await old.getFileHandle('datacore.db', { create: true });
		localStorage.setItem('other-plugin', 'preserved');
	});
	await page.route('**/helm/v1/nodes*', (route) =>
		route.fulfill({
			json: [{ ...makeApiNode(1, [makeStar()]), type: 'system' }],
		})
	);
	await page.route('**/helm/v1/edges*', (route) =>
		route.fulfill({ json: [] })
	);
	await open(page);
	expect(
		await page.evaluate(async () => {
			const root = await navigator.storage.getDirectory();
			const old = await root.getDirectoryHandle('helm-datacore');
			const handle = await old.getFileHandle('datacore.db');
			return [
				handle.name,
				localStorage.getItem('other-plugin'),
				window.helm.navigation.select.getStarNodes().length,
			];
		})
	).toEqual(['datacore.db', 'preserved', 1]);
});

test('an outstanding graph read cannot restore routes after switching pilots', async ({
	page,
}) => {
	await page.goto('/');
	const result = await page.evaluate(async () => {
		window.helm.settings = { userId: 1 } as HelmSettings;
		const { actions, select } = window.helm.navigation;
		const first = await actions.initialize();
		await first.insertUserEdge({
			id: 1,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1,
			discovered_at: '2026-01-01 00:00:00',
		});
		const getNodes = first.getNodes;
		first.getNodes = async (ids) => {
			const rows = await getNodes(ids);
			window.helm.settings.userId = 2;
			await actions.initialize();
			return rows;
		};
		await actions.syncUserEdgeGraph();
		return select.getUserEdges() ?? [];
	});
	expect(result).toEqual([]);
});

async function mockEmptyGraph(context: BrowserContext) {
	await context.route('**/helm/v1/nodes*', (route) =>
		route.fulfill({
			json: [1, 2].map((id) => ({ ...makeApiNode(id), type: 'system' })),
		})
	);
	await context.route('**/helm/v1/edges*', (route) =>
		route.fulfill({ json: [] })
	);
}

const discovery = {
	headers: { 'X-WP-Total': '1' },
	json: [
		{
			id: 1,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1,
			discovered_at: '2026-01-01 00:00:00',
		},
	],
};

test('Settings keeps a discovery committed while its own sync waits and then fails', async ({
	context,
	page,
}) => {
	const settings = await context.newPage();
	await mockEmptyGraph(context);
	await open(page);
	expect(await open(settings, true)).toBe(0);
	await settings.route('**/helm/v1/nodes*', (route) =>
		route.fulfill({ status: 500, json: { message: 'offline' } })
	);
	await page.route('**/helm/v1/edges*', async (route) => {
		await settings.evaluate(() => {
			void window.helm.navigation.actions.syncNodes().catch(() => {});
		});
		await settings.waitForFunction(
			() => window.helm.navigation.select.getSyncStatus() === 'syncing'
		);
		return route.fulfill(discovery);
	});
	await page.evaluate(() =>
		window.helm.navigation.actions.syncUserEdgesByIds([1])
	);
	await settings.waitForFunction(
		() => window.helm.navigation.select.getSyncStatus() === 'error'
	);
	await expect
		.poll(() =>
			settings.evaluate(
				() => window.helm.navigation.select.getSyncResult()?.edges
			)
		)
		.toBe(1);
});

test('a discovery updates the writer graph once before the action resolves', async ({
	page,
}) => {
	await mockEmptyGraph(page.context());
	await open(page);
	await page.route('**/helm/v1/edges*', (route) => route.fulfill(discovery));
	const result = await page.evaluate(async () => {
		const { actions, select } = window.helm.navigation;
		const original = IDBIndex.prototype.getAll;
		let reads = 0;
		IDBIndex.prototype.getAll = function (...args) {
			if (this.name === 'userId') {
				reads++;
			}
			return original.apply(this, args);
		};
		try {
			await actions.syncUserEdgesByIds([1]);
			return {
				reads,
				edges: select.getUserEdges()?.length,
				count: select.getSyncResult()?.edges,
			};
		} finally {
			IDBIndex.prototype.getAll = original;
		}
	});
	expect(result).toEqual({ reads: 1, edges: 1, count: 1 });
});
