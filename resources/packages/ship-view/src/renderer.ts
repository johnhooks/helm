import {
	ACESFilmicToneMapping,
	Box3,
	Group,
	MathUtils,
	Mesh,
	OrthographicCamera,
	PerspectiveCamera,
	Raycaster,
	Scene,
	Vector2,
	Vector3,
	WebGLRenderer,
} from 'three';
import { mounts, type PioneerMount } from './variants';
import type { PioneerViewProps } from './pioneer-view';
import { explorer } from './explorer';
import { createDrawing } from './drawing';
import { createOutline } from './outline';
import { hangar } from './lighting';

// Storybook can override the exploration craft and add jump playback.
export interface PioneerDesign {
	name: string;
	accessory?: Accessory;
	frame: () => Group;
	system: (mount: PioneerMount, slug: string) => Group;
	yaw: number;
	pitch: number;
	setup: (
		scene: Scene,
		renderer: WebGLRenderer,
		redraw: () => void
	) => {
		fit: (part: Group) => void;
		distance: (camera: PerspectiveCamera, pivot: Vector3) => number;
		outline?: () => boolean;
		dispose: () => void;
	};
}

export type Accessory = { id: string; build: () => Group };
export interface Viewer {
	update: (
		slots: PioneerViewProps['slots'],
		selected?: PioneerMount,
		accessory?: Accessory
	) => void;
	setDrawing: (enabled: boolean) => void;
	reset: () => void;
	zoom: (factor: number) => void;
	dispose: () => void;
}

const pivot = new Vector3(-0.68, 0, 0);

function release(group: Group) {
	group.removeFromParent();
	for (const piece of group.children) {
		if (piece instanceof Mesh) {
			piece.geometry.dispose();
		}
	}
}

