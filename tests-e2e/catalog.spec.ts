import { createHash } from 'node:crypto';
import type { Page } from '@playwright/test';
import { test, expect } from './fixtures';
import { makeApiNode, makeNode, makeStar } from './factories';

const waypoints = [2, 3].map((id) => makeNode({ id, type: 'waypoint' }));
const route = [1, 2, 3].map((id) => ({
	id,
	node_a_id: id,
	node_b_id: id + 1,
	distance: 1,
	discovered_at: '2026-04-22 00:00:00',
}));

function snapshot(page: Page, x = 0, origin = 'a') {
	const body = JSON.stringify({
		version: 1,
		systems: [
			[1, x, 0, 0, null],
			[4, 30000, 0, 0, null],
		],
		stars: [
			[10, 1, 'Sol', 'A', null, null, null, 1, 0, 0, 0],
			[40, 4, 'Vega', 'B', null, null, null, 1, 0, 0, 0],
		],
	});
	const sha256 = createHash('sha256').update(body).digest('hex');
	const manifest = {
		origin,
		version: 1,
		systems: 2,
		stars: 2,
		bytes: body.length,
		sha256,
		url: new URL('/helm/v1/star-catalog/' + sha256, page.url()).href,
	};
	return { body, manifest };
}

type Manifest = ReturnType<typeof snapshot>['manifest'];

function load(page: Page, manifest: Manifest | null) {
	return page.evaluate(
		(m) => window.helm.loadNavigation(window.helm.dc, m),
		manifest
	);
}

async function reopen(page: Page, userId: number) {
	await page.evaluate(async (id) => {
		await window.helm.dc.close();
		window.helm.dc = await window.helm.datacore.createDatacore({
			userId: id,
		});
	}, userId);
}

async function serve(page: Page) {
	const requests: string[] = [];
	const state = {
		catalog: snapshot(page),
		edges: route,
		requests,
		discoveries: waypoints,
	};
	await page.route('**/helm/v1/star-catalog/*', async (r) => {
		requests.push('catalog');
		await r.fulfill({
			contentType: 'application/json',
			body: state.catalog.body,
		});
	});
	await page.route('**/helm/v1/edges*', async (r) => {
		const method = r.request().method();
		requests.push(method);
		await r.fulfill({
			headers: {
				'X-WP-Total': String(state.edges.length),
				'X-Helm-Edge-Last-Discovered': state.edges.length
					? state.edges[state.edges.length - 1].discovered_at.replace(
							' ',
							'T'
					  ) + 'Z'
					: '',
			},
			json: state.edges,
		});
	});
	await page.route('**/helm/v1/nodes*', async (r) => {
		const ids = new URL(r.request().url()).searchParams.get('include');
		const mode = new URL(r.request().url()).searchParams.get('visibility');
		requests.push(ids ?? mode ?? 'all');
		const hidden = state.discoveries.map((row) => ({
			...row,
			visibility: 'hidden',
		}));
		if (mode === 'hidden') {
			return r.fulfill({ json: hidden });
		}
		const nodes = ids
			? hidden.filter((node) => ids.split(',').includes(String(node.id)))
			: [
					{ ...makeApiNode(1), type: 'system' },
					...hidden,
					{ ...makeApiNode(4), type: 'system' },
			  ];
		await r.fulfill({ json: nodes });
	});
	return state;
}

test('Settings inspects local metadata and manual sync keeps the catalog reusable', async ({
	page,
}) => {
	const s = await serve(page);
	const read = () =>
		page.evaluate(() => window.helm.readNavigationCache(window.helm.dc));

	expect(await read()).toBeNull();
	expect(s.requests).toEqual([]);
	const manifest = s.catalog.manifest;
	const first = await load(page, manifest);
	s.requests.length = 0;

	await reopen(page, 1);
	expect(await read()).toEqual(first);
	expect(s.requests).toEqual([]);
	await reopen(page, 1);
	await load(page, manifest);
	expect(s.requests.splice(0).sort()).toEqual(['HEAD', 'hidden']);

	await page.evaluate(
		(m) => window.helm.loadNavigation(window.helm.dc, m, { force: true }),
		manifest
	);
	expect(s.requests.splice(0).sort()).toEqual(['GET', 'catalog', 'hidden']);
	expect(await read()).toMatchObject({ digest: manifest.sha256, edges: 3 });
	await reopen(page, 1);
	await load(page, manifest);
	expect(s.requests.sort()).toEqual(['HEAD', 'hidden']);
});

