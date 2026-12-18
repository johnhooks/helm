import { AccessHandlePoolVFS } from 'wa-sqlite/src/examples/AccessHandlePoolVFS.js';
import { MemoryVFS } from 'wa-sqlite/src/examples/MemoryVFS.js';

const DIRECTORY = 'helm-datacore';

/**
 * Only one worker may own the persistent pool. Other tabs use independent memory
 * caches and hydrate from the server, rather than competing for OPFS handles.
 */
export async function openCacheStorage() {
	const release = await acquireCacheLease();
	if (release === null) {
		return memoryStorage();
	}
	const vfs = new AccessHandlePoolVFS(DIRECTORY);
	try {
		await vfs.isReady;
	} catch (error) {
		try {
			await vfs.close();
		} finally {
			release();
		}
		// Older builds do not hold our Web Lock, but can still own the OPFS files.
		if (
			error instanceof DOMException &&
			(error.name === 'InvalidStateError' ||
				error.name === 'NoModificationAllowedError')
		) {
			return memoryStorage();
		}
		throw error;
	}
	return {
		mode: 'opfs' as const,
		vfs,
		async close() {
			try {
				await vfs.close();
			} finally {
				release();
			}
		},
	};
}

function memoryStorage() {
	const vfs = new MemoryVFS();
	return {
		mode: 'memory' as const,
		vfs,
		async close() {
			vfs.close();
		},
	};
}

async function acquireCacheLease(): Promise<(() => void) | null> {
	if (!navigator.locks) {
		return () => {};
	}
	return new Promise((resolve, reject) => {
		void navigator.locks
			.request(DIRECTORY, { ifAvailable: true }, async (lock) => {
				if (!lock) {
					resolve(null);
					return;
				}
				await new Promise<void>((release) => resolve(release));
			})
			.catch(reject);
	});
}
