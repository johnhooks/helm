import type { NavNode, Star, StarNode } from '@helm/types';
import { type Database, request } from './db';

export function createStarsRepository(db: Database) {
	function insertStars(rows: Star[]) {
		return db.write(async (tx) => {
			const stars = tx.objectStore('stars');
			await Promise.all(rows.map((star) => request(stars.add(star))));
		});
	}
	return {
		async getStarMap(): Promise<StarNode[]> {
			return db.read(async (tx) => {
				const [systems, rows]: [NavNode[], Star[]] = await Promise.all([
					request(tx.objectStore('nodes').getAll()),
					request(tx.objectStore('stars').getAll()),
				]);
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
		getStarsAtNode(nodeId: number): Promise<Star[]> {
			return db.read((tx) =>
				request(tx.objectStore('stars').index('node_id').getAll(nodeId))
			);
		},
		insertStar: (star: Star) => insertStars([star]),
		insertStars,
		clearStars: () =>
			db.write((tx) => request(tx.objectStore('stars').clear())),
	};
}
