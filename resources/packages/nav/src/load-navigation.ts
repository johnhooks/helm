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
 * Bootstrap shared stars independently of the current pilot's discoveries.
 * A missing manifest is normal on sites without a persistent object cache.
 */
export async function loadNavigation(
	dc: Datacore,
	manifest: HelmSettings['starCatalog'],
	assertCurrent?: () => void
): Promise<SyncResult> {
	const fallback = { scope: 'system' as const, assertCurrent };
	const [origin, digest, syncedAt] = await Promise.all([
		dc.getMeta(META_CATALOG_ORIGIN),
		dc.getMeta(META_CATALOG_DIGEST),
		dc.getMeta(META_SYNCED_AT),
	]);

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

	const reset = !!origin && !!manifest && origin !== manifest.origin;
	if (
		syncedAt &&
		(manifest
			? origin === manifest.origin && digest === manifest.sha256
			: !digest)
	) {
		const edgeSync = await syncUserEdgesIfStale(dc, assertCurrent);
		const [nodes, stars, waypoints] = await Promise.all([
			dc.getMeta(META_NODE_COUNT),
			dc.getMeta(META_STAR_COUNT),
			dc.getMeta(META_WAYPOINT_COUNT),
		]);
		return {
			nodes: Number(nodes),
			stars: Number(stars),
			waypoints: Number(waypoints),
			edges: edgeSync.edges,
			syncedAt,
		};
	}
	if (!manifest) {
		return syncNodes(dc, fallback);
	}

	const options = { ...fallback, origin: manifest.origin, reset };
	const [catalog, edges] = await Promise.all([
		downloadCatalog(manifest),
		reset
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
