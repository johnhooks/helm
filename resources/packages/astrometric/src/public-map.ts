// Public themes opt in to the sky without booting the Bridge or a player session.
import { observeCanvas, wheelFactor } from './components/sky/canvas';
import {
	clamp,
	interpolate,
	orbit,
	type View,
} from './components/sky/perspective';
import {
	publicRenderer,
	publicScene,
	starName,
} from './components/sky/public-sky';

const min = 0.08;
const max = 3;
const focusDuration = 300;

async function mount(el: HTMLElement) {
	el.dataset.mapState = 'loading';
	const ctx = el.querySelector('canvas')?.getContext('2d');
	if (!ctx || !el.dataset.catalog) {
		throw new Error('The star map requires a canvas and a catalog.');
	}
	const canvas = ctx.canvas;
	const response = await fetch(el.dataset.catalog);
	if (!response.ok) {
		throw new Error('Could not load the star catalog.');
	}
	const scene = publicScene(
		await response.json(),
		JSON.parse(el.dataset.shipRadii ?? '{}')
	);
	const { draw, pick } = publicRenderer(ctx, scene);
	const presence = el.querySelector<HTMLInputElement>(
		'[data-map-action="presence"]'
	);
	const minus = el.querySelector<HTMLButtonElement>(
		'[data-map-action="zoom-out"]'
	);
	const reset = el.querySelector<HTMLButtonElement>(
		'[data-map-action="reset"]'
	);
	const plus = el.querySelector<HTMLButtonElement>(
		'[data-map-action="zoom-in"]'
	);
	const zoomLabel = el.querySelector<HTMLElement>('[data-map-zoom]');
	const focusName = el.querySelector<HTMLOutputElement>('[data-map-focus]');
	const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
	const initial = { x: 0, y: 0, z: 0, yaw: -0.24, pitch: 0.39, distance: 28 };
	// A theme can keep the canvas mounted and change data-system on navigation.
	const systems = new Map(
		scene.nodes.map((node) => [node.star?.catalog_id, node])
	);
	let center = systems.get(el.dataset.system) ?? scene.sol;
	let zoom = el.dataset.system && systems.has(el.dataset.system) ? 1.7 : 1;
	let view = {
		...initial,
		x: center.x,
		y: center.y,
		z: center.z,
		distance: initial.distance / zoom,
	};
	let flight: { from: View; to: View; start: number } | undefined;
	let frame = 0;

	function updateReset(target: View) {
		if (!reset) {
			return;
		}
		const atSol = center === scene.sol;
		reset.toggleAttribute('data-at-sol', atSol);
		reset.hidden =
			atSol &&
			Math.abs(zoom - 1) < 0.0001 &&
			Math.abs(target.pitch - initial.pitch) < 0.0001 &&
			Math.abs(Math.sin((target.yaw - initial.yaw) / 2)) < 0.0001;
	}

	function request() {
		if (!frame) {
			frame = requestAnimationFrame(paint);
		}
	}

	function paint(now: number) {
		frame = 0;
		const { clientWidth: w, clientHeight: h } = canvas;
		if (!w || !h) {
			return;
		}
		if (flight) {
			const t = clamp((now - flight.start) / focusDuration, 0, 1);
			view = interpolate(flight.from, flight.to, t);
			if (t < 1) {
				request();
			} else {
				flight = undefined;
			}
		}
		draw(
			{ ...view, distance: view.distance / Math.min(1, w / h) },
			center,
			{
				exploring: Boolean(el.dataset.system),
				presence: !!presence?.checked,
			}
		);
	}

	function move(
		nextZoom: number,
		action: 'zoom' | 'focus' | 'home' = 'zoom'
	) {
		const home = action === 'home';
		const next = clamp(nextZoom, min, max);
		if (action === 'zoom' && zoom === next) {
			return;
		}
		zoom = next;
		if (home) {
			center = scene.sol;
		}
		const { x, y, z } = center;
		const to = home
			? { ...initial }
			: { ...view, x, y, z, distance: initial.distance / zoom };
		// A wheel stream can outrun the frame rate. Apply every zoom delta
		// immediately and coalesce only the paints, as in the Bridge.
		if (action === 'zoom' || reduced.matches) {
			flight = undefined;
			view = to;
		} else {
			flight = { from: view, to, start: performance.now() };
		}
		updateReset(to);
		if (zoomLabel) {
			zoomLabel.textContent = Math.round(zoom * 100) + '%';
		}
		if (minus) {
			minus.disabled = zoom <= min;
		}
		if (plus) {
			plus.disabled = zoom >= max;
		}
		if (focusName && action !== 'zoom') {
			focusName.value = starName(center);
		}
		request();
	}
	function select(system: string) {
		if (el.hasAttribute('data-system') && el.dataset.system !== system) {
			el.dataset.system = system;
			el.dispatchEvent(
				new CustomEvent('helm:select-star', { detail: system })
			);
		}
	}

	function resetView() {
		move(1, 'home');
		select('');
	}

	if (el.hasAttribute('data-system')) {
		new MutationObserver(([change]) => {
			const target = systems.get(el.dataset.system);
			if (!target) {
				move(1, 'home');
			} else if (target !== center) {
				center = target;
				move(change.oldValue ? zoom : Math.max(1.7, zoom), 'focus');
			} else {
				// Sol's page and the homepage can share the same camera.
				request();
			}
		}).observe(el, {
			attributeOldValue: true,
			attributeFilter: ['data-system'],
		});
	}

	function rotate(dx: number, dy: number) {
		if (flight) {
			view = flight.to;
			flight = undefined;
		}
		orbit(view, dx, dy);
		updateReset(view);
		request();
	}
	function hit(event: PointerEvent) {
		const box = canvas.getBoundingClientRect();
		return pick(
			{ x: event.clientX - box.left, y: event.clientY - box.top },
			event.pointerType !== 'mouse'
		);
	}
	let pointer:
		| { id: number; x: number; y: number; dragging: boolean }
		| undefined;
	canvas.onpointerdown = (event) => {
		if (event.button !== 0 || !event.isPrimary) {
			return;
		}
		canvas.setPointerCapture(event.pointerId);
		pointer = {
			id: event.pointerId,
			x: event.clientX,
			y: event.clientY,
			dragging: false,
		};
	};
	canvas.onpointermove = (event) => {
		if (!pointer) {
			if (event.pointerType === 'mouse') {
				canvas.style.cursor = hit(event) ? 'pointer' : 'grab';
			}
			return;
		}
		if (pointer.id !== event.pointerId) {
			return;
		}
		const dx = event.clientX - pointer.x;
		const dy = event.clientY - pointer.y;
		if (!pointer.dragging && Math.hypot(dx, dy) < 5) {
			return;
		}
		pointer.dragging = true;
		canvas.style.cursor = 'grabbing';
		rotate(dx, dy);
		pointer.x = event.clientX;
		pointer.y = event.clientY;
	};
	canvas.onpointerup = (event) => {
		if (pointer?.id !== event.pointerId || pointer.dragging) {
			return;
		}
		const star = hit(event);
		if (star) {
			center = star;
			move(el.dataset.system ? zoom : Math.max(1.7, zoom * 1.6), 'focus');
			select(star.star?.catalog_id ?? '');
		}
	};
	canvas.onlostpointercapture = () => {
		pointer = undefined;
		canvas.style.cursor = '';
	};
	canvas.onwheel = (event) => {
		if (event.ctrlKey) {
			return;
		}
		event.preventDefault();
		move(zoom / wheelFactor(event));
	};
	canvas.onkeydown = (event) => {
		if (event.ctrlKey || event.metaKey || event.altKey) {
			return;
		}
		switch (event.key) {
			case 'ArrowLeft':
				rotate(-24, 0);
				break;
			case 'ArrowRight':
				rotate(24, 0);
				break;
			case 'ArrowUp':
				rotate(0, -24);
				break;
			case 'ArrowDown':
				rotate(0, 24);
				break;
			case 'Home':
				resetView();
				break;
			case '=':
			case '+':
				move(zoom * 1.3);
				break;
			case '-':
				move(zoom / 1.3);
				break;
			default:
				return;
		}
		event.preventDefault();
	};
	presence?.addEventListener('change', request);
	minus?.addEventListener('click', () => move(zoom / 1.3));
	plus?.addEventListener('click', () => move(zoom * 1.3));
	reset?.addEventListener('click', () => {
		canvas.focus({ preventScroll: true });
		resetView();
	});
	move(zoom, 'focus');
	el.hidden = false;
	observeCanvas(ctx, canvas, request);
	el.dataset.mapState = 'ready';
}

document.querySelectorAll<HTMLElement>('.helm-public-map').forEach((el) => {
	mount(el).catch((error) => {
		el.hidden = true;
		el.dataset.mapState = 'error';
		window.console.error(error);
	});
});
