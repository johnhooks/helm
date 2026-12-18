import { expect, it } from 'vitest';
import {
	nearbyLabels,
	publicScene,
	starName,
	type PublicCatalog,
} from './public-sky';

const catalog: PublicCatalog = {
	HIP_8102: [10, 5, -3, 'G', 'Tau Ceti'],
	SOL: [0, 0, 0, 'G', 'Sol'],
};

it('centers on Sol independently of which systems have ships', () => {
	const scene = publicScene(catalog, { HIP_8102: 4 });
	expect(scene.sol).toBe(scene.nodes[1]);
	expect(scene.shipRadii).toEqual({ HIP_8102: 4 });
	expect(scene.nodes[0]).toMatchObject({
		label: 'Tau Ceti',
		x: 10,
		y: 5,
		z: -3,
	});
});

it('keeps an empty public chart distinct from a player ship view', () => {
	const scene = publicScene(catalog, {});
	expect(scene.shipRadii).toEqual({});
});

it('shows a common name on selection without adding a homepage label', () => {
	const scene = publicScene(
		{
			...catalog,
			HIP_21421: [20, 1, 3, 'K', null, 'Aldebaran'],
			HIP_123: [15, 2, 4, 'G', null],
		},
		{}
	);
	expect(scene.nodes[2].label).toBe('');
	expect(starName(scene.nodes[2])).toBe('Aldebaran');
	expect(starName(scene.nodes[3])).toBe('HIP 123');
	expect(starName(scene.sol)).toBe('Sol');
});

it('prioritizes the closest named neighbor that fits the current view', () => {
	const { nodes, sol } = publicScene(
		{
			...catalog,
			NEAR: [2, 1, 0, 'M', null, 'Near'],
			UNNAMED: [1, 0, 0, 'K', null],
		},
		{}
	);
	const hit = (index: number, x: number) => ({
		node: nodes[index],
		x,
		y: 150,
		radius: 2,
		depth: 10,
	});
	const pivot = hit(1, 200);
	const far = hit(0, 60);
	const near = hit(2, 65);
	const unnamed = hit(3, 325);
	const visible = [pivot, far, near, unnamed];
	expect(nearbyLabels(visible, sol, 400, 340)).toEqual([near]);
	near.x = 190;
	expect(nearbyLabels(visible, sol, 400, 340)).toEqual([far]);
	near.x = 395;
	expect(nearbyLabels(visible, sol, 400, 340)).toEqual([far]);
});
