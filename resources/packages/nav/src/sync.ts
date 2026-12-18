import { __ } from '@wordpress/i18n';
import type { Datacore, DatacoreRepositories } from '@helm/datacore';
import { ErrorCode, HelmError } from '@helm/errors';
import { LinkRel } from '@helm/types';
import type { ApiNodeResponse, NavNode, Star, UserEdge } from '@helm/types';
import {
	fetchAllEdges,
	fetchEdgesByIds,
	fetchEdgeFreshness,
	getLastDiscoveredFromEdges,
} from './fetch-edges';
import { fetchAllNodes, fetchNodesByIds } from './fetch-nodes';
import type { SyncResult } from './store/types';

export const META_CATALOG_DIGEST = 'cache.catalog_digest';
export const META_CATALOG_ORIGIN = 'cache.catalog_origin';
export const META_SYNCED_AT = 'cache.synced_at';
export const META_NODE_COUNT = 'cache.node_count';
export const META_STAR_COUNT = 'cache.star_count';
export const META_WAYPOINT_COUNT = 'cache.waypoint_count';
export const META_EDGE_COUNT = 'cache.edge_count';
export const META_EDGE_LAST_DISCOVERED = 'cache.edge_last_discovered';

export interface EdgeSyncResult {
	refreshed: boolean;
	edges: number;
	lastDiscovered: string;
}

interface SyncOptions {
	origin?: string;
	reset?: boolean;
	assertCurrent?: () => void;
}

/**
 * Explicit REST refresh and fallback for an unavailable catalog.
 */
export async function syncNodes(
	datacore: Datacore,
	options: SyncOptions & { edges?: UserEdge[] } = {}
): Promise<SyncResult> {
	const [apiNodes, userEdges] = await Promise.all([
		fetchAllNodes(),
		options.edges ?? fetchAllEdges(),
	]);
	return replaceNavigation(
		datacore,
		splitNodes(apiNodes),
		userEdges,
		options
	);
}

function requireEndpoints(edges: UserEdge[], nodes: NavNode[]) {
	const known = new Set(nodes.map(({ id }) => id));
	const ids = new Set(
		edges.flatMap((edge) => [edge.node_a_id, edge.node_b_id])
	);
	const missing = [...ids].filter((id) => !known.has(id));
	if (missing.length) {
		throw new HelmError(
			ErrorCode.CacheFetchFailed,
			__('Could not load all the nodes on your routes.', 'helm'),
			{ isSafe: true, data: { missing } }
		);
	}
}

export async function fetchDiscoveries() {
	return splitNodes(await fetchAllNodes('hidden'));
}

function splitNodes(rows: ApiNodeResponse[]) {
	return {
		nodes: rows.map(toNavNode),
		stars: rows.flatMap((node) => node._embedded?.[LinkRel.Stars] ?? []),
	};
}

export async function replaceNavigation(
	datacore: Datacore,
	{ nodes, stars }: { nodes: NavNode[]; stars: Star[] },
	userEdges: UserEdge[] | null,
	{ origin, reset, assertCurrent, digest }: SyncOptions & { digest?: string }
): Promise<SyncResult> {
	const edges = userEdges ?? (await datacore.getUserEdges());
	requireEndpoints(edges, nodes);
	const syncedAt = new Date().toISOString();
	assertCurrent?.();

	try {
		return await datacore.transaction(async (tx) => {
			if (reset) {
				await tx.resetNavigation();
			} else {
				await tx.clearStars();
				await tx.clearNodes();
			}

			await tx.insertNodes(nodes);
			await tx.insertStars(stars);
			if (userEdges) {
				await replaceUserEdges(tx, userEdges);
			}
			const counts = await saveNodeCounts(tx);
			await tx.setMeta(META_SYNCED_AT, syncedAt);
			const hidden = new Set(
				nodes.filter(isHidden).map((node) => node.id)
			);
			const publicStars = stars.filter(
				(star) => !hidden.has(star.node_id)
			).length;
			await tx.setMeta(META_STAR_COUNT, String(publicStars));
			await tx.setMeta(META_CATALOG_DIGEST, digest ?? '');
			if (origin) {
				await tx.setMeta(META_CATALOG_ORIGIN, origin);
			}
			assertCurrent?.();
			return {
				...counts,
				origin,
				digest,
				stars: publicStars,
				edges: edges.length,
				syncedAt,
			};
		});
	} catch (error) {
		if (HelmError.is(error)) {
			throw error;
		}
		throw HelmError.safe(
			ErrorCode.CacheSyncFailed,
			__('Failed to write navigation data to the local cache.', 'helm'),
			error
		);
	}
}