test('private stars follow targeted discoveries and removals across tabs with the same catalog', async ({
	page,
	context,
}) => {
	const peer = await context.newPage();
	await peer.goto(page.url());
	const { body, manifest } = snapshot(page);
	const star = makeStar({ id: 20, node_id: 2, title: 'Private star' });
	const stars = [star];
	const system = { ...makeApiNode(2, stars), visibility: 'hidden' };
	let discovered = false;
	let downloads = 0;
	await context.route('**/helm/v1/star-catalog/*', (request) => {
		downloads++;
		return request.fulfill({ contentType: 'application/json', body });
	});
	await context.route('**/helm/v1/edges*', (request) =>
		request.fulfill({
			headers: {
				'X-WP-Total': discovered ? '1' : '0',
				'X-Helm-Edge-Last-Discovered': discovered
					? route[0].discovered_at
					: '',
			},
			json: discovered ? [route[0]] : [],
		})
	);
	await context.route('**/helm/v1/nodes*', (request) => {
		const params = new URL(request.request().url()).searchParams;
		const node =
			params.get('_embed') === 'helm:stars'
				? system
				: { ...makeApiNode(2), visibility: 'hidden' };
		return request.fulfill({ json: discovered ? [node] : [] });
	});
	const titles = (tab: Page) =>
		tab.evaluate(() =>
			window.helm.navigation.select.getStarNodes().map((s) => s.title)
		);
	for (const tab of [page, peer]) {
		await tab.evaluate(async (starCatalog) => {
			window.helm.settings = { userId: 1, starCatalog } as HelmSettings;
			const { read } = window.helm.navigation;
			await read.getStarNodes();
			await read.getUserEdges();
		}, manifest);
		expect(await titles(tab)).toEqual(['Sol', 'Vega']);
	}

	discovered = true;
	await page.evaluate(() =>
		window.helm.navigation.actions.syncUserEdgesByIds([1])
	);
	for (const tab of [page, peer]) {
		await expect
			.poll(() => titles(tab))
			.toEqual(['Sol', 'Private star', 'Vega']);
	}

	star.title = 'Renamed star';
	await peer.evaluate(() => window.helm.navigation.actions.syncNodes(false));
	await expect
		.poll(() => titles(page))
		.toEqual(['Sol', 'Renamed star', 'Vega']);

	// The system and its route can stay known after the last star is removed.
	stars.pop();
	await peer.evaluate(() => window.helm.navigation.actions.syncNodes(false));
	for (const tab of [page, peer]) {
		await expect.poll(() => titles(tab)).toEqual(['Sol', 'Vega']);
		const node = await tab.evaluate(async () => {
			const { read, select } = window.helm.navigation;
			await read.getUserEdges();
			return select.getNode(2);
		});
		expect(node).toMatchObject({ id: 2, visibility: 'hidden' });
	}

	stars.push(star);
	await peer.evaluate(() => window.helm.navigation.actions.syncNodes(false));
	await expect
		.poll(() => titles(page))
		.toEqual(['Sol', 'Renamed star', 'Vega']);

	discovered = false;
	await peer.evaluate(() => window.helm.navigation.actions.syncNodes(false));
	for (const tab of [page, peer]) {
		await expect.poll(() => titles(tab)).toEqual(['Sol', 'Vega']);
		expect(
			await tab.evaluate(() => window.helm.navigation.select.getNode(2))
		).toBeUndefined();
	}
	expect(downloads).toBe(1);
});

