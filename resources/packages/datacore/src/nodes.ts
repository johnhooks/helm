import type { NavNode } from '@helm/types';
import { type Database, request } from './db';

export function createNodesRepository(db: Database) {
	function insertNodes(rows: NavNode[]) {
		return db.write(async (tx) => {
			const nodes = tx.objectStore('nodes');
			await Promise.all(rows.map((node) => request(nodes.add(node))));
		});
	}
	return {
		getNode(id: number): Promise<NavNode | null> {
			return db.read(
				async (tx) =>
					(await request(tx.objectStore('nodes').get(id))) ?? null
			);
		},
		getNodes(ids: number[]): Promise<NavNode[]> {
			return db.read(async (tx) => {
				const nodes = tx.objectStore('nodes');
				const keys = [...new Set(ids)].sort((a, b) => a - b);
				const rows = await Promise.all(
					keys.map((key) => request(nodes.get(key)))
				);
				return rows.filter((row): row is NavNode => row !== undefined);
			});
		},
		insertNode: (node: NavNode) => insertNodes([node]),
		insertNodes,
		clearSystems() {
			return db.write(async (tx) => {
				const nodes = tx.objectStore('nodes');
				const keys = await request(
					nodes.index('type').getAllKeys('system')
				);
				await Promise.all(
					keys.map((key) => request(nodes.delete(key)))
				);
			});
		},
		getNodeCounts() {
			return db.read(async (tx) => {
				const nodes = tx.objectStore('nodes');
				return {
					nodes: await request(nodes.count()),
					waypoints: await request(
						nodes.index('type').count('waypoint')
					),
				};
			});
		},
		clearNodes: () =>
			db.write((tx) => request(tx.objectStore('nodes').clear())),
	};
}
