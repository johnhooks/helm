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
	META_STAR_COUNT,
	META_SYNCED_AT,
	fetchDiscoveries,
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
 * Count this pilot's stored routes even if a previous sync saved a stale total.
 */
export async function readNavigationCache(
	dc: Pick<Datacore, 'getMeta' | 'countUserEdges' | 'getNodeCounts'>
): Promise<SyncResult | null> {
	const [syncedAt, origin, digest, counts, stars, edges] = await Promise.all([
		dc.getMeta(META_SYNCED_AT),
		dc.getMeta(META_CATALOG_ORIGIN),
		dc.getMeta(META_CATALOG_DIGEST),
		dc.getNodeCounts(),
		dc.getMeta(META_STAR_COUNT),
		dc.countUserEdges(),
	]);

	if (!syncedAt) {
		return null;
	}
	return {
		syncedAt,
		origin,
		digest,
		...counts,
		stars: Number(stars),
		edges,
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
	const fallback = { assertCurrent };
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
	const [catalog, edges, discoveries] = await Promise.all([
		downloadCatalog(manifest),
		reset || force
			? fetchAllEdges()
			: readEdgeUpdate(dc).then((result) => result.update),
		fetchDiscoveries(),
	]);
	assertCurrent?.();
	if (!catalog) {
		return syncNodes(dc, {
			...options,
			edges: edges ?? (await dc.getUserEdges()),
		});
	}
	return replaceNavigation(
		dc,
		{
			nodes: [...catalog.nodes, ...discoveries.nodes],
			stars: [...catalog.stars, ...discoveries.stars],
		},
		edges,
		{
			...options,
			digest: manifest.sha256,
		}
	);
}