test('cold and warm catalogs preserve a route through two waypoints across pilot changes', async ({
	page,
}) => {
	const s = await serve(page);
	expect(await load(page, s.catalog.manifest)).toMatchObject({
		stars: 2,
		nodes: 4,
		edges: 3,
		waypoints: 2,
	});
	expect(s.requests.sort()).toEqual(['GET', 'catalog', 'hidden']);
	s.requests.length = 0;
	await reopen(page, 1);
	await load(page, s.catalog.manifest);
	expect(s.requests.splice(0).sort()).toEqual(['HEAD', 'hidden']);
	expect(
		await page.evaluate(() => window.helm.dc.findKnownPath(2, 4))
	).toMatchObject({ nodeIds: [2, 3, 4], edgeIds: [2, 3] });

	await reopen(page, 2);
	s.edges = [];
	s.discoveries = [];
	expect(await load(page, s.catalog.manifest)).toMatchObject({
		edges: 0,
		nodes: 2,
		waypoints: 0,
	});
	expect(await page.evaluate(() => window.helm.dc.getNode(2))).toBeNull();
	expect(s.requests.splice(0).sort()).toEqual(['GET', 'hidden']);
	expect(
		await page.evaluate(() => window.helm.dc.findKnownPath(1, 4))
	).toMatchObject({ reachable: false });

	await reopen(page, 1);
	s.edges = route;
	s.discoveries = waypoints;
	s.catalog = snapshot(page, 10000);
	await load(page, s.catalog.manifest);
	expect(s.requests.sort()).toEqual(['HEAD', 'catalog', 'hidden']);
	expect(await page.evaluate(() => window.helm.dc.getNode(1))).toMatchObject({
		x: 1,
	});
	expect(
		await page.evaluate(() => window.helm.dc.findKnownPath(1, 4))
	).toMatchObject({ nodeIds: [1, 2, 3, 4] });

	s.requests.length = 0;
	s.catalog = snapshot(page, 10000, 'b');
	s.edges = [];
	s.discoveries = [];
	await load(page, s.catalog.manifest);
	expect(s.requests.sort()).toEqual(['GET', 'catalog', 'hidden']);
	expect(await page.evaluate(() => window.helm.dc.getNode(2))).toBeNull();
	await reopen(page, 2);
	expect(
		await page.evaluate(() => window.helm.dc.getMeta('cache.edge_count'))
	).toBeNull();
});

test('upgrades a paged cache and repairs incomplete local rows despite matching metadata', async ({
	page,
}) => {
	const s = await serve(page);
	await page.evaluate(() => window.helm.syncNodes(window.helm.dc));
	expect(s.requests.sort()).toEqual(['GET', 'all']);
	s.requests.length = 0;
	await load(page, s.catalog.manifest);
	expect(s.requests.sort()).toEqual(['HEAD', 'catalog', 'hidden']);
	s.requests.length = 0;
	await page.evaluate(() => window.helm.dc.clearUserEdges());
	await load(page, s.catalog.manifest);
	expect(s.requests.splice(0).sort()).toEqual(['GET', 'HEAD', 'hidden']);
	await page.evaluate(async (nodes) => {
		const { dc } = window.helm;
		const systems = await dc.getNodes([1, 4]);
		await dc.clearNodes();
		await dc.insertNodes([...systems, nodes[0]]);
	}, waypoints);
	await load(page, s.catalog.manifest);
	expect(s.requests.sort()).toEqual(['HEAD', 'hidden']);
	expect(
		await page.evaluate(() => window.helm.dc.findKnownPath(1, 4))
	).toMatchObject({ nodeIds: [1, 2, 3, 4] });
});

test('failed writes and superseded responses leave the existing snapshot intact', async ({
	page,
}) => {
	const s = await serve(page);
	const first = s.catalog.manifest;
	await load(page, first);
	s.catalog = snapshot(page, 10000);
	for (const scenario of ['insert', 'superseded']) {
		await expect(
			page.evaluate(
				async ({ manifest, failure }) => {
					const { dc, loadNavigation } = window.helm;
					const transaction = dc.transaction;
					try {
						if (failure === 'insert') {
							dc.transaction = (write) =>
								transaction((tx) =>
									write({
										...tx,
										async insertStars() {
											throw new Error('write failed');
										},
									})
								);
						}
						await loadNavigation(dc, manifest, {
							assertCurrent: () => {
								if (failure === 'superseded') {
									throw new Error('changed pilot');
								}
							},
						});
					} finally {
						dc.transaction = transaction;
					}
				},
				{ manifest: s.catalog.manifest, failure: scenario }
			)
		).rejects.toThrow(
			scenario === 'insert' ? 'helm.cache.sync_failed' : 'changed pilot'
		);
		expect(
			await page.evaluate(() =>
				window.helm.dc.getMeta('cache.catalog_digest')
			)
		).toBe(first.sha256);
		expect(
			await page.evaluate(() => window.helm.dc.getNode(1))
		).toMatchObject({ x: 0 });
		expect(
			await page.evaluate(() => window.helm.dc.getStarMap())
		).toHaveLength(2);
	}
});

