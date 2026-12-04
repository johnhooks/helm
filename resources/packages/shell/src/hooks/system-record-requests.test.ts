import { expect, it, vi } from 'vitest';
import type { SystemExploration } from '@helm/actions';
import { acquireSystemRecords } from './system-record-requests';

it('shares an in-flight read and keeps it alive until its last consumer releases it', () => {
	const fetch = vi.fn(
		(_ship: number, _node: number, _signal?: AbortSignal) =>
			new Promise<SystemExploration>(() => {})
	);
	const a = acquireSystemRecords(fetch, 42, 1, 'revision');
	const b = acquireSystemRecords(fetch, 42, 1, 'revision');
	expect(fetch).toHaveBeenCalledOnce();
	expect(a.promise).toBe(b.promise);
	const signal = fetch.mock.calls[0][2] as AbortSignal;
	a.release();
	expect(signal.aborted).toBe(false);
	b.release();
	expect(signal.aborted).toBe(true);
	const c = acquireSystemRecords(fetch, 42, 1, 'revision');
	expect(fetch).toHaveBeenCalledTimes(2);
	c.release();
});
