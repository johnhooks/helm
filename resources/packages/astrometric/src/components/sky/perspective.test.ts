import { expect, it } from 'vitest';
import { Vector3 } from 'three';
import { alignment, createMeridian, routeBearing } from './rings';
import {
	frame,
	sight,
	home,
	horizon,
	nearby,
	perspective,
	type Hit,
} from './perspective';

const ship = { x: 9, y: -4, z: 3 };
it('sights the route destination across intermediate stops and the origin after arrival', () => {
	const legs = [
		{ id: 'first', from: 1, to: 2 },
		{ id: 'last', from: 2, to: 3 },
	];
	expect(routeBearing(legs, 1)).toBe(3);
	expect(routeBearing(legs, 2)).toBe(3);
	expect(routeBearing(legs, 3)).toBe(1);
	expect(routeBearing([], 1)).toBeUndefined();
});

it('aligns the ship plane with a selected fix, including overhead', () => {
	for (const target of [
		{ x: 1, y: 3, z: 5 },
		{ ...ship, y: 12 },
		{ ...ship, y: -12 },
	]) {
		const rotation = alignment(ship, target);
		const normal = new Vector3(0, 1, 0).applyQuaternion(rotation);
		const ray = new Vector3(
			target.x - ship.x,
			target.y - ship.y,
			target.z - ship.z
		);
		expect(normal.dot(ray)).toBeCloseTo(0);
	}
	expect(alignment(ship).w).toBe(1);
});
it('keeps the distant equator level during orbit and fixed under translation and zoom', () => {
	const a = home(ship);
	const b = { ...a, x: 200, distance: 1, yaw: 1.7 };
	const before = horizon(a, 900, 640),
		after = horizon(b, 900, 640);
	expect(before.y).toBe(after.y);
	expect(before.longitude(0) - after.longitude(0)).toBeCloseTo(1.7);
	expect(before.longitude(900) - after.longitude(900)).toBeCloseTo(1.7);
});
it('frames bent routes on narrow and wide bridges and pans in screen space', () => {
	const points = [ship, { x: 4, y: 1, z: -5 }, { x: -3, y: 9, z: 0 }];
	for (const width of [360, 1280]) {
		const view = frame(points, width / 720);
		const camera = perspective(view, width, 720);
		for (const p of points) {
			const hit = camera.project(p)!;
			expect(hit.x).toBeGreaterThan(0);
			expect(hit.x).toBeLessThan(width);
			expect(hit.y).toBeGreaterThan(0);
			expect(hit.y).toBeLessThan(720);
		}
		const center = { ...view };
		camera.pan(10, -20);
		expect(camera.project(center)?.x).toBeCloseTo(width / 2 + 10);
		expect(camera.project(center)?.y).toBeCloseTo(720 * 0.47 - 20);
	}
});
it('orders close fixes by pointer distance then depth and allows a wider tap', () => {
	const targets = [
		{ x: 1, y: 0, depth: 6 },
		{ x: 1, y: 0, depth: 4 },
		{ x: 16, y: 0, depth: 1 },
	].map((p) => ({ ...p, radius: 1 })) as Hit[];
	const at = { x: 0, y: 0 };
	expect(nearby(targets, at).map((h) => h.depth)).toEqual([4, 6]);
	expect(nearby(targets, at, true).map((h) => h.depth)).toEqual([4, 6, 1]);
});

it('orbits around the ship after finding a remote star', () => {
	for (const w of [390, 960]) {
		const target = { x: -3, y: -6, z: 8 };
		const view = sight(ship, target, w / 720);
		for (const yaw of [view.yaw, view.yaw + 1.7]) {
			const camera = perspective({ ...view, yaw }, w, 720);
			expect(camera.project(ship)?.x).toBeCloseTo(w / 2);
			expect(camera.project(ship)?.y).toBeCloseTo(720 * 0.47);
			if (yaw === view.yaw) {
				expect(camera.project(target)?.x).toBeLessThan(w);
				expect(camera.project(target)?.x).toBeGreaterThan(w / 2);
			}
		}
	}
});

it('snaps across a fixed boundary and finishes the fade even when zoom stops', () => {
	const ring = createMeridian();
	expect(ring(20, 1, 0, false)).toEqual([{ radius: 10, alpha: 1 }]);
	expect(ring(16.2, 1, 20, false)).toEqual([{ radius: 10, alpha: 1 }]);
	ring(15.9, 1, 30, false);
	expect(ring(15.9, 1, 72, false)).toEqual([
		{ radius: 10, alpha: 0.5 },
		{ radius: 7.5, alpha: 0.5 },
	]);
	expect(ring(15.9, 1, 114, false)).toEqual([{ radius: 7.5, alpha: 1 }]);
	for (const distance of [16, 17.5, 16.1, 18.6, 17, 15, 12]) {
		expect(ring(distance, 1, 200, false)).toEqual([
			{ radius: 7.5, alpha: 1 },
		]);
	}
	expect(ring(19, 1, 300, false)).toHaveLength(2);
	expect(ring(20, 1, 400, false)).toEqual([{ radius: 10, alpha: 1 }]);
});

it('skips crossed ranges on large gestures and snaps instantly with reduced motion', () => {
	const ring = createMeridian();
	for (const [distance, aspect, radius] of [
		[128, 1, 10],
		[10, 1, 5],
		[10, 0.5, 2.5],
		[2, 1, 1],
		[1, 1, 0.5],
		[0.24, 1, 0.1],
		[20, 1, 10],
	]) {
		expect(ring(distance, aspect, 0, true)).toEqual([{ radius, alpha: 1 }]);
	}
});