async function saveNodeCounts(tx: DatacoreRepositories) {
	const counts = await tx.getNodeCounts();
	await tx.setMeta(META_NODE_COUNT, String(counts.nodes));
	await tx.setMeta(META_WAYPOINT_COUNT, String(counts.waypoints));
	return counts;
}

async function replaceUserEdges(tx: DatacoreRepositories, edges: UserEdge[]) {
	await tx.clearUserEdges();
	await tx.insertUserEdges(edges);
	await tx.setMeta(META_EDGE_COUNT, String(edges.length));
	await tx.setMeta(
		META_EDGE_LAST_DISCOVERED,
		getLastDiscoveredFromEdges(edges)
	);
}

// REST rows and older cache entries use MySQL UTC. The HEAD response
// represents the same second as ISO 8601 with an explicit UTC offset.
function discoveryTime(value: string): string {
	return value.replace(' ', 'T').replace(/(?:Z|\+00:00)$/, '');
}

/**
 * A null update means this pilot's persisted routes are still current.
 */
export async function readEdgeUpdate(datacore: Datacore) {
	const [count, lastDiscovered] = await Promise.all([
		datacore.getMeta(META_EDGE_COUNT),
		datacore.getMeta(META_EDGE_LAST_DISCOVERED),
	]);
	if (count !== null && lastDiscovered !== null) {
		const [server, cached] = await Promise.all([
			fetchEdgeFreshness(),
			datacore.getUserEdges(),
		]);
		if (
			cached.length === server.count &&
			Number(count) === server.count &&
			discoveryTime(lastDiscovered) ===
				discoveryTime(server.lastDiscovered)
		) {
			return {
				update: null,
				cached,
				edges: Number(count),
				lastDiscovered,
			};
		}
	}
	return fetchEdgeUpdate();
}

async function fetchEdgeUpdate() {
	const update = await fetchAllEdges();
	return {
		update,
		edges: update.length,
		lastDiscovered: getLastDiscoveredFromEdges(update),
	};
}

/**
 * Refresh private nodes independently and reuse routes when their freshness matches.
 */
export async function syncUserEdgesIfStale(
	datacore: Datacore,
	assertCurrent?: () => void
): Promise<EdgeSyncResult> {
	const [edges, discoveries] = await Promise.all([
		readEdgeUpdate(datacore),
		fetchDiscoveries(),
	]);
	return applyEdgeUpdate(datacore, edges, discoveries, assertCurrent);
}

async function applyEdgeUpdate(
	datacore: Datacore,
	snapshot: Awaited<ReturnType<typeof readEdgeUpdate>>,
	discoveries: Awaited<ReturnType<typeof fetchDiscoveries>>,
	assertCurrent?: () => void
): Promise<EdgeSyncResult> {
	const { update, edges, lastDiscovered } = snapshot;
	const routes = snapshot.update ?? snapshot.cached;
	const ids = [
		...new Set(routes.flatMap((edge) => [edge.node_a_id, edge.node_b_id])),
	];
	const [stored, previous] = await Promise.all([
		datacore.getNodes(ids),
		datacore.getPrivateNodes(),
	]);
	const { nodes, stars } = discoveries;
	requireEndpoints(routes, [
		...stored.filter((node) => !isHidden(node)),
		...nodes,
	]);
	assertCurrent?.();
	// An unchanged system can lose its last star without losing its routes.
	if (
		!update &&
		!stars.length &&
		JSON.stringify(previous) === JSON.stringify(nodes) &&
		!(await datacore.hasPrivateStars())
	) {
		return { refreshed: false, edges, lastDiscovered };
	}

	try {
		await datacore.transaction(async (tx) => {
			await tx.clearPrivateNodes();
			await tx.insertNodes(nodes);
			if (stars.length) {
				await tx.insertStars(stars);
			}
			await saveNodeCounts(tx);
			if (update) {
				await replaceUserEdges(tx, update);
			}
			assertCurrent?.();
		});
	} catch (error) {
		if (HelmError.is(error)) {
			throw error;
		}

		throw HelmError.safe(
			ErrorCode.CacheSyncFailed,
			__('Failed to write edge data to the local cache.', 'helm'),
			error
		);
	}

	return {
		refreshed: true,
		edges,
		lastDiscovered,
	};
}

