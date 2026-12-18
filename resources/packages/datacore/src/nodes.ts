import type { NavNode } from '@helm/types';
import { catalogChanged, type Database, prefixRange, request } from './db';
import { clearPrivateStars } from './stars';

export function createNodesRepository(db: Database, userId: number) {
	function insertNodes(rows: NavNode[]) {
		return db.write(async (tx) => {
			const nodes = tx.objectStore('nodes');
			const hidden = tx.objectStore('privateNodes');
			let shared = false;
			await Promise.all(
				rows.map((node) => {
					if (
						node.visibility === 'hidden' ||
						(!node.visibility && node.type !== 'system')
					) {
						return request(hidden.add(node, [userId, node.id]));
					}
					shared = true;
					return request(nodes.add(node));
				})
			);
			if (shared) {
				await catalogChanged(tx);
			}
		});
	}

	function getNodes(ids: number[]): Promise<NavNode[]> {
		return db.read(async (tx) => {
			const nodes = tx.objectStore('nodes');
			const hidden = tx.objectStore('privateNodes');
			const keys = [...new Set(ids)].sort((a, b) => a - b);
			const rows = await Promise.all(
				keys.map(async (id) => {
					const [publicNode, privateNode] = await Promise.all([
						request(nodes.get(id)),
						request(hidden.get([userId, id])),
					]);
					return publicNode ?? privateNode;
				})
			);
			return rows.filter((row): row is NavNode => row !== undefined);
		});
	}

	async function clearPrivate(tx: IDBTransaction) {
		await request(
			tx.objectStore('privateNodes').delete(prefixRange(userId))
		);
		await clearPrivateStars(tx, userId);
	}

	return {
		async getNode(id: number): Promise<NavNode | null> {
			return (await getNodes([id]))[0] ?? null;
		},
		getNodes,
		getPrivateNodes(): Promise<NavNode[]> {
			return db.read((tx) =>
				request(
					tx.objectStore('privateNodes').getAll(prefixRange(userId))
				)
			);
		},
		insertNode: (node: NavNode) => insertNodes([node]),
		insertNodes,
		clearPrivateNodes: () => db.write(clearPrivate),
		clearSystems() {
			return db.write(async (tx) => {
				await request(tx.objectStore('nodes').clear());
				await catalogChanged(tx);
			});
		},
		getNodeCounts() {
			return db.read(async (tx) => {
				const nodes = tx.objectStore('nodes');
				const [total, waypoints, hidden]: [number, number, NavNode[]] =
					await Promise.all([
						request(nodes.count()),
						request(nodes.index('type').count('waypoint')),
						request(
							tx
								.objectStore('privateNodes')
								.getAll(prefixRange(userId))
						),
					]);
				return {
					nodes: total + hidden.length,
					waypoints:
						waypoints +
						hidden.filter((row) => row.type === 'waypoint').length,
				};
			});
		},
		clearNodes: () =>
			db.write(async (tx) => {
				await clearPrivate(tx);
				await request(tx.objectStore('nodes').clear());
				await catalogChanged(tx);
			}),
	};
}