for (const problem of [
	'missing',
	'unsupported',
	'foreign URL',
	'corrupt',
	'interrupted',
]) {
	test('REST recovers from ' + problem + ' catalog', async ({ page }) => {
		const s = await serve(page);
		const m = s.catalog.manifest;
		if (problem === 'unsupported') {
			m.version++;
		}
		if (problem === 'foreign URL') {
			m.url = 'https://example.invalid/catalog';
		}
		if (problem === 'corrupt') {
			s.catalog.body = s.catalog.body.replace('Sol', 'Sun');
		}
		if (problem === 'interrupted') {
			await page.route('**/helm/v1/star-catalog/*', (r) => r.abort());
		}
		expect(
			await load(page, problem === 'missing' ? null : m)
		).toMatchObject({
			nodes: 4,
			edges: 3,
			waypoints: 2,
		});
		expect(s.requests.filter((r) => r === 'GET')).toHaveLength(1);
		expect(s.requests).toContain('all');
		expect(
			await page.evaluate(() =>
				window.helm.dc.getMeta('cache.catalog_digest')
			)
		).toBe('');
	});
}

test('an isolated discovery refreshes on its own and a failed replacement keeps the previous graph', async ({
	page,
}) => {
	const state = await serve(page);
	const manifest = state.catalog.manifest;
	await load(page, manifest);
	const first = makeNode({ id: 5, type: 'waypoint' });
	const next = makeNode({ id: 6, type: 'waypoint' });
	state.requests.length = 0;
	state.discoveries = [...waypoints, first];
	expect(await load(page, manifest)).toMatchObject({
		nodes: 5,
		waypoints: 3,
		edges: 3,
	});
	expect(state.requests.sort()).toEqual(['HEAD', 'hidden']);
	expect(
		await page.evaluate(() => window.helm.dc.findKnownPath(1, 5))
	).toMatchObject({ reachable: false });
	state.discoveries = [...waypoints, next];
	await load(page, manifest);
	expect(await page.evaluate(() => window.helm.dc.getNodes([5, 6]))).toEqual([
		{ ...next, visibility: 'hidden' },
	]);
	state.discoveries = [waypoints[0]];
	await expect(load(page, manifest)).rejects.toThrow(
		'helm.cache.fetch_failed'
	);
	expect(
		await page.evaluate(() => window.helm.dc.findKnownPath(1, 4))
	).toMatchObject({ nodeIds: [1, 2, 3, 4] });
	expect(await page.evaluate(() => window.helm.dc.getNode(6))).not.toBeNull();
	state.discoveries = waypoints;
	await page.evaluate(
		(m) => window.helm.loadNavigation(window.helm.dc, m, { force: true }),
		manifest
	);
	expect(await page.evaluate(() => window.helm.dc.getNode(6))).toBeNull();
});

test('two profiles recover the same leg with independent discovery times', async ({
	browser,
	page,
}) => {
	const state = await serve(page);
	state.edges = [route[0]];
	state.discoveries = [waypoints[0]];
	const manifest = state.catalog.manifest;
	const read = (tab: Page) =>
		tab.evaluate(async () => {
			const { dc } = window.helm;
			return {
				waypoints: await dc.getPrivateNodes(),
				edges: await dc.getUserEdges(),
				reachable: (await dc.findKnownPath(1, 2)).reachable,
				next: (await dc.findKnownPath(1, 4)).reachable,
			};
		});
	const leg = {
		waypoints: [{ ...waypoints[0], visibility: 'hidden' }],
		edges: state.edges,
		reachable: true,
		next: false,
	};
	await load(page, manifest);
	expect(await read(page)).toEqual(leg);

	const second = await browser.newPage();
	try {
		await second.goto(page.url());
		const remote = await serve(second);
		remote.discoveries = state.discoveries;
		remote.edges = state.edges;
		await second.evaluate(async () => {
			window.helm.dc = await window.helm.datacore.createDatacore({
				userId: 1,
			});
		});
		await load(second, manifest);
		expect(await read(second)).toEqual(leg);

		await reopen(second, 2);
		remote.discoveries = [];
		remote.edges = [];
		await load(second, manifest);
		expect(await read(second)).toEqual({
			waypoints: [],
			edges: [],
			reachable: false,
			next: false,
		});

		remote.discoveries = state.discoveries;
		await load(second, manifest);
		expect(await read(second)).toEqual({
			...leg,
			edges: [],
			reachable: false,
		});

		remote.edges = [{ ...route[0], discovered_at: '2026-04-22 01:00:00' }];
		await load(second, manifest);
		expect(await read(second)).toEqual({ ...leg, edges: remote.edges });
		remote.requests.length = 0;
		await load(second, manifest);
		expect(remote.requests.sort()).toEqual(['HEAD', 'hidden']);
		await reopen(second, 1);
		expect(await read(second)).toEqual(leg);
		expect(await read(page)).toEqual(leg);
	} finally {
		await second.close();
	}
});
