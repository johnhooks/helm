import { test, expect } from './fixtures';
import { makeNode, makeStar } from './factories';

test('bulk reads omit missing IDs, preserve nullable fields and join primary stars at system coordinates', async ({
	page,
}) => {
	const rows = Array.from({ length: 520 }, (_, i) =>
		makeNode({ id: i + 1, type: 'system' })
	);
	const waypoint = makeNode({ id: 700, type: 'waypoint' });
	const star = {
		...makeStar({ id: 8, node_id: 2 }),
		mass: null,
		spectral_class: null,
	};
	const result = await page.evaluate(
		async ({ nodes, endpoint, primary }) => {
			const { dc } = window.helm;
			await dc.insertNodes([...nodes, endpoint]);
			await dc.insertStars([
				primary,
				{ ...primary, id: 9, is_primary: false },
				{ ...primary, id: 10, node_id: 1000 },
			]);
			const selected = await dc.getNodes([520, 1, 520, 999]);
			const all = await dc.getNodes(nodes.map(({ id }) => id));
			const stars = await dc.getStarsAtNode(2);
			const map = await dc.getStarMap();
			await dc.clearSystems();
			return {
				selected,
				size: all.length,
				stars,
				map,
				counts: await dc.getNodeCounts(),
				saved: await dc.getNode(endpoint.id),
				empty: await dc.getNodes([]),
				orphans: await dc.getStarMap(),
			};
		},
		{ nodes: rows, endpoint: waypoint, primary: star }
	);
	expect(result.selected).toEqual([rows[0], rows[519]]);
	expect(result.size).toBe(rows.length);
	expect(result.stars).toEqual([star, { ...star, id: 9, is_primary: false }]);
	expect(result.map).toHaveLength(1);
	expect(result.map[0]).toMatchObject({
		id: 8,
		node_id: 2,
		x: rows[1].x,
		y: rows[1].y,
		z: rows[1].z,
		node_type: 'system',
		mass: null,
		spectral_class: null,
	});
	expect(result.counts).toEqual({ nodes: 1, waypoints: 1 });
	expect(result.saved).toEqual(waypoint);
	expect(result.empty).toEqual([]);
	expect(result.orphans).toEqual([]);
});

test('a failed replacement rolls back nodes, stars, edges and metadata together', async ({
	page,
}) => {
	const state = await page.evaluate(
		async ({ node, star }) => {
			const { dc } = window.helm;
			await dc.transaction(async (tx) => {
				await tx.insertNode(node);
				await tx.insertStar(star);
				await tx.setMeta('before', 'yes');
				await tx.insertUserEdge({
					id: 1,
					node_a_id: 1,
					node_b_id: 2,
					distance: 1,
					discovered_at: '2026-01-01 00:00:00',
				});
			});
			const failed = await dc
				.transaction(async (tx) => {
					await tx.resetNavigation();
					await tx.setMeta('after', 'yes');
					await tx.insertNodes([node, node]);
				})
				.then(
					() => false,
					() => true
				);
			return [
				failed,
				await dc.getMeta('before'),
				await dc.getMeta('after'),
				await dc.getNode(1),
				await dc.getStarsAtNode(1),
				await dc.hasDirectEdgeBetween(2, 1),
			];
		},
		{ node: makeNode(), star: makeStar() }
	);
	expect(state).toEqual([true, 'yes', null, makeNode(), [makeStar()], true]);
});

test('a failed callback never rolls back an unrelated concurrent writer', async ({
	page,
}) => {
	const result = await page.evaluate(async () => {
		const { dc } = window.helm;
		const [failed, committed] = await Promise.allSettled([
			dc.transaction(async (tx) => {
				await tx.setMeta('failed', 'yes');
				throw new Error('abort');
			}),
			dc.transaction((tx) => tx.setMeta('saved', 'yes')),
		]);
		return [
			failed.status,
			committed.status,
			await dc.getMeta('failed'),
			await dc.getMeta('saved'),
		];
	});
	expect(result).toEqual(['rejected', 'fulfilled', null, 'yes']);
});

