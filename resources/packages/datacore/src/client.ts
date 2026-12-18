import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError } from '@helm/errors';
import {
	bindTransaction,
	createDatabase,
	type Database,
	openDatabase,
	request,
} from './db';
import { createMetaRepository } from './meta';
import { createNodesRepository } from './nodes';
import { createStarsRepository } from './stars';
import { createUserEdgesRepository } from './user-edges';
import type { Datacore, DatacoreOptions, DatacoreRepositories } from './types';

export async function createDatacore({
	userId,
	namespace = 'default',
}: DatacoreOptions): Promise<Datacore> {
	if (!Number.isSafeInteger(userId) || userId <= 0) {
		throw new HelmError(
			ErrorCode.DatacoreOpenFailed,
			__('A pilot is required to open navigation storage.', 'helm')
		);
	}
	const name = 'helm-navigation:' + namespace;
	const observers = new Set<() => Promise<void>>();
	const errors = new Set<(cause: unknown) => void>();
	let connection: IDBDatabase;
	try {
		if (
			typeof indexedDB === 'undefined' ||
			typeof BroadcastChannel === 'undefined'
		) {
			throw HelmError.safe(
				ErrorCode.DatacoreUnsupported,
				__(
					'Datacore requires IndexedDB and BroadcastChannel in this browser.',
					'helm'
				)
			);
		}
		connection = await openDatabase(name, (cause) => {
			for (const error of errors) {
				error(cause);
			}
			close();
		});
	} catch (cause) {
		if (HelmError.is(cause)) {
			throw cause;
		}
		throw HelmError.safe(
			ErrorCode.DatacoreOpenFailed,
			__(
				'Could not open the navigation cache. Check browser storage permissions and close older Helm tabs.',
				'helm'
			),
			cause
		);
	}
	const channel = new BroadcastChannel(name);
	const notify = async () => {
		await Promise.all(Array.from(observers, (refresh) => refresh()));
	};
	channel.onmessage = notify;
	const db = createDatabase(connection, userId, async () => {
		if (!closed) {
			channel.postMessage('changed');
			await notify();
		}
	});
	let closed = false;
	function close() {
		closed = true;
		observers.clear();
		errors.clear();
		globalThis.window?.removeEventListener('focus', notify);
		globalThis.window?.removeEventListener('pageshow', notify);
		globalThis.document?.removeEventListener('visibilitychange', notify);
		channel.close();
		connection.close();
	}
	globalThis.window?.addEventListener('focus', notify);
	globalThis.window?.addEventListener('pageshow', notify);
	globalThis.document?.addEventListener('visibilitychange', notify);
	function repositories(database: Database): DatacoreRepositories {
		return {
			...createStarsRepository(database, userId),
			...createNodesRepository(database, userId),
			...createUserEdgesRepository(database, userId),
			...createMetaRepository(database, userId),
			resetNavigation: () =>
				database.write(async (tx) => {
					await Promise.all(
						Array.from(tx.objectStoreNames, (store) =>
							request(tx.objectStore(store).clear())
						)
					);
				}),
		};
	}
	return {
		storage: 'indexeddb',
		...repositories(db),
		async withSyncLock<T>(fn: () => Promise<T>) {
			if (!globalThis.navigator?.locks) {
				throw HelmError.safe(
					ErrorCode.DatacoreUnsupported,
					__(
						'Datacore sync requires Web Locks. Open Helm over HTTPS in a supported browser.',
						'helm'
					)
				);
			}
			return navigator.locks.request(name, fn);
		},
		observe(read, next, error) {
			let previous: string | undefined;
			let previousStars: string | undefined;
			// A focus event can arrive during a local commit. Queue its revision
			// check behind the pending read so the writer awaits its own update.
			let pending = Promise.resolve();
			function refresh() {
				pending = pending.then(readChanges);
				return pending;
			}
			async function readChanges() {
				if (!observers.has(refresh)) {
					return;
				}
				try {
					const snapshot = await db.read(async (tx) => {
						const meta = tx.objectStore('meta');
						const [catalog, privateStars, pilot] =
							await Promise.all([
								request(meta.get(['catalog'])),
								request(meta.get([userId, 'stars'])),
								request(meta.get([userId, 'revision'])),
							]);
						const revision =
							catalog || pilot
								? [catalog, pilot].join('/')
								: undefined;
						if (revision === previous) {
							return;
						}
						const stars = [catalog, privateStars].join('/');
						return {
							revision,
							stars,
							value: await read(
								repositories(bindTransaction(tx)),
								stars !== previousStars
							),
						};
					});
					if (snapshot && observers.has(refresh)) {
						next(snapshot.value);
						previous = snapshot.revision;
						previousStars = snapshot.stars;
					}
				} catch (cause) {
					if (observers.has(refresh)) {
						error(cause);
					}
				}
			}
			observers.add(refresh);
			errors.add(error);
			void refresh();
			return () => {
				observers.delete(refresh);
				errors.delete(error);
			};
		},
		transaction: (fn) =>
			db.write((tx) => fn(repositories(bindTransaction(tx)))),
		async close() {
			close();
		},
	};
}
