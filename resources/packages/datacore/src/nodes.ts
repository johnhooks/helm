import type { NavNode } from '@helm/types';
import type { Connection } from './types';

export const NODES_SCHEMA = `
CREATE TABLE IF NOT EXISTS nodes (
  id          INTEGER PRIMARY KEY,
  type        TEXT NOT NULL,
  x           REAL NOT NULL,
  y           REAL NOT NULL,
  z           REAL NOT NULL,
  created_at  TEXT
);

CREATE INDEX IF NOT EXISTS idx_nodes_type ON nodes(type);
`;

/**
 * Single node by ID.
 */
const NODE_BY_ID = `
SELECT id, type, x, y, z, created_at
FROM nodes
WHERE id = ?
`;

const NODES_BY_IDS = `
SELECT id, type, x, y, z, created_at
FROM nodes
WHERE id IN (__IDS__)
ORDER BY id ASC
`;

export function createNodesRepository(conn: Connection) {
	return {
		async getNode(id: number): Promise<NavNode | null> {
			const rows = await conn.query<NavNode>(NODE_BY_ID, [id]);
			return rows[0] ?? null;
		},

		async getNodes(ids: number[]): Promise<NavNode[]> {
			const uniqueIds = [...new Set(ids)];
			if (uniqueIds.length === 0) {
				return [];
			}

			const nodes: NavNode[] = [];
			const chunkSize = 500;
			for (let i = 0; i < uniqueIds.length; i += chunkSize) {
				const chunk = uniqueIds.slice(i, i + chunkSize);
				const placeholders = chunk.map(() => '?').join(', ');
				nodes.push(
					...(await conn.query<NavNode>(
						NODES_BY_IDS.replace('__IDS__', placeholders),
						chunk
					))
				);
			}

			return nodes;
		},

		async insertNode(node: NavNode): Promise<void> {
			await conn.run(
				`INSERT INTO nodes (id, type, x, y, z, created_at)
				 VALUES (?, ?, ?, ?, ?, ?)`,
				[node.id, node.type, node.x, node.y, node.z, node.created_at]
			);
		},

		async insertNodes(nodes: NavNode[]): Promise<void> {
			const chunkSize = 166; // 6 columns × 166 = 996 params (SQLite limit: 999)
			for (let i = 0; i < nodes.length; i += chunkSize) {
				const chunk = nodes.slice(i, i + chunkSize);
				const placeholders = chunk
					.map(() => '(?, ?, ?, ?, ?, ?)')
					.join(', ');
				const params = chunk.flatMap((n) => [
					n.id,
					n.type,
					n.x,
					n.y,
					n.z,
					n.created_at,
				]);
				await conn.run(
					`INSERT INTO nodes (id, type, x, y, z, created_at) VALUES ${placeholders}`,
					params
				);
			}
		},

		async clearSystems(): Promise<void> {
			await conn.run("DELETE FROM nodes WHERE type = 'system'");
		},

		async getNodeCounts() {
			const [counts] = await conn.query<{
				nodes: number;
				waypoints: number;
			}>(
				"SELECT COUNT(*) AS nodes, COUNT(CASE WHEN type = 'waypoint' THEN 1 END) AS waypoints FROM nodes"
			);
			return counts;
		},

		async clearNodes(): Promise<void> {
			await conn.run('DELETE FROM nodes');
		},
	};
}
