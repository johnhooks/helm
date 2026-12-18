import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError } from '@helm/errors';
import type { NavNode, Star } from '@helm/types';

const SCALE = 10000;
const MAX_ROWS = 100000;
const MAX_BYTES = 16 * 1024 * 1024;

export interface CatalogManifest {
	version: number;
	systems: number;
	stars: number;
	bytes: number;
	sha256: string;
}

function check(condition: unknown, field: string): asserts condition {
	if (!condition) {
		throw new HelmError(
			ErrorCode.CacheInvalidCatalog,
			__('Invalid star catalog.', 'helm'),
			{ data: { field } }
		);
	}
}

function integer(value: unknown): value is number {
	return typeof value === 'number' && Number.isSafeInteger(value);
}

function measurement(value: unknown): value is number | null {
	return (
		value === null || (typeof value === 'number' && Number.isFinite(value))
	);
}

function position(value: unknown, origin = 0): number {
	check(integer(value), 'coordinate');
	const scaled = Math.round(origin * SCALE) + value;
	const result = scaled / SCALE;
	check(
		integer(scaled) && Math.round(result * SCALE) === scaled,
		'precision'
	);
	return result;
}

function createdAt(value: unknown): string | null {
	if (value === null) {
		return null;
	}
	check(
		integer(value) && value >= -62167219200 && value <= 253402300799,
		'created_at'
	);
	return new Date(value * 1000).toISOString().slice(0, 19).replace('T', ' ');
}

function parse(bytes: ArrayBuffer): unknown {
	try {
		return JSON.parse(
			new TextDecoder('utf-8', { fatal: true, ignoreBOM: true }).decode(
				bytes
			)
		);
	} catch (cause) {
		throw new HelmError(
			ErrorCode.CacheInvalidCatalog,
			__('Cannot read the star catalog.', 'helm'),
			{ cause }
		);
	}
}

/**
 * Check the bootstrap before using its counts or allocating a download.
 */
export function validateCatalogManifest(
	manifest: unknown
): asserts manifest is CatalogManifest {
	check(manifest && typeof manifest === 'object', 'manifest');
	check('version' in manifest && manifest.version === 1, 'version');
	check(
		'bytes' in manifest &&
			integer(manifest.bytes) &&
			manifest.bytes > 0 &&
			manifest.bytes <= MAX_BYTES,
		'bytes'
	);
	check('systems' in manifest && 'stars' in manifest, 'count');
	for (const count of [manifest.systems, manifest.stars]) {
		check(integer(count) && count >= 0 && count <= MAX_ROWS, 'count');
	}
	check(
		'sha256' in manifest &&
			typeof manifest.sha256 === 'string' &&
			/^[0-9a-f]{64}$/.test(manifest.sha256),
		'sha256'
	);
}

/**
 * Content-Length may describe compressed bytes. Bound the decoded stream
 * itself and stop as soon as it exceeds the announced file size.
 */
async function readCatalog(
	response: Response,
	size: number
): Promise<ArrayBuffer> {
	check(response.status === 200 && response.body, 'response');
	const reader = response.body.getReader();
	const bytes = new Uint8Array(size);
	let offset = 0;

	try {
		while (true) {
			const { done, value } = await reader.read();
			if (done) {
				check(offset === size, 'bytes');
				return bytes.buffer;
			}
			const fits = value.byteLength <= size - offset;
			if (!fits) {
				await reader.cancel();
			}
			check(fits, 'bytes');
			bytes.set(value, offset);
			offset += value.byteLength;
		}
	} finally {
		reader.releaseLock();
	}
}

/**
 * Verify a complete snapshot before returning any records to Datacore.
 * See docs/dev/star-catalog.md for the contract and reference fixtures.
 */
export async function decodeCatalog(
	source: ArrayBuffer | Response,
	manifest: CatalogManifest
): Promise<{ nodes: NavNode[]; stars: Star[] }> {
	validateCatalogManifest(manifest);
	let bytes: ArrayBuffer;
	let hash: ArrayBuffer;
	try {
		bytes =
			source instanceof Response
				? await readCatalog(source, manifest.bytes)
				: source;
		check(bytes.byteLength === manifest.bytes, 'bytes');
		hash = await crypto.subtle.digest('SHA-256', bytes);
	} catch (cause) {
		if (HelmError.is(cause)) {
			throw cause;
		}
		throw new HelmError(
			ErrorCode.CacheInvalidCatalog,
			__('Cannot verify the star catalog.', 'helm'),
			{ cause }
		);
	}
	const digest = Array.from(new Uint8Array(hash), (b) =>
		b.toString(16).padStart(2, '0')
	).join('');
	check(digest === manifest.sha256, 'sha256');
	const payload = parse(bytes);
	check(
		payload &&
			typeof payload === 'object' &&
			'version' in payload &&
			payload.version === manifest.version,
		'version'
	);
	check(
		'systems' in payload &&
			Array.isArray(payload.systems) &&
			payload.systems.length === manifest.systems,
		'systems'
	);
	check(
		'stars' in payload &&
			Array.isArray(payload.stars) &&
			payload.stars.length === manifest.stars,
		'stars'
	);

	const systems = new Map<number, NavNode>();
	let previous = 0;
	for (const row of payload.systems) {
		check(Array.isArray(row) && row.length === 5, 'system');
		const [id, x, y, z, time]: unknown[] = row;
		check(integer(id) && id > previous, 'system.id');
		previous = id;
		systems.set(id, {
			id,
			type: 'system',
			x: position(x),
			y: position(y),
			z: position(z),
			created_at: createdAt(time),
		});
	}

	const stars: Star[] = [];
	previous = 0;
	for (const row of payload.stars) {
		check(Array.isArray(row) && row.length === 11, 'star');
		const [
			id,
			nodeId,
			title,
			catalogId,
			spectral,
			radius,
			mass,
			primary,
			dx,
			dy,
			dz,
		]: unknown[] = row;
		check(integer(id) && id > previous, 'star.id');
		previous = id;
		check(integer(nodeId), 'node_id');
		const node = systems.get(nodeId);
		check(node, 'node_id');
		check(
			typeof catalogId === 'string' && catalogId.length > 0,
			'catalog_id'
		);
		check(title === null || typeof title === 'string', 'title');
		check(
			spectral === null || typeof spectral === 'string',
			'spectral_class'
		);
		check(measurement(radius) && measurement(mass), 'measurements');
		check(primary === 0 || primary === 1, 'is_primary');
		stars.push({
			id,
			node_id: nodeId,
			title: title ?? catalogId,
			catalog_id: catalogId,
			post_type: 'helm_star',
			spectral_class: spectral,
			radius,
			mass,
			is_primary: primary === 1,
			x: position(dx, node.x),
			y: position(dy, node.y),
			z: position(dz, node.z),
		});
	}

	return { nodes: [...systems.values()], stars };
}
