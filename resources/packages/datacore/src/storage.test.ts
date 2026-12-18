import { beforeEach, describe, expect, it, vi } from 'vitest';
import { openCacheStorage } from './storage';

const mock = vi.hoisted(() => ({
	ready: () => Promise.resolve(),
	close: vi.fn(),
	memoryClose: vi.fn(),
	released: vi.fn(),
}));
vi.mock('wa-sqlite/src/examples/AccessHandlePoolVFS.js', () => ({
	AccessHandlePoolVFS: class {
		name = 'persistent';
		isReady = mock.ready();
		close = mock.close;
	},
}));
vi.mock('wa-sqlite/src/examples/MemoryVFS.js', () => ({
	MemoryVFS: class {
		name = 'memory';
		close = mock.memoryClose;
	},
}));

function locks(available: boolean) {
	vi.stubGlobal('navigator', {
		locks: {
			request: vi.fn(async (_name, _options, callback) => {
				await callback(available ? {} : null);
				mock.released();
			}),
		},
	});
}

beforeEach(() => {
	vi.clearAllMocks();
	mock.ready = () => Promise.resolve();
});

describe('Datacore storage ownership', () => {
	it('uses memory immediately when another tab owns the persistent cache', async () => {
		locks(false);
		const storage = await openCacheStorage();
		expect(storage.vfs.name).toBe('memory');
		expect(storage.mode).toBe('memory');
		await storage.close();
		expect(mock.memoryClose).toHaveBeenCalledOnce();
		expect(mock.close).not.toHaveBeenCalled();
	});
	it('holds the lease until persistent storage closes', async () => {
		locks(true);
		const storage = await openCacheStorage();
		expect(storage.vfs.name).toBe('persistent');
		expect(storage.mode).toBe('opfs');
		expect(mock.released).not.toHaveBeenCalled();
		await storage.close();
		expect(mock.close).toHaveBeenCalledOnce();
		await vi.waitFor(() => expect(mock.released).toHaveBeenCalledOnce());
	});
	it('recovers from files held by an older tab without a Web Lock', async () => {
		locks(true);
		mock.ready = () =>
			Promise.reject(
				new DOMException(
					'Access handle already open',
					'NoModificationAllowedError'
				)
			);
		const storage = await openCacheStorage();
		expect(storage.vfs.name).toBe('memory');
		expect(storage.mode).toBe('memory');
		expect(mock.close).toHaveBeenCalledOnce();
		await vi.waitFor(() => expect(mock.released).toHaveBeenCalledOnce());
	});
	it('preserves unrelated storage failures and releases the lease', async () => {
		locks(true);
		const error = new Error('Corrupt cache');
		mock.ready = () => Promise.reject(error);
		await expect(openCacheStorage()).rejects.toBe(error);
		expect(mock.close).toHaveBeenCalledOnce();
		await vi.waitFor(() => expect(mock.released).toHaveBeenCalledOnce());
	});
});
