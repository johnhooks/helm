import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import type { Datacore } from '@helm/datacore';
import { ErrorCode, HelmError } from '@helm/errors';
import { log } from '@helm/logger';
import { decodeCatalog, validateCatalogManifest } from './catalog';
import { fetchAllEdges } from './fetch-edges';
import {
	META_CATALOG_DIGEST,
	META_CATALOG_ORIGIN,
	META_EDGE_COUNT,
	META_NODE_COUNT,
	META_STAR_COUNT,
	META_SYNCED_AT,
	META_WAYPOINT_COUNT,
	readEdgeUpdate,
	replaceNavigation,
	syncNodes,
	syncUserEdgesIfStale,
} from './sync';
import type { SyncResult } from './store/types';

type Manifest = NonNullable<HelmSettings['starCatalog']>;

async function downloadCatalog(manifest: Manifest) {
	let stage = 'download';
	try {
		const response = await apiFetch({
			url: manifest.url,
			parse: false as const,
		});
		stage = 'decode';
		return await decodeCatalog(response, manifest);
	} catch (cause) {
		log.error('nav.catalog_failed', {
			stage,
			error: await HelmError.asyncFrom(cause),
		});
		return null;
	}
}

/**
 * Read browser metadata without fetching navigation data or changing the cache.
 */
export async function readNavigationCache(
	dc: Pick<Datacore, 'getMeta'>
): Promise<SyncResult | null> {
	const [syncedAt, origin, digest, nodes, stars, waypoints, edges] =
		await Promise.all([
			dc.getMeta(META_SYNCED_AT),
			dc.getMeta(META_CATALOG_ORIGIN),
			dc.getMeta(META_CATALOG_DIGEST),
			dc.getMeta(META_NODE_COUNT),
			dc.getMeta(META_STAR_COUNT),
			dc.getMeta(META_WAYPOINT_COUNT),
			dc.getMeta(META_EDGE_COUNT),
		]);

	if (!syncedAt) {
		return null;
	}
	return {
		syncedAt,
		origin,
		digest,
		nodes: Number(nodes),
		stars: Number(stars),
		waypoints: Number(waypoints),
		edges: Number(edges),
	};
}

/**
 * Bootstrap shared stars independently of the current pilot's discoveries.
 * A missing manifest is normal on sites without a persistent object cache.
 */
export function loadNavigation(
	dc: Datacore,
	manifest: HelmSettings['starCatalog'],
	options: { force?: boolean; assertCurrent?: () => void } = {}
): Promise<SyncResult> {
	// Recheck the digest after waiting for a competing download.
	return dc.withSyncLock(() => loadSnapshot(dc, manifest, options));
}

async function loadSnapshot(
	dc: Datacore,
	manifest: HelmSettings['starCatalog'],
	{
		force = false,
		assertCurrent,
	}: { force?: boolean; assertCurrent?: () => void } = {}
): Promise<SyncResult> {
	const fallback = { scope: 'system' as const, assertCurrent };
	const cached = await readNavigationCache(dc);

	if (manifest) {
		try {
			validateCatalogManifest(manifest);
			if (
				typeof manifest.origin !== 'string' ||
				!manifest.origin ||
				typeof manifest.url !== 'string' ||
				new URL(manifest.url).origin !== window.location.origin
			) {
				throw new HelmError(
					ErrorCode.CacheInvalidCatalog,
					__('Invalid star catalog location.', 'helm')
				);
			}
		} catch (cause) {
			log.error('nav.catalog_failed', {
				stage: 'manifest',
				error: await HelmError.asyncFrom(cause),
			});
			return syncNodes(dc, fallback);
		}
	}

	const reset =
		!!cached?.origin && !!manifest && cached.origin !== manifest.origin;
	if (
		!force &&
		cached &&
		(manifest
			? cached.origin === manifest.origin &&
			  cached.digest === manifest.sha256
			: !cached.digest)
	) {
		const edgeSync = await syncUserEdgesIfStale(dc, assertCurrent);
		if (edgeSync.refreshed) {
			const counts = await dc.getNodeCounts();
			return { ...cached, ...counts, edges: edgeSync.edges };
		}
		return cached;
	}
	if (!manifest) {
		return syncNodes(dc, fallback);
	}

	const options = { ...fallback, origin: manifest.origin, reset };
	const [catalog, edges] = await Promise.all([
		downloadCatalog(manifest),
		reset || force
			? fetchAllEdges()
			: readEdgeUpdate(dc).then((result) => result.update),
	]);
	assertCurrent?.();
	if (!catalog) {
		return syncNodes(dc, {
			...options,
			edges: edges ?? (await dc.getUserEdges()),
		});
	}
	return replaceNavigation(dc, catalog, edges, {
		...options,
		digest: manifest.sha256,
	});
}
