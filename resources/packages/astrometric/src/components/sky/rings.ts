// The canvas map only needs the math classes, not the ship's WebGL renderer.
import { Quaternion } from 'three/src/math/Quaternion.js';
import { Vector3 } from 'three/src/math/Vector3.js';
import type { Position3D, Route } from '../../types';
import { DEFAULT_DISTANCE_RINGS } from '../../constants';
import { clamp, perspective, type View } from './perspective';

const ranges = [
	...DEFAULT_DISTANCE_RINGS.map((r) => r.distance).reverse(),
	1,
	0.5,
	0.25,
	0.1,
	0.05,
	0.025,
];

// Once the ship reaches the destination, sight back along the same route.
export function routeBearing(legs: Route[], current: number | null) {
	const destination = legs.at(-1)?.to;
	return destination === current ? legs[0].from : destination;
}

// Tilt the ship's horizontal reference plane through the selected fix.
// A directly overhead fix can use either meridian.
export function alignment(origin?: Position3D, target?: Position3D) {
	const q = new Quaternion();
	if (!origin || !target) {
		return q;
	}
	const dx = target.x - origin.x,
		dy = target.y - origin.y,
		dz = target.z - origin.z;
	const run = Math.hypot(dx, dz);
	const axis = run
		? new Vector3(-dz / run, 0, dx / run)
		: new Vector3(0, 0, 1);
	return q.setFromAxisAngle(axis, Math.atan2(dy, run));
}

export interface Meridian {
	radius: number;
	alpha: number;
}

// A wheel step changes distance by a ratio, so use geometric midpoints.
// After a crossing, require ~18% travel to cross that boundary in reverse.
const boundaries = ranges.slice(1).map((r, i) => Math.sqrt(r * ranges[i]));
export function createMeridian() {
	let index: number | undefined;
	let previous = 0;
	let start = 0;
	return (
		distance: number,
		aspect: number,
		now: number,
		reduced: boolean
	): Meridian[] => {
		const span = distance * 0.5 * Math.min(1, aspect);
		const margin = index === undefined ? 1 : 1.085;
		let next = index ?? 0;
		while (next < boundaries.length && span < boundaries[next] / margin) {
			next++;
		}
		while (next > 0 && span > boundaries[next - 1] * margin) {
			next--;
		}
		if (next !== index) {
			previous = ranges[index ?? next];
			index = next;
			start = now;
		}
		const radius = ranges[next];
		// Finish the handoff even if the pilot stops exactly at the edge.
		const t = clamp((now - start) / 84, 0, 1);
		if (reduced || t === 1 || previous === radius) {
			previous = radius;
			return [{ radius, alpha: 1 }];
		}
		const alpha = t * t * (3 - 2 * t);
		return [
			{ radius: previous, alpha: 1 - alpha },
			{ radius, alpha },
		];
	};
}

export function rings(
	ctx: CanvasRenderingContext2D,
	view: View,
	ship: Position3D,
	rotation: Quaternion,
	meridians: Meridian[],
	classic: boolean,
	opacity: number
) {
	const w = ctx.canvas.clientWidth,
		h = ctx.canvas.clientHeight;
	const { project } = perspective(view, w, h);
	// Reference marks keep their radii. On close approach subdivide
	// inside 2.5 LY without replacing the original gimbal.
	const point = new Vector3();
	function fix(angle: number, r: number, vertical = false) {
		const span = r * Math.sin(angle);
		point
			.set(r * Math.cos(angle), vertical ? span : 0, vertical ? 0 : span)
			.applyQuaternion(rotation);
		point.x += ship.x;
		point.y += ship.y;
		point.z += ship.z;
		return project(point);
	}
	function circle(r: number, vertical: boolean) {
		ctx.beginPath();
		let drawing = false;
		for (let j = 0; j <= 160; j++) {
			const p = fix((j * Math.PI) / 80, r, vertical);
			if (!p) {
				drawing = false;
				continue;
			}
			if (drawing) {
				ctx.lineTo(p.x, p.y);
			} else {
				ctx.moveTo(p.x, p.y);
			}
			drawing = true;
		}
		ctx.stroke();
	}
	ctx.save();
	const origin = project(ship);
	if (origin) {
		ctx.lineWidth = 1.5;
		ctx.strokeStyle = '#cc99cc';
		for (const { radius, alpha } of meridians) {
			ctx.globalAlpha = opacity * alpha * (classic ? 0.86 : 0.65);
			circle(radius, true);
		}
	}
	for (const r of ranges) {
		const major = r === 10;
		const reveal = r >= 2.5 ? 1 : clamp(12 - view.distance / r, 0, 1);
		const fade = clamp((view.distance / r - 0.35) * 2, 0, 1);
		if (!reveal || !fade) {
			continue;
		}
		ctx.globalAlpha = opacity * (classic ? 0.85 : 0.56) * reveal * fade;
		ctx.lineWidth = major ? 1.55 : 0.9;
		ctx.strokeStyle = major ? '#99ccff' : '#527593';
		circle(r, false);
		const label = fix(-view.yaw - 0.16, r);
		if (label && label.x < w - 54 && label.x > 0) {
			ctx.font = major ? '12px sans-serif' : '10px sans-serif';
			ctx.fillStyle = major ? '#99ccff' : '#88acc7';
			const text = Number(r.toPrecision(3)) + ' ly';
			ctx.fillText(text, label.x + 8, label.y + 4);
		}
	}
	ctx.restore();
}
