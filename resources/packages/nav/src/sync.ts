import { __ } from '@wordpress/i18n';
import type { Datacore } from '@helm/datacore';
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
	scope?: 'system' | 'all';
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
		fetchAllNodes(options.scope === 'system' ? 'system' : undefined),
		options.edges ?? fetchAllEdges(),
	]);
	const nodes = apiNodes.map(toNavNode);
	const stars = apiNodes.flatMap(
		(node) => node._embedded?.[LinkRel.Stars] ?? []
	);
	return replaceNavigation(datacore, { nodes, stars }, userEdges, options);
}

/**
 * Resolve endpoints before opening the savepoint. Keep waypoint rows
 * when replacing the shared sky, including on the REST fallback path.
 */
export async function replaceNavigation(
	datacore: Datacore,
	{ nodes, stars }: { nodes: NavNode[]; stars: Star[] },
	userEdges: UserEdge[] | null,
	{
		origin,
		reset,
		assertCurrent,
		digest,
		scope,
	}: SyncOptions & { digest?: string }
): Promise<SyncResult> {
	const edges = userEdges ?? (await datacore.getUserEdges());
	const missing =
		scope === 'system'
			? await fetchMissingEdgeNodes(
					datacore,
					edges,
					new Set(nodes.map((node) => node.id)),
					reset
			  )
			: [];
	const syncedAt = new Date().toISOString();
	assertCurrent?.();

	try {
		return await datacore.transaction(async () => {
			if (reset) {
				await datacore.resetNavigation();
			} else {
				await datacore.clearStars();
				if (scope === 'system') {
					await datacore.clearSystems();
				} else {
					await datacore.clearNodes();
				}
			}

			await datacore.insertNodes(nodes);
			await datacore.insertStars(stars);
			if (missing.length) {
				await datacore.insertNodes(missing);
			}
			if (userEdges) {
				await replaceUserEdges(datacore, userEdges);
			}
			const counts = await saveNodeCounts(datacore);
			await datacore.setMeta(META_SYNCED_AT, syncedAt);
			await datacore.setMeta(META_STAR_COUNT, String(stars.length));
			await datacore.setMeta(META_CATALOG_DIGEST, digest ?? '');
			if (origin) {
				await datacore.setMeta(META_CATALOG_ORIGIN, origin);
			}
			assertCurrent?.();
			return {
				...counts,
				origin,
				digest,
				stars: stars.length,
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

async function saveNodeCounts(datacore: Datacore) {
	const counts = await datacore.getNodeCounts();
	await datacore.setMeta(META_NODE_COUNT, String(counts.nodes));
	await datacore.setMeta(META_WAYPOINT_COUNT, String(counts.waypoints));
	return counts;
}

async function replaceUserEdges(datacore: Datacore, edges: UserEdge[]) {
	await datacore.clearUserEdges();
	await datacore.insertUserEdges(edges);
	await datacore.setMeta(META_EDGE_COUNT, String(edges.length));
	await datacore.setMeta(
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
	const update = await fetchAllEdges();
	return {
		update,
		edges: update.length,
		lastDiscovered: getLastDiscoveredFromEdges(update),
	};
}

/**
 * Refresh user edges only when server freshness differs from local metadata.
 */
export async function syncUserEdgesIfStale(
	datacore: Datacore,
	assertCurrent?: () => void
): Promise<EdgeSyncResult> {
	const { update, cached, edges, lastDiscovered } =
		await readEdgeUpdate(datacore);
	const missingNodes = await fetchMissingEdgeNodes(
		datacore,
		update ?? cached
	);
	if (!update && !missingNodes.length) {
		return { refreshed: false, edges, lastDiscovered };
	}

	assertCurrent?.();
	try {
		await datacore.transaction(async () => {
			if (missingNodes.length) {
				await datacore.insertNodes(missingNodes);
				await saveNodeCounts(datacore);
			}
			if (update) {
				await replaceUserEdges(datacore, update);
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
	edgeIds: number[]
): Promise<EdgeSyncResult> {
	const { edges: userEdges, freshness } = await fetchEdgesByIds(edgeIds);
	const missingNodes = await fetchMissingEdgeNodes(datacore, userEdges);

	try {
		await datacore.transaction(async () => {
			if (missingNodes.length) {
				await datacore.insertNodes(missingNodes);
				await saveNodeCounts(datacore);
			}
			await datacore.insertUserEdges(userEdges);
			await datacore.setMeta(META_EDGE_COUNT, String(freshness.count));
			await datacore.setMeta(
				META_EDGE_LAST_DISCOVERED,
				freshness.lastDiscovered
			);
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
		refreshed: userEdges.length > 0,
		edges: freshness.count,
		lastDiscovered: freshness.lastDiscovered,
	};
}

async function fetchMissingEdgeNodes(
	datacore: Datacore,
	edges: UserEdge[],
	systems?: Set<number>,
	reset = false
): Promise<NavNode[]> {
	const ids = [
		...new Set(edges.flatMap((edge) => [edge.node_a_id, edge.node_b_id])),
	].filter((id) => !systems?.has(id));
	if (!ids.length) {
		return [];
	}
	const cached = reset ? [] : await datacore.getNodes(ids);
	const known = new Set(
		cached
			.filter((node) => !systems || node.type === 'waypoint')
			.map((node) => node.id)
	);
	return fetchRouteNodes(ids.filter((id) => !known.has(id)));
}

export async function fetchRouteNodes(missing: number[]): Promise<NavNode[]> {
	if (!missing.length) {
		return [];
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
	return fetched.map(toNavNode);
}

function toNavNode(apiNode: ApiNodeResponse): NavNode {
	return {
		id: apiNode.id,
		type: apiNode.type,
		x: apiNode.x,
		y: apiNode.y,
		z: apiNode.z,
		created_at: apiNode.created_at,
	};
}
