import type { ShipRing } from '@helm/ui';
import type { Route, RouteOverlay } from '../../types';
import type { Hit } from './perspective';

// Resolve the canvas endpoint and its SVG together. A graph update can
// arrive before or after the action, so never infer a target from a plan.
export function activeTarget(
	instrument: ShipRing | undefined,
	overlays: RouteOverlay[]
) {
	if (instrument !== 'jump' && instrument !== 'transmit') {
		return undefined;
	}
	const type = instrument === 'jump' ? 'jump' : 'scan';
	const leg = overlays.find(
		(edge) => edge.type === type && edge.state === 'active'
	);
	if (!leg) {
		return undefined;
	}
	return {
		nodeId: leg.to,
		kind: type === 'jump' ? 'jump-target' : 'scan',
	} as const;
}

const turn = Math.PI * 2;
export function arc(
	ctx: CanvasRenderingContext2D,
	r: number,
	start = 0,
	end = turn
) {
	ctx.beginPath();
	ctx.arc(0, 0, r, start, end);
	ctx.stroke();
}

export function bearing(
	ctx: CanvasRenderingContext2D,
	a: Hit,
	b: Hit,
	route: Route,
	progress: number
) {
	const { type, state } = route;
	const length = Math.hypot(b.x - a.x, b.y - a.y);
	const error = state === 'failed';
	const active = state === 'active';
	const normal = type === 'scan' ? '#ddb3ff' : '#93ceff';
	const ink = error ? '#ff896b' : normal;
	ctx.save();
	ctx.translate(a.x, a.y);
	ctx.rotate(Math.atan2(b.y - a.y, b.x - a.x));
	ctx.strokeStyle = ink;
	ctx.fillStyle = ink;

	const start = a.radius + 6,
		end = length - b.radius - 7;
	const span = end - start;
	function stroke(x: number, y: number, width: number, opacity: number) {
		if (y <= x) {
			return;
		}
		ctx.globalAlpha = opacity;
		ctx.lineWidth = width;
		ctx.beginPath();
		ctx.moveTo(x, 0);
		ctx.lineTo(y, 0);
		ctx.stroke();
	}
	ctx.lineCap = 'round';
	if (type === 'scan' && state !== 'complete') {
		// Two short bearing marks leave an unambiguous gap. Distance along
		// this line never represents unconfirmed travel or a discovery.
		if (!error && span > 24) {
			const tip = Math.min(76, span * 0.25);
			ctx.setLineDash([Math.max(4, tip / 4), 5]);
			stroke(start, start + tip, active ? 3 : 2, 0.8);
			stroke(end - tip * 0.6, end, 2, 0.46);
		}
		ctx.translate(length, 0);
	} else {
		if (state === 'planned' || error) {
			ctx.setLineDash(error ? [2, 6] : [9, 7]);
		}
		let opacity = route.selected ? 0.6 : 0.33;
		if (state === 'complete') {
			opacity = type === 'scan' ? 0.85 : 0.45;
		}
		if (active && type === 'jump') {
			// Light closes symmetrically on the midpoint as the fields align.
			const charge = Math.max(0, span) * (0.08 + progress * 0.42);
			ctx.shadowColor = ink;
			ctx.shadowBlur = 8;
			stroke(start, end, 4, 0.3);
			stroke(start, start + charge, 4, 1);
			stroke(end - charge, end, 4, 1);
			ctx.strokeStyle = '#e5f8ff';
			stroke(start, start + charge, 1.3, 1);
			stroke(end - charge, end, 1.3, 1);
			if (span > 45) {
				ctx.lineWidth = 2;
				ctx.globalAlpha = 1;
				for (const side of [-1, 1]) {
					const x =
						(start + end) / 2 + side * (4 + 8 * (1 - progress));
					ctx.beginPath();
					ctx.moveTo(x + side * 5, -6);
					ctx.lineTo(x, 0);
					ctx.lineTo(x + side * 5, 6);
					ctx.stroke();
				}
			}
		} else {
			stroke(start, end, route.selected ? 3 : 2, opacity);
		}
	}
	if (error && route.selected) {
		if (type === 'jump') {
			ctx.translate(length / 2, 0);
		}
		ctx.setLineDash([]);
		ctx.lineWidth = 2;
		ctx.beginPath();
		ctx.moveTo(-6, -6);
		ctx.lineTo(6, 6);
		ctx.moveTo(-6, 6);
		ctx.lineTo(6, -6);
		ctx.stroke();
	}
	ctx.restore();
}

// The live SVG replaces these brackets while the arrow stays on the map.
export function shipMarker(
	ctx: CanvasRenderingContext2D,
	r: number,
	working: boolean
) {
	if (!working) {
		ctx.lineWidth = 1.3;
		for (let i = 0; i < 4; i++) {
			const angle = (i * Math.PI) / 2;
			arc(ctx, r, angle - 0.24, angle + 0.24);
		}
	}
	const edge = r + (working ? 8 : 0);
	ctx.beginPath();
	ctx.moveTo(0, -edge - 19);
	ctx.lineTo(7, -edge - 5);
	ctx.lineTo(0, -edge - 8);
	ctx.lineTo(-7, -edge - 5);
	ctx.fill();
}
