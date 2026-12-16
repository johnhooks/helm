import {
	Texture,
	Group,
	Mesh,
	MeshBasicMaterial,
	Scene,
	type WebGLRenderer,
} from 'three';
import { expect, it, vi } from 'vitest';
import { installField } from './field';

vi.mock('../sky', () => ({ sky: () => new Texture() }));

it('sweeps the gate over replacement hardware and removes the effect on exit', () => {
	const scene = new Scene();
	const redraw = vi.fn();
	const playback = { progress: 0, show: vi.fn<(value: number) => void>() };
	const field = installField(scene, {} as WebGLRenderer, redraw, playback);
	const group = new Group();
	const mesh = new Mesh(undefined, new MeshBasicMaterial());
	group.add(mesh);
	field.fit(group);
	const plane = mesh.material.clippingPlanes![0];
	expect(field.outline()).toBe(true);
	playback.show(0.64);
	expect(plane.constant).toBeGreaterThan(6.5);
	expect(field.outline()).toBe(false);
	playback.show(0.81);
	expect(Math.abs(plane.constant)).toBeLessThan(1);
	playback.show(0.955);
	expect(plane.constant).toBeLessThan(-6.4);
	playback.show(0);
	expect(field.outline()).toBe(true);
	field.dispose();
	redraw.mockClear();
	playback.show(0.64);
	expect(redraw).not.toHaveBeenCalled();
	expect(scene.children).toHaveLength(0);
});