test('a late abort cannot report a successful write or publish a change', async ({
	page,
}) => {
	const result = await page.evaluate(async () => {
		const { dc } = window.helm;
		await dc.setMeta('marker', 'original');
		const original = IDBObjectStore.prototype.put;
		IDBObjectStore.prototype.put = function (value, key) {
			const write = original.call(this, value, key);
			if (value === 'replacement') {
				write.addEventListener('success', () =>
					this.transaction.abort()
				);
			}
			return write;
		};
		const status = await dc.setMeta('marker', 'replacement').then(
			() => 'success',
			() => 'failed'
		);
		IDBObjectStore.prototype.put = original;
		return [status, await dc.getMeta('marker')];
	});
	expect(result).toEqual(['failed', 'original']);
});

test('catching a duplicate key inside the callback cannot commit a partial write', async ({
	page,
}) => {
	const result = await page.evaluate(async (node) => {
		const { dc } = window.helm;
		let duplicate = false;
		const outcome = await dc
			.transaction(async (tx) => {
				await tx.insertNode(node);
				try {
					await tx.insertNode(node);
				} catch (error) {
					duplicate =
						error instanceof DOMException &&
						error.name === 'ConstraintError';
				}
			})
			.then(
				() => 'committed',
				() => 'aborted'
			);
		return { duplicate, outcome, node: await dc.getNode(node.id) };
	}, makeNode());
	expect(result).toEqual({ duplicate: true, outcome: 'aborted', node: null });
});

test('private joins and routes stay with their pilot after a second account opens the same database', async ({
	page,
}) => {
	const result = await page.evaluate(
		async ({ sol, w, star }) => {
			const { dc, datacore } = window.helm;
			const other = await datacore.createDatacore({ userId: 2 });
			await dc.transaction(async (tx) => {
				await tx.insertNodes([sol, w]);
				await tx.insertStar(star);
				await tx.insertUserEdge({
					id: 1,
					node_a_id: 1,
					node_b_id: 2,
					distance: 1,
					discovered_at: '2026-01-01 00:00:00',
				});
			});
			const before = [
				await other.getNode(2),
				await other.getStarMap(),
				await other.getStarsAtNode(2),
				await other.getConnectedNodeIds(1),
				(await other.findKnownPath(2, 1)).reachable,
			];
			await other.insertNode(w);
			await other.clearPrivateNodes();
			const after = [
				await dc.getPrivateNodes(),
				await dc.getStarsAtNode(2),
				await dc.getConnectedNodeIds(2),
				(await dc.findKnownPath(1, 2)).reachable,
			];
			await other.close();
			return { before, after };
		},
		{
			sol: makeNode({ type: 'system' }),
			w: makeNode({ id: 2, type: 'waypoint' }),
			star: makeStar({ node_id: 2 }),
		}
	);
	expect(result.before).toEqual([null, [], [], [], false]);
	expect(result.after).toEqual([
		[makeNode({ id: 2, type: 'waypoint' })],
		[makeStar({ node_id: 2 })],
		[1],
		true,
	]);
});

test('a blocked cache rebuild can be retried without trusting an old waypoint or revision', async ({
	page,
}) => {
	const result = await page.evaluate(async () => {
		const name = 'helm-navigation:old';
		const old = await new Promise<IDBDatabase>((resolve, reject) => {
			const open = indexedDB.open(name, 1);
			open.onupgradeneeded = () => {
				open.result
					.createObjectStore('nodes', { keyPath: 'id' })
					.add({ id: 9, type: 'waypoint' });
				open.result
					.createObjectStore('meta')
					.put('stale', 'cache.synced_at');
				open.result.createObjectStore('unrelated').put('saved', 1);
			};
			open.onsuccess = () => resolve(open.result);
			open.onerror = () => reject(open.error);
		});
		const openCache = () =>
			window.helm.datacore.createDatacore({
				namespace: 'old',
				userId: 1,
			});
		const blocked = await openCache().then(
			() => false,
			() => true
		);
		old.close();
		const dc = await openCache();
		const values = [
			blocked,
			await dc.getNode(9),
			await dc.getMeta('cache.synced_at'),
		];
		await dc.close();
		const extra = await new Promise<string>((resolve, reject) => {
			const open = indexedDB.open(name);
			open.onsuccess = () => {
				const row = open.result
					.transaction('unrelated')
					.objectStore('unrelated')
					.get(1);
				row.onsuccess = () => resolve(row.result);
				row.onerror = () => reject(row.error);
				open.result.close();
			};
			open.onerror = () => reject(open.error);
		});
		return [...values, extra];
	});
	expect(result).toEqual([true, null, null, 'saved']);
});
