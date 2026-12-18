import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { ErrorCode } from '@helm/errors';
import { decodeCatalog } from './catalog';
import empty from '../../../../tests/_data/fixtures/star-catalog/empty.expected.json';
import sample from '../../../../tests/_data/fixtures/star-catalog/v1.expected.json';

function fixture(name: string) {
	const path = new URL(
		'../../../../tests/_data/fixtures/star-catalog/' + name + '.json',
		import.meta.url
	);
	return Uint8Array.from(readFileSync(path)).buffer;
}

describe('star catalog v1', () => {
	it.each([
		['empty', empty],
		['v1', sample],
	] as const)(
		'decodes the exact PHP bytes for %s',
		async (name, expected) => {
			const { manifest, ...records } = expected;
			await expect(
				decodeCatalog(fixture(name), manifest)
			).resolves.toEqual(records);
		}
	);
	it('rejects stale or inconsistent manifests', async () => {
		const bytes = fixture('v1');
		for (const change of [
			{ version: 2 },
			{ bytes: 1 },
			{ stars: 0 },
			{ systems: 3 },
			{ sha256: '0'.repeat(64) },
		]) {
			await expect(
				decodeCatalog(bytes, { ...sample.manifest, ...change })
			).rejects.toThrow(ErrorCode.CacheInvalidCatalog);
		}
		await expect(
			decodeCatalog(bytes.slice(0, -1), sample.manifest)
		).rejects.toThrow(ErrorCode.CacheInvalidCatalog);
	});

	it('rejects malformed data even with a matching digest', async () => {
		const text = new TextDecoder().decode(fixture('v1'));
		for (const invalid of [
			text.slice(0, -1),
			text.replace('"version":1', '"version":2'),
			text.replace('[3,7,', '[3,42,'),
			text.replace('[18,7,', '[3,7,'),
			text.replace('-12345', '-12345.5'),
			text.replace('4294967301', '9007199254740992'),
			text.replace('0.2,0,-1', '0.2,2,-1'),
			text.replace('0.2,0,-1', '0.2,0'),
			text.replace('0.2,0,-1', '0.2,0,-9007199254740991'),
			text.replace('80000,0', '80000,253402300800'),
		]) {
			expect(invalid).not.toBe(text);
			const bytes = new TextEncoder().encode(invalid);
			const sha256 = createHash('sha256').update(bytes).digest('hex');
			await expect(
				decodeCatalog(bytes.buffer, {
					...sample.manifest,
					bytes: bytes.byteLength,
					sha256,
				})
			).rejects.toThrow(ErrorCode.CacheInvalidCatalog);
		}
	});
});
