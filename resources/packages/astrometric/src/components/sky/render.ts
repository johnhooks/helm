import type { NavigationTarget, Route, RouteOverlay } from '../../types';
import { ringColors, type ShipRing } from '@helm/ui';
import { chart, plotStar } from './lcars';
import { lights } from './light';
import { rings, type Meridian } from './rings';
import type { Quaternion } from 'three';
import { type activeTarget, arc, bearing, shipMarker } from './routes';
import { clamp, perspective } from './perspective';
import type { View, Hit } from './perspective';

import { projectCatalog, drawLabel, type LabelBox } from './catalog';

export interface SkyScene {
	nodes: NavigationTarget[];
	current: number | null;
	selected: number | null;
	labels: boolean;
	size: number;
	routes: Route[];
	overlays: RouteOverlay[];
	progress: number;
	instrument?: ShipRing;
	target: ReturnType<typeof activeTarget>;
	local: boolean;
	lcars: boolean;
	classic: boolean;
}

export function renderer(ctx: CanvasRenderingContext2D) {
	const light = lights();
	return function draw(
		scene: SkyScene,
		view: View,
		rotation: Quaternion,
		meridians: Meridian[],
		fold?: { from: number; t: number }
	) {
		const { nodes, current, selected, labels, overlays, local } = scene;
		const w = ctx.canvas.clientWidth,
			h = ctx.canvas.clientHeight;
		const { scale } = perspective(view, w, h);
		const positions = new Map<number, Hit>();
		ctx.clearRect(0, 0, w, h);
		if (scene.lcars) {
			chart(ctx, view, w, h);
		} else {
			light.background(ctx, view, w, h);
		}
		if (scene.classic) {
			ctx.fillStyle = '#09090b9c';
			ctx.fillRect(0, 0, w, h);
		}
		const ship = nodes.find((n) => n.nodeId === current);
		if (ship && !local) {
			const opacity = fold ? clamp((fold.t - 0.58) / 0.42, 0, 1) : 1;
			if (opacity > 0) {
				rings(
					ctx,
					view,
					ship,
					rotation,
					meridians,
					scene.classic,
					opacity
				);
			}
		}
		const visible = projectCatalog(
			nodes,
			current,
			view,
			w,
			h,
			scene,
			positions
		);
		const at = current === null ? null : positions.get(current);
		const origin = fold ? positions.get(fold.from) : null;
		// Contract the chart along the confirmed leg. Both endpoints meet at
		// the same time. The ship marker never interpolates through empty space.
		if (fold && origin && at) {
			const dx = at.x - origin.x,
				dy = at.y - origin.y;
			const d2 = dx * dx + dy * dy;
			if (d2 > 1) {
				const mx = (at.x + origin.x) / 2,
					my = (at.y + origin.y) / 2;
				const compression = Math.sin(Math.PI * fold.t) ** 2;
				for (const point of positions.values()) {
					const reach =
						Math.hypot(point.x - mx, point.y - my) / Math.sqrt(d2);
					const gain = clamp((1.25 - reach) / 0.75, 0, 1);
					const amount =
						(((point.x - mx) * dx + (point.y - my) * dy) / d2) *
						compression *
						gain *
						gain;
					point.x -= dx * amount;
					point.y -= dy * amount;
				}
			}
		}
		const focus = new Set(overlays.flatMap((edge) => [edge.from, edge.to]));
		const targetId = scene.target?.nodeId;
		if (!local) {
			const replaced = new Set(
				overlays.map((edge) => edge.canonicalRouteId)
			);
			for (const edge of [...scene.routes, ...overlays]) {
				if (replaced.has(edge.id)) {
					continue;
				}
				const a = positions.get(edge.from),
					b = positions.get(edge.to);
				if (a && b) {
					bearing(ctx, a, b, edge, scene.progress);
				}
			}
		}
		visible.sort((a, b) => b.depth - a.depth);
		for (const hit of visible) {
			const { node, x, y, radius } = hit;
			if (node.kind === 'waypoint') {
				if (local) {
					continue;
				}
				ctx.save();
				ctx.translate(x, y);
				ctx.rotate(Math.PI / 4);
				ctx.strokeStyle = '#c6dcfa';
				ctx.fillStyle = '#060c19';
				ctx.fillRect(-4, -4, 8, 8);
				ctx.strokeRect(-4, -4, 8, 8);
				ctx.restore();
			} else {
				const main = hit === at;
				ctx.globalAlpha = local ? 0.29 : clamp(radius * 0.86, 0.46, 1);
				if (main) {
					ctx.globalAlpha = 1;
				}
				if (fold && main) {
					ctx.globalAlpha = clamp(2 * fold.t - 0.84, 0, 1);
				}
				if (scene.lcars || (scene.classic && !main)) {
					plotStar(
						ctx,
						hit,
						scene.classic || (main && !!scene.instrument)
					);
				} else {
					light.sun(ctx, x, y, radius, node.star?.spectral_class);
				}
				ctx.globalAlpha = 1;
			}
		}
		if (fold && origin && at && scene.lcars) {
			ctx.save();
			ctx.strokeStyle = '#99ccff';
			ctx.globalAlpha = Math.sin(fold.t * Math.PI);
			ctx.lineWidth = 4;
			ctx.translate(at.x, at.y);
			ctx.setLineDash([23, 6]);
			for (const r of [16, 26, 35]) {
				arc(ctx, r + fold.t * 44);
			}
			ctx.restore();
		}
		if (fold && origin && at && !scene.lcars) {
			const t = fold.t;
			ctx.save();
			ctx.globalCompositeOperation = 'lighter';
			ctx.globalAlpha = clamp(1 - t * 2, 0, 1);
			light.sun(ctx, origin.x, origin.y, 22, null);
			ctx.globalAlpha = Math.sin(t * Math.PI) ** 2;
			light.sun(ctx, at.x, at.y, 10 + 37 * Math.sin(t * Math.PI), 'B');
			ctx.restore();
		}
		const boxes: LabelBox[] = [];
		function rank(a: Hit) {
			if (a === at) {
				return 0;
			}
			if (a.node.nodeId === selected || a.node.nodeId === targetId) {
				return 1;
			}
			return focus.has(a.node.nodeId) ? 2 : 3;
		}
		const marked = visible
			.filter((a) => rank(a) < 3 || labels || a.node.kind === 'waypoint')
			.sort((a, b) => rank(a) - rank(b) || a.depth - b.depth);
		for (const hit of marked) {
			const { x, y, node, radius } = hit;
			if ((fold && fold.t < 0.52) || (local && hit !== at)) {
				continue;
			}
			ctx.save();
			ctx.translate(x, y);
			const r = radius + 9;
			const main = hit === at;
			const color = [
				scene.instrument ? ringColors[scene.instrument] : '#ffd080',
				'#fff',
				'#d4d8ff',
				'#a2acc2',
			][rank(hit)];
			ctx.lineWidth = 1.2;
			ctx.strokeStyle = color;
			ctx.fillStyle = color;
			if (main) {
				shipMarker(ctx, r, !!scene.instrument);
			} else if (node.nodeId === selected && node.nodeId !== targetId) {
				ctx.setLineDash([15, 5]);
				arc(ctx, 13);
			} else if (focus.has(node.nodeId) && node.nodeId !== targetId) {
				ctx.strokeStyle = '#d1c7ef';
				ctx.lineWidth = 1.5;
				arc(ctx, r - 2);
			}
			ctx.restore();
			if (
				local ||
				boxes.length >= 26 ||
				x < 0 ||
				x > w ||
				y < 0 ||
				y > h
			) {
				continue;
			}
			ctx.font = (main ? 'bold 12px' : '11px') + ' system-ui';
			if (scene.lcars) {
				ctx.font = 'bold 11px Arial';
			}
			let text = main
				? 'SHIP  /  ' + node.label.toUpperCase()
				: node.label;
			if (!main && node.kind === 'waypoint' && focus.has(node.nodeId)) {
				text = '#' + node.nodeId;
			}
			drawLabel(
				ctx,
				hit,
				text,
				color,
				boxes,
				at,
				!!scene.instrument,
				!main && rank(hit) !== 3
			);
		}
		ctx.lineWidth = 1;
		if (!local && !scene.lcars) {
			const limit = w < 660 ? 56 : 105;
			const step = 10 ** Math.floor(Math.log10(limit / scale));
			const unit =
				step * ([5, 2, 1].find((f) => step * f * scale <= limit) ?? 1);
			ctx.strokeStyle = '#93a4be';
			ctx.fillStyle = '#cfdaea';
			ctx.font = '11px system-ui';
			ctx.fillText(Number(unit.toPrecision(2)) + ' LY', 22, h - 34);
			ctx.beginPath();
			ctx.moveTo(22, h - 30);
			ctx.lineTo(22, h - 26);
			ctx.lineTo(22 + scale * unit, h - 26);
			ctx.lineTo(22 + scale * unit, h - 30);
			ctx.stroke();
		}
		return {
			visible,
			ship: at,
			target:
				targetId === undefined ? undefined : positions.get(targetId),
			showInstruments: !local && (!fold || fold.t >= 0.52),
		};
	};
}
