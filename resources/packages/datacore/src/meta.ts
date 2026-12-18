import { type Database, request } from './db';

export function createMetaRepository(db: Database, userId: number) {
	// Compound keys separate pilot metadata from shared catalog keys.
	const storageKey = (key: string) =>
		/^cache\.(edge|node|waypoint)_/.test(key) ? [userId, key] : key;
	return {
		getMeta(key: string): Promise<string | null> {
			return db.read(
				async (tx) =>
					(await request(
						tx.objectStore('meta').get(storageKey(key))
					)) ?? null
			);
		},
		setMeta(key: string, value: string): Promise<void> {
			return db.write(async (tx) => {
				await request(
					tx.objectStore('meta').put(value, storageKey(key))
				);
			});
		},
	};
}
