import { expect, it, vi } from 'vitest';
import { activeTarget, shipMarker } from './routes';
import type { RouteOverlay } from '../../types';

it('pairs Continuous with the matching active leg as the graph updates', () => {
	const legs: RouteOverlay[] = [
		{ id: 'first', type: 'jump', state: 'complete', from: 1, to: 2 },
		{ id: 'next', type: 'jump', state: 'active', from: 2, to: 3 },
		{ id: 'last', type: 'jump', state: 'planned', from: 3, to: 4 },
	];
	expect(activeTarget('jump', legs)).toEqual({
		kind: 'jump-target',
		nodeId: 3,
	});
	expect(activeTarget('transmit', legs)).toBeUndefined();
	expect(activeTarget(undefined, legs)).toBeUndefined();
	expect(activeTarget('survey', legs)).toBeUndefined();
	legs[1].state = 'complete';
	expect(activeTarget('jump', legs)).toBeUndefined();
	legs[2].state = 'active';
	expect(activeTarget('jump', legs)?.nodeId).toBe(4);
	legs[2].type = 'scan';
	expect(activeTarget('transmit', legs)).toEqual({ kind: 'scan', nodeId: 4 });
});

it('replaces the idle brackets with the action instrument and keeps one ship arrow', () => {
	const arc = vi.fn(),
		fill = vi.fn();
	const noop = () => {};
	const ctx = {
		arc,
		fill,
		beginPath: noop,
		stroke: noop,
		moveTo: noop,
		lineTo: noop,
	} as unknown as CanvasRenderingContext2D;
	for (const active of [false, true, false]) {
		arc.mockClear();
		fill.mockClear();
		shipMarker(ctx, 16, active);
		expect(arc).toHaveBeenCalledTimes(active ? 0 : 4);
		expect(fill).toHaveBeenCalledTimes(1);
	}
});
