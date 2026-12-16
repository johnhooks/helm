import type { NavigationTarget, Position3D } from '../../types';

export type View = Position3D & {
	yaw: number;
	pitch: number;
	distance: number;
};
export type Point = { x: number; y: number };
export type Hit = Point & {
	node: NavigationTarget;
	radius: number;
	depth: number;
};
export const clamp = (value: number, min: number, max: number) =>
	Math.max(min, Math.min(max, value));

export function orbit(view: View, dx: number, dy: number) {
	view.yaw -= dx * 0.005;
	view.pitch = clamp(view.pitch + dy * 0.005, -1.55, 1.55);
}

export function home(at: Position3D): View {
	return {
		x: at.x,
		y: at.y,
		z: at.z,
		yaw: 0,
		pitch: Math.PI / 6,
		distance: 20,
	};
}

// Search and reload keep the ship as the pivot. Put the target across
// the line of sight and allow room for the anchored menu.
export function sight(
	ship: Position3D,
	target: Position3D,
	aspect: number
): View {
	const dx = target.x - ship.x,
		dy = target.y - ship.y,
		dz = target.z - ship.z;
	const range = Math.hypot(dx, dy, dz);
	if (!range) {
		return home(ship);
	}
	return {
		...home(ship),
		yaw: Math.atan2(-dz, dx),
		pitch: 0.47,
		distance: Math.max(1.4, (range * 3.25) / Math.min(1, aspect)),
	};
}

// Orient the sightline across the itinerary, including bends at waypoints.
export function frame(points: Position3D[], aspect: number): View {
	const a = points[0],
		b = points[points.length - 1];
	const middle = {
		x: (a.x + b.x) / 2,
		y: (a.y + b.y) / 2,
		z: (a.z + b.z) / 2,
	};
	const radius = Math.max(
		...points.map((p) =>
			Math.hypot(p.x - middle.x, p.y - middle.y, p.z - middle.z)
		)
	);
	return {
		...middle,
		yaw: Math.atan2(a.z - b.z, b.x - a.x),
		pitch: 0.4,
		distance: Math.max(0.9, (radius * 3.6) / Math.min(1, aspect)),
	};
}

export function perspective(view: View, width: number, height: number) {
	const { yaw, pitch, distance } = view;
	const co = Math.cos(yaw),
		si = Math.sin(yaw),
		cp = Math.cos(pitch),
		sp = Math.sin(pitch);
	const focal = height * 0.94;
	function project(p: Position3D) {
		const x = p.x - view.x,
			y = p.y - view.y,
			z = p.z - view.z;
		const back = si * x + co * z;
		const depth = distance - back * cp - sp * y;
		if (depth <= 0.02) {
			return null;
		}
		const scale = focal / depth;
		return {
			x: width / 2 + (co * x - si * z) * scale,
			y: height * 0.47 - (cp * y - sp * back) * scale,
			depth,
		};
	}
	function pan(dx: number, dy: number) {
		const step = distance / focal;
		view.x -= step * (co * dx + si * sp * dy);
		view.z += step * (si * dx - co * sp * dy);
		view.y += step * cp * dy;
	}
	return { project, pan, scale: focal / distance };
}

export function nearby(hits: Hit[], p: Point, touch = false) {
	return hits
		.map((hit) => ({ hit, d: Math.hypot(hit.x - p.x, hit.y - p.y) }))
		.filter(({ hit, d }) => d < Math.max(hit.radius + 5, touch ? 22 : 11))
		.sort((a, b) => a.d - b.d || a.hit.depth - b.hit.depth)
		.map(({ hit }) => hit);
}

export function interpolate(a: View, b: View, t: number): View {
	const delta = b.yaw - a.yaw;
	const ease = t * t * (3 - 2 * t);
	return {
		x: a.x + (b.x - a.x) * ease,
		y: a.y + (b.y - a.y) * ease,
		z: a.z + (b.z - a.z) * ease,
		yaw: a.yaw + Math.atan2(Math.sin(delta), Math.cos(delta)) * ease,
		pitch: a.pitch + (b.pitch - a.pitch) * ease,
		distance: a.distance * (b.distance / a.distance) ** ease,
	};
}

// The old sky sphere's Y=0 equator seen through the catalog camera.
// At infinity only orientation matters. Yaw changes longitude, never tilt.
export function horizon({ yaw, pitch }: View, w: number, h: number) {
	const focal = h * 0.94;
	const cos = Math.cos(pitch);
	return {
		y: h * 0.47 - focal * Math.tan(pitch),
		longitude: (x: number) => Math.atan(((x - w / 2) * cos) / focal) - yaw,
		pixelsPerRadian: focal / (cos * cos),
	};
}
