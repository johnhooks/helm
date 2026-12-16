import type { StarNode } from '@helm/types';
import type { NavigationTarget } from '../../types';
import { clamp, perspective, type Hit, type View } from './perspective';

const strength: Record<string, number> = { M: 0.67, K: 0.86 };

export function starTarget(star: StarNode): NavigationTarget {
	return {
		kind: 'star',
		nodeId: star.node_id,
		label: star.title,
		x: star.x,
		y: star.y,
		z: star.z,
		star,
	};
}

export function projectCatalog(
	nodes: NavigationTarget[],
	current: number | null,
	view: View,
	w: number,
	h: number,
	{
		size,
		classic,
		lcars,
		local,
	}: { size: number; classic?: boolean; lcars?: boolean; local?: boolean },
	positions?: Map<number, Hit>
) {
	const { project, scale } = perspective(view, w, h);
	const visible: Hit[] = [];
	for (const node of nodes) {
		const p = project(node);
		if (!p) {
			continue;
		}
		const main = node.nodeId === current;
		if (local && main) {
			continue;
		}
		const spectral = node.star?.spectral_class?.[0] ?? '';

		const energy =
			(strength[spectral] ?? 1.3) *
			clamp(Math.sqrt(node.star?.radius ?? 1), 0.65, 2);
		let radius = clamp((0.25 + 8 / p.depth) * energy * size, 0.52, 6);
		if (classic) {
			radius = clamp(radius * 1.4, 0.65, 5);
		}
		if (main) {
			// Ease into a size limit so the marker and alignment arcs
			// stay legible even at minimum camera distance.
			const limit = lcars || classic ? 17 : 26;
			radius = Math.max(4, limit * Math.tanh((scale * 0.043) / limit));
		}
		if (node.kind === 'waypoint') {
			radius = 5;
		}
		const hit = { ...p, node, radius };
		positions?.set(node.nodeId, hit);
		if (
			p.x >= -radius * 5 &&
			p.y >= -radius * 5 &&
			p.x < w + radius * 5 &&
			p.y < h + radius * 5
		) {
			visible.push(hit);
		}
	}

	return visible;
}

export type LabelBox = { x: number; y: number; w: number; hit: Hit };

export function drawLabel(
	ctx: CanvasRenderingContext2D,
	hit: Hit,
	text: string,
	color: string,
	boxes: LabelBox[],
	at?: Hit | null,
	instrument = false,
	allowAbove = false
) {
	const { x, y, radius } = hit;
	const main = hit === at;
	const w = ctx.canvas.clientWidth;
	const r = radius + 9;
	const width = ctx.measureText(text).width;
	const left = clamp(x - width / 2, 4, Math.max(4, w - width - 4));
	const below = y + r + (main && instrument ? 26 : 19);
	const choices = !allowAbove ? [below] : [below, y - r - 11];
	const top = choices.find((baseline) => {
		if (
			!main &&
			at &&
			Math.abs(baseline - at.y) < at.radius + 38 &&
			Math.abs(x - at.x) < at.radius + width / 2 + (instrument ? 23 : 12)
		) {
			return false;
		}
		return !boxes.some(
			(box) =>
				Math.abs(box.y - baseline) < 16 &&
				left + width + 8 > box.x &&
				left < box.x + box.w + 8
		);
	});
	if (top === undefined) {
		return;
	}
	boxes.push({ x: left, y: top, w: width, hit });
	ctx.strokeStyle = '#03050be0';
	ctx.lineWidth = 4;
	ctx.strokeText(text, left, top);
	ctx.fillStyle = color;
	ctx.fillText(text, left, top);
}
