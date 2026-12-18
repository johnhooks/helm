import type { NavNode, Star, StarNode } from '@helm/types';
import { catalogChanged, type Database, prefixRange, request } from './db';

export async function clearPrivateStars(tx: IDBTransaction, userId: number) {
	await request(tx.objectStore('stars').delete(prefixRange(userId)));
	await request(tx.objectStore('meta').delete([userId, 'stars']));
}

export function createStarsRepository(db: Database, userId: number) {
	function insertStars(rows: Star[]) {
		return db.write(async (tx) => {
			const stars = tx.objectStore('stars');
			const [keys, sharedKeys] = await Promise.all([
				request(
					tx
						.objectStore('privateNodes')
						.getAllKeys(prefixRange(userId))
				),
				request(tx.objectStore('nodes').getAllKeys()),
			]);
			const systems = new Set(sharedKeys);
			const hidden = new Set(keys.map((key) => (key as number[])[1]));
			const linked = rows.filter(
				(star) => hidden.has(star.node_id) || systems.has(star.node_id)
			);
			await Promise.all(
				linked.map((star) => {
					const owner = hidden.has(star.node_id) ? userId : 0;
					return request(
						stars.add(star, [owner, star.node_id, star.id])
					);
				})
			);
			if (linked.some((star) => !hidden.has(star.node_id))) {
				await catalogChanged(tx);
			}
			if (linked.some((star) => hidden.has(star.node_id))) {
				// Private stars can change without a new public catalog.
				await request(
					tx
						.objectStore('meta')
						.put(crypto.randomUUID(), [userId, 'stars'])
				);
			}
		});
	}
	return {
		async getStarMap(): Promise<StarNode[]> {
			return db.read(async (tx) => {
				const [shared, hidden, publicStars, privateStars]: [
					NavNode[],
					NavNode[],
					Star[],
					Star[],
				] = await Promise.all([
					request(tx.objectStore('nodes').getAll()),
					request(
						tx
							.objectStore('privateNodes')
							.getAll(prefixRange(userId))
					),
					request(tx.objectStore('stars').getAll(prefixRange(0))),
					request(
						tx.objectStore('stars').getAll(prefixRange(userId))
					),
				]);
				const systems = [...shared, ...hidden];
				const rows = [...publicStars, ...privateStars];
				const byId = new Map(systems.map((node) => [node.id, node]));
				const map: StarNode[] = [];
				for (const star of rows) {
					const node = byId.get(star.node_id);
					if (!star.is_primary || !node) {
						continue;
					}
					const {
						id,
						node_id,
						title,
						catalog_id,
						spectral_class,
						mass,
						radius,
					} = star;
					const { x, y, z, type } = node;
					map.push({
						id,
						node_id,
						title,
						catalog_id,
						spectral_class,
						mass,
						radius,
						x,
						y,
						z,
						node_type: type,
					});
				}
				return map;
			});
		},
		hasPrivateStars() {
			return db.read(async (tx) => {
				const stars = tx.objectStore('stars');
				return (
					(await request(stars.getKey(prefixRange(userId)))) !==
					undefined
				);
			});
		},
		getStarsAtNode(nodeId: number): Promise<Star[]> {
			return db.read(async (tx) => {
				const stars = tx.objectStore('stars');
				const [shared, hidden] = await Promise.all([
					request(stars.getAll(prefixRange(0, nodeId))),
					request(stars.getAll(prefixRange(userId, nodeId))),
				]);
				return [...shared, ...hidden];
			});
		},
		insertStar: (star: Star) => insertStars([star]),
		insertStars,
		clearStars: () =>
			db.write(async (tx) => {
				await request(tx.objectStore('stars').delete(prefixRange(0)));
				await clearPrivateStars(tx, userId);
				await catalogChanged(tx);
			}),
	};
}