/**
 * Reconcile specific discovered user edges into datacore.
 *
 * This is the targeted scan-discovery path. The server endpoint remains
 * canonical and user-scoped, so undiscovered or unauthorized edge IDs simply
 * do not come back.
 *
 * @internal
 */
export async function syncUserEdgesByIds(
	datacore: Datacore,
	edgeIds: number[],
	assertCurrent?: () => void
): Promise<EdgeSyncResult> {
	return datacore.withSyncLock(() =>
		reconcileEdges(datacore, edgeIds, assertCurrent)
	);
}

async function reconcileEdges(
	datacore: Datacore,
	edgeIds: number[],
	assertCurrent?: () => void
): Promise<EdgeSyncResult> {
	assertCurrent?.();
	const { edges: userEdges, freshness } = await fetchEdgesByIds(edgeIds);
	const { nodes, stars } = await fetchMissingEdgeNodes(datacore, userEdges);
	assertCurrent?.();

	let count: number;
	try {
		count = await datacore.transaction(async (tx) => {
			if (nodes.length) {
				await tx.insertNodes(nodes);
				if (stars.length) {
					await tx.insertStars(stars);
				}
				await saveNodeCounts(tx);
			}
			await tx.insertUserEdges(userEdges);
			const stored = await tx.countUserEdges();
			await tx.setMeta(META_EDGE_COUNT, String(stored));
			await tx.setMeta(
				META_EDGE_LAST_DISCOVERED,
				stored === freshness.count ? freshness.lastDiscovered : ''
			);
			assertCurrent?.();
			return stored;
		});
	} catch (error) {
		if (HelmError.is(error)) {
			throw error;
		}

		throw HelmError.safe(
			ErrorCode.CacheSyncFailed,
			__('Failed to write edge data to the local cache.', 'helm'),
			error
		);
	}

	// The server total includes discoveries this tab may have missed.
	// Keep the committed routes usable even if recovery fails.
	if (count !== freshness.count) {
		assertCurrent?.();
		return applyEdgeUpdate(
			datacore,
			await fetchEdgeUpdate(),
			await fetchDiscoveries(),
			assertCurrent
		);
	}

	return {
		refreshed: userEdges.length > 0,
		edges: count,
		lastDiscovered: freshness.lastDiscovered,
	};
}

function isHidden(node: NavNode) {
	return (
		node.visibility === 'hidden' ||
		(!node.visibility && node.type !== 'system')
	);
}

async function fetchMissingEdgeNodes(datacore: Datacore, edges: UserEdge[]) {
	const ids = [
		...new Set(edges.flatMap((edge) => [edge.node_a_id, edge.node_b_id])),
	];
	if (!ids.length) {
		return splitNodes([]);
	}
	const known = new Set(
		(await datacore.getNodes(ids)).map((node) => node.id)
	);
	return fetchRouteNodes(ids.filter((id) => !known.has(id)));
}

export async function fetchRouteNodes(missing: number[]) {
	if (!missing.length) {
		return splitNodes([]);
	}

	const fetched = await fetchNodesByIds(missing);
	const received = new Set(fetched.map((node) => node.id));
	const unresolved = missing.filter((id) => !received.has(id));
	if (fetched.length !== missing.length || unresolved.length) {
		throw new HelmError(
			ErrorCode.CacheFetchFailed,
			__('Could not load all the nodes on your routes.', 'helm'),
			{
				isSafe: true,
				data: { missing: unresolved },
			}
		);
	}
	return splitNodes(fetched);
}

function toNavNode(apiNode: ApiNodeResponse): NavNode {
	return {
		id: apiNode.id,
		type: apiNode.type,
		...(apiNode.visibility && { visibility: apiNode.visibility }),
		x: apiNode.x,
		y: apiNode.y,
		z: apiNode.z,
		created_at: apiNode.created_at,
	};
}
