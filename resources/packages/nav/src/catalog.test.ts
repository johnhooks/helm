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
			'\ufeff' + text,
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

describe('star catalog download', () => {
	it('checks decompressed bytes across chunk boundaries', async () => {
		const bytes = new Uint8Array(fixture('v1'));
		const response = new Response(
			new ReadableStream({
				start(controller) {
					controller.enqueue(bytes.subarray(0, 21));
					controller.enqueue(bytes.subarray(21));
					controller.close();
				},
			}),
			{ headers: { 'Content-Length': '125' } }
		);
		const { manifest, ...records } = sample;
		await expect(decodeCatalog(response, manifest)).resolves.toEqual(
			records
		);
		expect(response.body?.locked).toBe(false);
	});

	it('rejects invalid bounds before consuming the body', async () => {
		for (const change of [
			{ bytes: -1 },
			{ bytes: 0.5 },
			{ bytes: 16 * 1024 * 1024 + 1 },
			{ systems: 100001 },
			{ stars: -1 },
			{ stars: 1.5 },
			{ sha256: 'x'.repeat(64) },
		]) {
			const response = new Response(fixture('v1'));
			await expect(
				decodeCatalog(response, { ...sample.manifest, ...change })
			).rejects.toThrow(ErrorCode.CacheInvalidCatalog);
			expect(response.bodyUsed).toBe(false);
		}
	});

	it('cancels a stream that exceeds its declared size without waiting for EOF', async () => {
		let cancelled = false;
		const response = new Response(
			new ReadableStream({
				start(controller) {
					controller.enqueue(new Uint8Array(fixture('v1')));
					controller.enqueue(new Uint8Array([0]));
				},
				cancel() {
					cancelled = true;
				},
			})
		);
		await expect(
			decodeCatalog(response, sample.manifest)
		).rejects.toMatchObject({ data: { field: 'bytes' } });
		expect(cancelled).toBe(true);
		expect(response.body?.locked).toBe(false);
	});

	it('rejects missing, partial and truncated responses', async () => {
		for (const response of [
			new Response(null),
			new Response(fixture('v1'), { status: 206 }),
			new Response(fixture('v1').slice(0, -1)),
		]) {
			await expect(
				decodeCatalog(response, sample.manifest)
			).rejects.toThrow(ErrorCode.CacheInvalidCatalog);
		}
	});

	it('preserves the cause of an interrupted download', async () => {
		const cause = new Error('Connection interrupted');
		const response = new Response(
			new ReadableStream({
				start(controller) {
					controller.error(cause);
				},
			})
		);
		await expect(
			decodeCatalog(response, sample.manifest)
		).rejects.toMatchObject({
			message: ErrorCode.CacheInvalidCatalog,
			cause,
		});
		expect(response.body?.locked).toBe(false);
	});
});
