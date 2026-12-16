import { fireEvent, render } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { Sky } from './sky';
import type { renderer } from './render';
import type { RouteOverlay, WaypointNode } from '../../types';

const draw = vi.hoisted(() =>
	vi.fn<ReturnType<typeof renderer>>(() => ({
		visible: [],
		ship: null,
		target: undefined,
		showInstruments: false,
	}))
);
vi.mock('./render', () => ({ renderer: () => draw }));

const points: WaypointNode[] = [
	{ nodeId: 1, label: 'Origin', x: 0, y: 0, z: 0 },
	{ nodeId: 2, label: 'Turn', x: 2, y: 0, z: 0 },
	{ nodeId: 3, label: 'End', x: 2, y: 0, z: 6 },
];

function chart(current: number, jump = 7) {
	const legs: RouteOverlay[] = [1, 2].map((from) => {
		const state = from < current ? 'complete' : 'planned';
		return {
			id: String(from),
			from,
			to: from + 1,
			type: 'jump',
			state: from === current ? 'active' : state,
		};
	});
	return (
		<Sky
			display="classic"
			stars={[]}
			waypoints={points}
			currentNodeId={current}
			instrument={current === 3 ? undefined : 'jump'}
			liveJump={jump}
			routeOverlays={legs}
			local={false}
			onLocal={vi.fn()}
			progress={0.5}
		/>
	);
}

let paint: FrameRequestCallback;
function frame(elapsed = 0) {
	paint(performance.now() + elapsed);
	const args = draw.mock.lastCall!;
	return { view: { ...args[1] }, fold: args[4] };
}
beforeEach(() => {
	Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
		configurable: true,
		value: () => null,
	});
	vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockReturnValue(390);
	vi.spyOn(HTMLElement.prototype, 'clientHeight', 'get').mockReturnValue(720);
	vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => {
		paint = callback;
		return 1;
	});
});
afterEach(() => {
	Reflect.deleteProperty(HTMLCanvasElement.prototype, 'getContext');
	vi.restoreAllMocks();
	vi.unstubAllGlobals();
});

it('opens on the active leg, folds once and reframes the next turn', () => {
	const page = render(chart(1));
	const start = frame();
	expect(start.fold).toBeUndefined();
	expect(start.view.yaw).toBeCloseTo(0);
	page.rerender(chart(2));
	expect(frame(350).fold?.from).toBe(1);
	const stop = frame(900);
	expect(stop.view.x).toBe(2);
	expect(stop.view.yaw).toBeCloseTo(-Math.PI / 2);
	page.rerender(chart(2));
	expect(frame().fold).toBeUndefined();
});
it('preserves a manual orbit when the server confirms a turn', () => {
	const page = render(chart(1));
	const canvas = page.getByLabelText(/Starmap/);
	fireEvent.keyDown(canvas, { key: 'ArrowLeft' });
	const { view } = frame();
	expect(view.yaw).not.toBeCloseTo(0);
	page.rerender(chart(2));
	expect(frame(900).view).toEqual({ ...view, x: 2 });
});
it('snaps to the latest confirmed stop without inventing a fold on catch-up', () => {
	const page = render(chart(1));
	frame();
	page.rerender(chart(3));
	const actual = frame();
	expect(actual.fold).toBeUndefined();
	expect(actual.view).toMatchObject({ x: 2, y: 0, z: 6 });
	expect(page.container.querySelector('.helm-action-ring')).toBeNull();
});

it('updates sweep readings without scheduling a catalog repaint', () => {
	const scan: RouteOverlay[] = [
		{ id: 'scan', from: 1, to: 3, type: 'scan', state: 'active' },
	];
	const props = {
		...chart(1).props,
		instrument: 'transmit',
		routeOverlays: scan,
		liveJump: undefined,
		routes: [],
	};
	const page = render(<Sky {...props} progress={0.25} />);
	frame();
	const request = vi.spyOn(window, 'requestAnimationFrame');
	page.rerender(<Sky {...props} progress={0.75} />);
	expect(page.container.querySelector('[stroke-dasharray]')).toHaveAttribute(
		'stroke-dasharray',
		'75 100'
	);
	expect(request).not.toHaveBeenCalled();
});

it('restores the manual camera when returning from another route', () => {
	const session = {};
	const map = <Sky {...chart(1).props} session={session} />;
	const first = render(map);
	fireEvent.keyDown(first.getByLabelText(/Starmap/), { key: 'ArrowLeft' });
	const { view } = frame();
	first.unmount();
	render(map);
	expect(frame().view).toEqual(view);
});

it('reframes the ship when it moved while another route was open', () => {
	const session = {};
	const first = render(<Sky {...chart(1).props} session={session} />);
	fireEvent.keyDown(first.getByLabelText(/Starmap/), { key: 'ArrowLeft' });
	frame();
	first.unmount();
	render(<Sky {...chart(2).props} session={session} />);
	expect(frame().view.x).toBe(2);
});
