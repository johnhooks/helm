import 'fake-indexeddb/auto';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Database, createDatabase, openDatabase, request } from './db';
import { createMetaRepository } from './meta';
import { createUserEdgesRepository } from './user-edges';

let connection: IDBDatabase;
let database: Database;

async function insertNode(id: number, type = 'waypoint') {
	await database.write((tx) =>
		request(
			tx
				.objectStore('nodes')
				.add({ id, type, x: id, y: 0, z: 0, created_at: null })
		)
	);
}

beforeEach(async () => {
	connection = await openDatabase('edge-tests', vi.fn());
	database = createDatabase(connection, 7, vi.fn());
	await Promise.all([
		insertNode(1, 'system'),
		insertNode(2, 'system'),
		insertNode(3, 'system'),
		insertNode(4),
	]);
});

afterEach(async () => {
	connection.close();
	await request(indexedDB.deleteDatabase('edge-tests'));
	vi.restoreAllMocks();
});

describe('createUserEdgesRepository', () => {
	it('shares the catalog but isolates discovery freshness across account switches', async () => {
		const alice = createMetaRepository(database, 7);
		const bob = createMetaRepository(database, 8);
		await alice.setMeta('cache.synced_at', 'catalog');
		expect(await alice.getMeta('cache.edge_count')).toBeNull();
		await alice.setMeta('cache.edge_count', '2');
		await alice.setMeta('cache.edge_last_discovered', 'yesterday');

		expect(await bob.getMeta('cache.synced_at')).toBe('catalog');
		expect(await bob.getMeta('cache.edge_count')).toBeNull();
		expect(await bob.getMeta('cache.edge_last_discovered')).toBeNull();
		await bob.setMeta('cache.edge_count', '1');
		await bob.setMeta('cache.edge_last_discovered', 'today');

		const returning = createMetaRepository(database, 7);
		expect(await returning.getMeta('cache.edge_count')).toBe('2');
		expect(await returning.getMeta('cache.edge_last_discovered')).toBe(
			'yesterday'
		);
	});

	it('upsert is idempotent for the same user and edge id', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await repo.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});
		await repo.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 2.0,
			discovered_at: '2026-04-21T00:00:00+00:00',
		});

		expect(await repo.getUserEdges()).toEqual([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 2,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
		]);
	});

	it('allows two users to cache the same edge id independently', async () => {
		const userA = createUserEdgesRepository(database, 7);
		const userB = createUserEdgesRepository(database, 8);

		await userA.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});
		await userB.insertUserEdge({
			id: 99,
			node_a_id: 2,
			node_b_id: 3,
			distance: 2.5,
			discovered_at: '2026-04-21T00:00:00+00:00',
		});

		expect(await userA.getUserEdges()).toMatchObject([
			{ id: 99, node_a_id: 1, node_b_id: 2 },
		]);
		expect(await userB.getUserEdges()).toMatchObject([
			{ id: 99, node_a_id: 2, node_b_id: 3 },
		]);
	});

	it('clearUserEdges only removes rows for the current user', async () => {
		const userA = createUserEdgesRepository(database, 7);
		const userB = createUserEdgesRepository(database, 8);

		await userA.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});
		await userB.insertUserEdge({
			id: 100,
			node_a_id: 2,
			node_b_id: 3,
			distance: 2.5,
			discovered_at: '2026-04-21T00:00:00+00:00',
		});

		await userA.clearUserEdges();

		expect(await userA.getUserEdges()).toEqual([]);
		expect(await userB.getUserEdges()).toMatchObject([{ id: 100 }]);
	});

	it('node-based queries only return rows for the current user', async () => {
		const userA = createUserEdgesRepository(database, 7);
		const userB = createUserEdgesRepository(database, 8);

		await userA.insertUserEdges([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1.5,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 3,
				node_b_id: 1,
				distance: 2.5,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
		]);
		await userB.insertUserEdge({
			id: 101,
			node_a_id: 1,
			node_b_id: 4,
			distance: 3.5,
			discovered_at: '2026-04-22T00:00:00+00:00',
		});

		await expect(userA.getUserEdgesAtNode(1)).resolves.toEqual([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1.5,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 3,
				node_b_id: 1,
				distance: 2.5,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
		]);
		await expect(userA.hasUserEdgesAtNode(4)).resolves.toBe(false);
		await expect(userB.hasUserEdgesAtNode(4)).resolves.toBe(true);
	});

	it('getUserEdges returns every edge for the current user in discovery order', async () => {
		const userA = createUserEdgesRepository(database, 7);
		const userB = createUserEdgesRepository(database, 8);

		await userA.insertUserEdges([
			{
				id: 100,
				node_a_id: 2,
				node_b_id: 3,
				distance: 2,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
		]);
		await userB.insertUserEdge({
			id: 101,
			node_a_id: 3,
			node_b_id: 4,
			distance: 3,
			discovered_at: '2026-04-19T00:00:00+00:00',
		});

		await expect(userA.getUserEdges()).resolves.toEqual([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 2,
				node_b_id: 3,
				distance: 2,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
		]);
	});

	it('getConnectedNodeIds de-duplicates and orders results', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await repo.insertUserEdges([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1.5,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 3,
				node_b_id: 1,
				distance: 2.5,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
			{
				id: 101,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1.5,
				discovered_at: '2026-04-22T00:00:00+00:00',
			},
		]);

		await expect(repo.getConnectedNodeIds(1)).resolves.toEqual([2, 3]);
	});

	it('hasDirectEdgeBetween matches either edge direction for the current user', async () => {
		const userA = createUserEdgesRepository(database, 7);
		const userB = createUserEdgesRepository(database, 8);

		await userA.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});
		await userB.insertUserEdge({
			id: 100,
			node_a_id: 3,
			node_b_id: 4,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});

		await expect(userA.hasDirectEdgeBetween(1, 2)).resolves.toBe(true);
		await expect(userA.hasDirectEdgeBetween(2, 1)).resolves.toBe(true);
		await expect(userA.hasDirectEdgeBetween(3, 4)).resolves.toBe(false);
	});

	it('findKnownPath returns origin-only result when origin equals target', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await expect(repo.findKnownPath(1, 1)).resolves.toEqual({
			reachable: true,
			direct: false,
			nodeIds: [1],
			edgeIds: [],
			totalDistance: 0,
			nextNodeId: null,
		});
	});

	it('findKnownPath returns a direct path for adjacent nodes', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await repo.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});

		await expect(repo.findKnownPath(1, 2)).resolves.toEqual({
			reachable: true,
			direct: true,
			nodeIds: [1, 2],
			edgeIds: [99],
			totalDistance: 1.5,
			nextNodeId: 2,
		});
	});

	it('findKnownPath returns an indirect path through waypoint and system nodes', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await repo.insertUserEdges([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 4,
				distance: 1.5,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 4,
				node_b_id: 2,
				distance: 2.5,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
			{
				id: 101,
				node_a_id: 2,
				node_b_id: 3,
				distance: 3.5,
				discovered_at: '2026-04-22T00:00:00+00:00',
			},
		]);

		await expect(repo.findKnownPath(1, 3)).resolves.toEqual({
			reachable: true,
			direct: false,
			nodeIds: [1, 4, 2, 3],
			edgeIds: [99, 100, 101],
			totalDistance: 7.5,
			nextNodeId: 4,
		});
	});

	it('findKnownPath returns no-path result when the target is unreachable', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await repo.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1.5,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});

		await expect(repo.findKnownPath(1, 4)).resolves.toEqual({
			reachable: false,
			direct: false,
			nodeIds: [],
			edgeIds: [],
			totalDistance: 0,
			nextNodeId: null,
		});
	});

	it('findKnownPath handles cycles without revisiting forever', async () => {
		const repo = createUserEdgesRepository(database, 7);

		await repo.insertUserEdges([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 2,
				node_b_id: 3,
				distance: 1,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
			{
				id: 101,
				node_a_id: 3,
				node_b_id: 1,
				distance: 1,
				discovered_at: '2026-04-22T00:00:00+00:00',
			},
			{
				id: 102,
				node_a_id: 3,
				node_b_id: 4,
				distance: 1,
				discovered_at: '2026-04-23T00:00:00+00:00',
			},
		]);

		await expect(repo.findKnownPath(1, 4)).resolves.toEqual({
			reachable: true,
			direct: false,
			nodeIds: [1, 3, 4],
			edgeIds: [101, 102],
			totalDistance: 2,
			nextNodeId: 3,
		});
	});

	it('findKnownPath chooses the shortest path by distance instead of hop count', async () => {
		const repo = createUserEdgesRepository(database, 7);
		await insertNode(5);

		await repo.insertUserEdges([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 3,
				distance: 10,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 1,
				node_b_id: 2,
				distance: 2,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
			{
				id: 101,
				node_a_id: 2,
				node_b_id: 5,
				distance: 2,
				discovered_at: '2026-04-22T00:00:00+00:00',
			},
			{
				id: 102,
				node_a_id: 5,
				node_b_id: 3,
				distance: 2,
				discovered_at: '2026-04-23T00:00:00+00:00',
			},
		]);

		await expect(repo.findKnownPath(1, 3)).resolves.toEqual({
			reachable: true,
			direct: false,
			nodeIds: [1, 2, 5, 3],
			edgeIds: [100, 101, 102],
			totalDistance: 6,
			nextNodeId: 2,
		});
	});

	it('findKnownPath only uses edges for the current user', async () => {
		const userA = createUserEdgesRepository(database, 7);
		const userB = createUserEdgesRepository(database, 8);

		await userA.insertUserEdge({
			id: 99,
			node_a_id: 1,
			node_b_id: 2,
			distance: 1,
			discovered_at: '2026-04-20T00:00:00+00:00',
		});
		await userB.insertUserEdge({
			id: 100,
			node_a_id: 2,
			node_b_id: 3,
			distance: 1,
			discovered_at: '2026-04-21T00:00:00+00:00',
		});

		await expect(userA.findKnownPath(1, 3)).resolves.toEqual({
			reachable: false,
			direct: false,
			nodeIds: [],
			edgeIds: [],
			totalDistance: 0,
			nextNodeId: null,
		});
	});

	it('findKnownPath expands adjacent edges lazily and does not load unrelated chart components', async () => {
		const repo = createUserEdgesRepository(database, 7);
		const lookups = vi.spyOn(IDBIndex.prototype, 'getAll');
		const scan = vi.spyOn(IDBObjectStore.prototype, 'getAll');

		await repo.insertUserEdges([
			{
				id: 99,
				node_a_id: 1,
				node_b_id: 2,
				distance: 1,
				discovered_at: '2026-04-20T00:00:00+00:00',
			},
			{
				id: 100,
				node_a_id: 3,
				node_b_id: 4,
				distance: 1,
				discovered_at: '2026-04-21T00:00:00+00:00',
			},
		]);

		await expect(repo.findKnownPath(1, 2)).resolves.toMatchObject({
			reachable: true,
			nodeIds: [1, 2],
			edgeIds: [99],
		});
		expect(lookups).toHaveBeenCalledTimes(2);
		expect(lookups.mock.calls.map(([key]) => key)).toEqual([
			[7, 1],
			[7, 1],
		]);
		expect(scan).not.toHaveBeenCalled();
	});
});
