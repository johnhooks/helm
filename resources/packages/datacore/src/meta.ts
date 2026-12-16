import type { Connection } from './types';

export const META_SCHEMA = `
CREATE TABLE IF NOT EXISTS _meta (
  key   TEXT PRIMARY KEY,
  value TEXT
);
`;

export function createMetaRepository(conn: Connection, userId: number) {
	// A browser can reuse the catalog across logins. User metadata follows
	// the connection identity, just like the corresponding discovery rows.
	const storageKey = (key: string) =>
		key.startsWith('cache.edge_') ? 'user.' + userId + '.' + key : key;

	return {
		async getMeta(key: string): Promise<string | null> {
			const rows = await conn.query<{ value: string | null }>(
				'SELECT value FROM _meta WHERE key = ?',
				[storageKey(key)]
			);
			return rows[0]?.value ?? null;
		},

		async setMeta(key: string, value: string): Promise<void> {
			await conn.run(
				'INSERT OR REPLACE INTO _meta (key, value) VALUES (?, ?)',
				[storageKey(key), value]
			);
		},
	};
}
