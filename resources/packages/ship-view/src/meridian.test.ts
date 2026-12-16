import {
	Box3,
	Mesh,
	MeshBasicMaterial,
	Raycaster,
	Vector3,
	type Group,
} from 'three';
import { describe, expect, it } from 'vitest';
import core from '../../../../data/products/core.json';
import drive from '../../../../data/products/drive.json';
import navProducts from '../../../../data/products/nav.json';
import sensorProducts from '../../../../data/products/sensor.json';
import shield from '../../../../data/products/shield.json';
import { mounts, variants } from './variants';
import { explorer } from './explorer';
import { engines } from './propulsion';

const catalog = {
	core,
	drive,
	nav: navProducts,
	sensor: sensorProducts,
	shield,
};

function inspect(part: Group) {
	const bounds = new Box3().setFromObject(part);
	expect(bounds.isEmpty()).toBe(false);
	expect(part.children.length).toBeLessThanOrEqual(4);
	let vertices = 0;
	for (const mesh of part.children) {
		if (!(mesh instanceof Mesh)) {
			throw new Error('Expected a mesh');
		}
		const positions = mesh.geometry.getAttribute('position');
		expect(positions.array.every(Number.isFinite)).toBe(true);
		vertices += positions.count;
	}
	return { bounds, vertices };
}

describe('Meridian', () => {
	const { frame, system } = explorer;
	const hull = inspect(frame()).bounds;
	it.each(mounts)('fits distinct %s hardware for each product', (mount) => {
		const slugs = catalog[mount].items.map((item) => item.slug);
		expect([...variants[mount]].sort()).toEqual(slugs.sort());
		const designs = new Set<string>();
		for (const slug of variants[mount]) {
			const module = system(mount, slug);
			expect(module.name).toBe(slug);
			const shape = inspect(module);
			expect(shape.bounds.intersectsBox(hull)).toBe(true);
			designs.add(JSON.stringify(shape));
		}
		expect(designs.size).toBe(variants[mount].length);
	});
	it('keeps the jump ring in its mounting plane for every drive', () => {
		for (const slug of variants.drive) {
			const size = new Box3()
				.setFromObject(system('drive', slug))
				.getSize(new Vector3());
			const { y: diameter, x: depth } = size;
			expect(diameter).toBeCloseTo(size.z, 0);
			expect(depth).toBeLessThan(diameter / 2);
		}
	});
	it('fits either bank of sublight engines aft of the ring', () => {
		const ring = new Box3().setFromObject(
			system('drive', variants.drive[0])
		);
		const banks = (['Twin', 'Quad'] as const).map((motor) => {
			const bank = engines(motor);
			expect(bank.name).toBe(motor);
			const shape = inspect(bank);
			expect(shape.bounds.min.x).toBeLessThan(ring.min.x);
			expect(shape.bounds.intersectsBox(hull)).toBe(true);
			return shape;
		});
		expect(banks[0]).not.toEqual(banks[1]);
	});
});

it('starts side-on with twin sublight engines', () => {
	expect(explorer.yaw).toBe(0);
	expect(explorer.pitch).toBe(0);
	expect(explorer.accessory?.build().name).toBe('Twin');
});

it('rejects an incompatible product instead of substituting hardware', () => {
	expect(() => explorer.system('nav', 'epoch_r')).toThrow();
	expect(() => explorer.system('drive', 'epoch_r')).toThrow();
});

it('fits the sensor between the rails and changes the length of the bow', () => {
	const sensors = variants.sensor.map(
		(slug) => inspect(explorer.system('sensor', slug)).bounds
	);
	for (const sensor of sensors) {
		expect(sensor.min.x).toBeCloseTo(4.06, 2);
		expect(sensor.min.y).toBeGreaterThan(-0.5);
		expect(sensor.max.y).toBeLessThan(0.45);
	}
	const [acu, vrs, dsc] = sensors;
	expect(vrs.max.z).toBeGreaterThan(acu.max.z);
	expect(vrs.max.x).toBeGreaterThan(acu.max.x);
	expect(dsc.max.x).toBeGreaterThan(vrs.max.x);
	expect(dsc.max.z).toBeLessThan(vrs.max.z);
});

function section(frame: Group) {
	// Assembly leaves the materials empty until the renderer mounts the frame.
	const material = new MeshBasicMaterial();
	for (const mesh of frame.children) {
		if (mesh instanceof Mesh) {
			mesh.material = material;
		}
	}
	frame.updateMatrixWorld();
	const across = new Raycaster(new Vector3(), new Vector3(0, 0, -1));
	function crossesHull(x: number, y: number) {
		across.ray.origin.set(x, y, 3);
		return across.intersectObject(frame).length > 0;
	}
	return crossesHull;
}

it('uses the fitted sensor and computer as the middle and roof of the keel', () => {
	const fixed = section(explorer.frame());
	for (const x of [4.32, 4.68, 5.08]) {
		expect(fixed(x, -1.11)).toBe(true);
		expect(fixed(x, 0)).toBe(false);
		expect(fixed(x, 0.72)).toBe(false);
	}
	for (const slug of variants.sensor) {
		const sensor = section(explorer.system('sensor', slug));
		expect(sensor(4.68, 0)).toBe(true);
		expect(sensor(4.68, 0.72)).toBe(false);
	}
	for (const slug of variants.nav) {
		const nav = section(explorer.system('nav', slug));
		expect(nav(4.68, 0.72)).toBe(true);
		expect(nav(4.68, 0)).toBe(false);
	}
});
