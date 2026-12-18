import 'fake-indexeddb/auto';
import { afterEach, expect, it, vi } from 'vitest';
import { ErrorCode } from '@helm/errors';
import { createDatacore } from './client';

afterEach(() => {
	vi.restoreAllMocks();
	vi.unstubAllGlobals();
});

it('reports an unavailable browser API', async () => {
	vi.stubGlobal('indexedDB', undefined);
	await expect(createDatacore({ userId: 1 })).rejects.toMatchObject({
		message: ErrorCode.DatacoreUnsupported,
		isSafe: true,
	});
});

it('keeps the cause of a denied open', async () => {
	const failure = new DOMException('access denied', 'SecurityError');
	vi.spyOn(indexedDB, 'open').mockImplementationOnce(() => {
		throw failure;
	});
	await expect(createDatacore({ userId: 1 })).rejects.toMatchObject({
		message: ErrorCode.DatacoreOpenFailed,
		cause: failure,
		isSafe: true,
	});
});

it('isolates Origins and persists records after closing and reopening', async () => {
	const a = await createDatacore({ namespace: 'a', userId: 5 });
	const b = await createDatacore({ namespace: 'b', userId: 5 });
	await a.setMeta('cache.edge_count', '1');
	await a.setMeta('catalog', 'alpha');
	await a.close();
	await expect(a.getMeta('catalog')).rejects.toThrow();
	const next = await createDatacore({ namespace: 'a', userId: 5 });
	expect(await next.getMeta('catalog')).toBe('alpha');
	expect(await next.getMeta('cache.edge_count')).toBe('1');
	expect(await b.getMeta('catalog')).toBeNull();
	expect(await b.getMeta('cache.edge_count')).toBeNull();
	await Promise.all([next.close(), b.close()]);
});

it('rolls back the entire failed bulk operation in a transaction', async () => {
	const dc = await createDatacore({ userId: 1 });
	const node = { id: 1, type: 'system', x: 1, y: 0, z: 0, created_at: null };
	await dc.insertNode(node);
	await expect(
		dc.transaction(async (tx) => {
			await tx.insertNodes([{ ...node, id: 2 }, node]);
		})
	).rejects.toThrow();
	expect(await dc.getNode(1)).toEqual(node);
	expect(await dc.getNode(2)).toBeNull();
	await dc.close();
});

it('shares systems while scoping waypoints, linked stars and revisions to a pilot', async () => {
	const namespace = 'pilot-discoveries';
	const a = await createDatacore({ namespace, userId: 7 });
	const b = await createDatacore({ namespace, userId: 8 });
	const sol = { id: 1, type: 'system', x: 0, y: 0, z: 0, created_at: null };
	const w = { ...sol, id: 2, type: 'waypoint' };
	const isolated = { ...sol, id: 3, visibility: 'hidden' as const };
	const updates = vi.fn();
	try {
		await a.insertNode(sol);
		b.observe(
			(reader) => reader.getPrivateNodes(),
			updates,
			(cause) => {
				throw cause;
			}
		);
		await vi.waitFor(() => expect(updates).toHaveBeenCalledTimes(1));
		await a.transaction(async (tx) => {
			await tx.insertNodes([w, isolated]);
			await tx.setMeta('cache.node_count', '3');
			await tx.setMeta('cache.waypoint_count', '1');
		});
		expect(await b.getNodes([1, 2, 3])).toEqual([sol]);
		expect(await b.getMeta('cache.node_count')).toBeNull();
		expect(await b.getMeta('cache.waypoint_count')).toBeNull();
		expect(await b.getNodeCounts()).toEqual({ nodes: 1, waypoints: 0 });
		expect(updates).toHaveBeenCalledTimes(1);
		await b.insertNodes([w, { ...w, id: 4 }]);
		expect(await a.getPrivateNodes()).toEqual([w, isolated]);
		await a.clearPrivateNodes();
		expect(await a.getNode(2)).toBeNull();
		expect(await b.getPrivateNodes()).toEqual([w, { ...w, id: 4 }]);
		expect(await b.getNodeCounts()).toEqual({ nodes: 3, waypoints: 2 });
	} finally {
		await Promise.all([a.close(), b.close()]);
	}
});