export function createViewer(
	canvas: HTMLCanvasElement,
	select: (key?: PioneerMount) => void,
	design: PioneerDesign = explorer
): Viewer {
	const renderer = new WebGLRenderer({
		canvas,
		alpha: true,
		antialias: true,
		powerPreference: 'low-power',
	});
	renderer.toneMapping = ACESFilmicToneMapping;
	renderer.toneMappingExposure = 1.04;
	const scene = new Scene();
	const outline = createOutline();
	const lighting = hangar(scene, renderer);
	const hull = design.frame();
	lighting.apply(hull);
	scene.add(hull);
	const fitted = new Map<PioneerMount | 'auxiliary', Group>();
	const drawing = design === explorer ? createDrawing(canvas) : undefined;
	let drafting = !!drawing;
	// The jump preview uses perspective. Both Loadout finishes use the
	// same parallel projection, including when picking the hardware.
	const perspective = new PerspectiveCamera(11.5, 1, 0.1, 240);
	const camera = drawing
		? new OrthographicCamera(-1, 1, 1, -1, 1, 21)
		: perspective;
	const ray = new Raycaster();
	let yaw = design.yaw,
		pitch = design.pitch,
		magnification = 1;
	let selected: PioneerMount | undefined;
	let queued = 0;

	const target = new Vector3();
	const focus = new Vector3();
	const environment = design.setup(scene, renderer, schedule);
	environment.fit(hull);
	function draw() {
		queued = 0;
		const width = canvas.clientWidth,
			height = canvas.clientHeight;
		if (!width || !height) {
			return;
		}
		const ratio = drafting
			? 2
			: MathUtils.clamp(window.devicePixelRatio || 1, 1.5, 2);
		if (
			canvas.width !== Math.floor(width * ratio) ||
			canvas.height !== Math.floor(height * ratio)
		) {
			renderer.setDrawingBufferSize(width, height, ratio);
		}
		perspective.aspect = width / height;
		const part = selected && fitted.get(selected);
		target.copy(pivot);
		perspective.position.setFromSphericalCoords(
			1,
			Math.PI / 2 - pitch,
			yaw
		);
		perspective.lookAt(0, 0, 0);
		const distance =
			environment.distance(perspective, target) / magnification;
		if (part && magnification > 1) {
			target.lerp(focus, Math.min(1, (magnification - 1) * 0.64));
		}
		if (camera instanceof OrthographicCamera) {
			const half =
				distance * Math.tan(MathUtils.degToRad(perspective.fov / 2));
			camera.top = half;
			camera.bottom = -half;
			camera.right = half * perspective.aspect;
			camera.left = -camera.right;
			camera.position
				.copy(perspective.position)
				.multiplyScalar(11)
				.add(target);
			camera.quaternion.copy(perspective.quaternion);
		} else {
			camera.position.multiplyScalar(distance).add(target);
		}
		camera.updateProjectionMatrix();
		if (drafting && drawing) {
			drawing.draw(renderer, camera);
			return;
		}
		renderer.render(scene, camera);
		if (environment.outline?.() ?? true) {
			outline.draw(renderer, camera);
		}
	}
	function schedule() {
		if (!queued) {
			queued = requestAnimationFrame(draw);
		}
	}
	function update(
		slots: PioneerViewProps['slots'],
		selection?: PioneerMount,
		accessory: Accessory | undefined = design.accessory
	) {
		const previous = selected && fitted.get(selected);
		let changed = false;
		function mount(
			key: PioneerMount | 'auxiliary',
			slug: string,
			build: () => Group
		) {
			const old = fitted.get(key);
			if (old?.name === slug) {
				return;
			}
			const group = build();
			if (key !== 'auxiliary') {
				group.userData.mount = key;
			}
			lighting.apply(group);
			environment.fit(group);
			if (old) {
				release(old);
			}
			fitted.set(key, group);
			scene.add(group);
			changed = true;
		}
		for (const key of mounts) {
			const slug = slots[key].slug;
			mount(key, slug, () => design.system(key, slug));
		}
		if (accessory) {
			mount('auxiliary', accessory.id, accessory.build);
		} else {
			const old = fitted.get('auxiliary');
			if (old) {
				release(old);
				fitted.delete('auxiliary');
				changed = true;
			}
		}
		if (changed) {
			renderer.shadowMap.needsUpdate = true;
		}
		if (changed || selected !== selection) {
			const part = selection && fitted.get(selection);
			if (part && part !== previous) {
				new Box3().setFromObject(part).getCenter(focus);
			}
			const color = lighting.inspect(
				part,
				selection && slots[selection].tone
			);
			const groups = [hull, ...fitted.values()];
			drawing?.update(groups, slots, selection);
			outline.update(groups, part, color);
			schedule();
		}
		selected = selection;
	}
	function orbit(dx: number, dy: number) {
		yaw += dx;
		pitch = MathUtils.clamp(pitch + dy, -1.48, 1.48);
		schedule();
	}
	function zoom(factor: number) {
		magnification = MathUtils.clamp(magnification * factor, 0.55, 3.1);
		schedule();
	}
	function reset() {
		yaw = design.yaw;
		pitch = design.pitch;
		magnification = 1;
		schedule();
	}
	function pick(x: number, y: number) {
		const rect = canvas.getBoundingClientRect();
		ray.setFromCamera(
			new Vector2(
				(2 * (x - rect.left)) / rect.width - 1,
				1 - (2 * (y - rect.top)) / rect.height
			),
			camera
		);
		const hit = ray
			.intersectObjects(scene.children, true)
			.find((item) => item.object instanceof Mesh);
		const key = hit?.object.parent?.userData.mount;
		select(key);
	}
	const controller = new AbortController();
	const { signal } = controller;
	const pointers = new Map<number, Vector2>();
	let tap: Vector2 | undefined;
	canvas.addEventListener(
		'pointerdown',
		(e) => {
			if (e.button !== 0) {
				return;
			}
			canvas.setPointerCapture(e.pointerId);
			pointers.set(e.pointerId, new Vector2(e.clientX, e.clientY));
			tap =
				pointers.size === 1
					? pointers.get(e.pointerId)?.clone()
					: undefined;
		},
		{ signal }
	);
	canvas.addEventListener(
		'pointermove',
		(e) => {
			const old = pointers.get(e.pointerId);
			if (!old) {
				return;
			}
			const next = new Vector2(e.clientX, e.clientY);
			if (tap && tap.distanceTo(next) < 5) {
				return;
			}
			tap = undefined;
			if (pointers.size === 1) {
				orbit((old.x - next.x) * 0.009, (next.y - old.y) * 0.009);
			}
			if (pointers.size === 2) {
				const other = Array.from(pointers.values()).find(
					(p) => p !== old
				)!;
				zoom(
					next.distanceTo(other) / Math.max(1, old.distanceTo(other))
				);
			}
			pointers.set(e.pointerId, next);
		},
		{ signal }
	);
	canvas.addEventListener(
		'pointerup',
		(e) => {
			if (pointers.delete(e.pointerId) && tap) {
				pick(e.clientX, e.clientY);
			}
			tap = undefined;
		},
		{ signal }
	);
	canvas.addEventListener(
		'lostpointercapture',
		(e) => {
			pointers.delete(e.pointerId);
			tap = undefined;
		},
		{ signal }
	);
	canvas.addEventListener(
		'wheel',
		(e) => {
			if (e.ctrlKey || e.metaKey) {
				return;
			}
			e.preventDefault();
			zoom(Math.exp(-e.deltaY * 0.0015));
		},
		{ passive: false, signal }
	);
	canvas.addEventListener(
		'keydown',
		(e) => {
			switch (e.key) {
				case 'ArrowLeft':
					orbit(0.15, 0);
					break;
				case 'ArrowRight':
					orbit(-0.15, 0);
					break;
				case 'ArrowUp':
					orbit(0, 0.14);
					break;
				case 'ArrowDown':
					orbit(0, -0.14);
					break;
				case '+':
				case '=':
					zoom(1.25);
					break;
				case '-':
					zoom(0.8);
					break;
				case 'Home':
					reset();
					break;
				default:
					return;
			}
			e.preventDefault();
		},
		{ signal }
	);
	const observer = new ResizeObserver(schedule);
	observer.observe(canvas);
	return {
		setDrawing(enabled) {
			if (!drawing || drafting === enabled) {
				return;
			}
			drafting = enabled;
			schedule();
		},
		update,
		zoom,
		reset,
		dispose: () => {
			controller.abort();
			observer.disconnect();
			cancelAnimationFrame(queued);
			for (const group of [hull, ...fitted.values()]) {
				release(group);
			}
			drawing?.dispose();
			environment.dispose();
			outline.dispose();
			lighting.dispose();
			renderer.dispose();
			renderer.forceContextLoss();
		},
	};
}
