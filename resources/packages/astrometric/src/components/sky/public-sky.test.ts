import { expect, it } from 'vitest';
import { publicScene, type PublicCatalog } from './public-sky';

const catalog: PublicCatalog = {
	HIP_8102: [10, 5, -3, 'G', 'Tau Ceti'],
	SOL: [0, 0, 0, 'G', 'Sol'],
};

it('centers on Sol independently of which systems have ships', () => {
	const scene = publicScene(catalog, { HIP_8102: '#ffbe73' });
	expect(scene.sol).toBe(scene.nodes[1]);
	expect(scene.occupied).toEqual({ HIP_8102: '#ffbe73' });
	expect(scene.nodes[0]).toMatchObject({
		label: 'Tau Ceti',
		x: 10,
		y: 5,
		z: -3,
	});
});

it('keeps an empty public chart distinct from a player ship view', () => {
	const scene = publicScene(catalog, {});
	expect(scene.occupied).toEqual({});
});
