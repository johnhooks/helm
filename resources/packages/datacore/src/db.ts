const stores = ['nodes', 'stars', 'edges', 'meta'];
type Work<T> = (tx: IDBTransaction) => Promise<T>;

export function request<T>(operation: IDBRequest<T>): Promise<T> {
	return new Promise((resolve, reject) => {
		operation.onsuccess = () => resolve(operation.result);
		operation.onerror = () => reject(operation.error);
	});
}

function schema(db: IDBDatabase) {
	const nodes = db.createObjectStore('nodes', { keyPath: 'id' });
	nodes.createIndex('type', 'type');
	const stars = db.createObjectStore('stars', { keyPath: 'id' });
	stars.createIndex('node_id', 'node_id');
	const edges = db.createObjectStore('edges', { keyPath: ['userId', 'id'] });
	edges.createIndex('userId', 'userId');
	for (const endpoint of ['node_a_id', 'node_b_id']) {
		edges.createIndex(endpoint, ['userId', endpoint]);
	}
	db.createObjectStore('meta');
}

export function openDatabase(
	name: string,
	disconnected: (cause: Error) => void
): Promise<IDBDatabase> {
	return new Promise((resolve, reject) => {
		const opening = indexedDB.open(name, 1);
		let blocked = false;
		opening.onblocked = () => {
			blocked = true;
			reject(
				new Error(
					'Close older Helm tabs and retry the database upgrade.'
				)
			);
		};
		opening.onupgradeneeded = () => schema(opening.result);
		opening.onerror = () => reject(opening.error);
		opening.onsuccess = () => {
			const db = opening.result;
			if (blocked) {
				db.close();
				return;
			}
			db.onversionchange = () => {
				db.close();
				disconnected(
					new Error('Navigation storage changed. Reload Helm.')
				);
			};
			db.onclose = () =>
				disconnected(
					new Error('Navigation storage closed unexpectedly.')
				);
			resolve(db);
		};
	});
}

export interface Database {
	read: <T>(fn: Work<T>) => Promise<T>;
	write: <T>(fn: Work<T>) => Promise<T>;
}

// Repositories created inside a callback share its native transaction.
export function bindTransaction(tx: IDBTransaction): Database {
	const run = async <T>(fn: Work<T>) => fn(tx);
	return { read: run, write: run };
}

export function createDatabase(
	connection: IDBDatabase,
	committed: () => Promise<void>
): Database {
	return {
		async read<T>(fn: Work<T>) {
			return fn(connection.transaction(stores, 'readonly'));
		},
		async write<T>(fn: Work<T>) {
			const tx = connection.transaction(stores, 'readwrite');
			const done = new Promise<void>((resolve, reject) => {
				tx.oncomplete = () => resolve();
				tx.onabort = () =>
					reject(
						tx.error ??
							new DOMException(
								'Transaction aborted',
								'AbortError'
							)
					);
			});
			let result: T;
			try {
				result = await fn(tx);
				await request(
					tx
						.objectStore('meta')
						.put(crypto.randomUUID(), ['revision'])
				);
				await done;
			} catch (cause) {
				try {
					tx.abort();
				} catch {
					// The browser may already have aborted the transaction.
				}
				await done.catch(() => {});
				throw cause;
			}
			await committed();
			return result;
		},
	};
}
