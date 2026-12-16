import type { NavigationTarget } from '../../types';
import {
	drawLabel,
	starTarget,
	projectCatalog,
	type LabelBox,
} from './catalog';
import { lights } from './light';
import { clamp, nearby, type Hit, type Point, type View } from './perspective';

// Coordinates in light years, spectral class and optional chart label.
// Numeric IDs are local to this chart, independent of any player's graph.
export type PublicCatalog = Record<
	string,
	[number, number, number, string, string | null]
>;

// Themes choose a ring color for each occupied catalog system.
export function publicScene(
	catalog: PublicCatalog,
	occupied: Record<string, string>
) {
	const nodes = Object.entries(catalog).map(
		([key, [x, y, z, spectral, name]], id) =>
			starTarget({
				id,
				node_id: id,
				title: name ?? '',
				catalog_id: key,
				spectral_class: spectral,
				x,
				y,
				z,
				radius: null,
				mass: null,
				node_type: 'system',
			})
	);
	const sol = nodes.find((node) => node.star?.catalog_id === 'SOL');
	if (!sol) {
		throw new Error('The star catalog is missing Sol.');
	}
	return { nodes, sol, occupied };
}

export function starName(node: NavigationTarget) {
	return node.label || node.star?.catalog_id.replaceAll('_', ' ') || '';
}

export function publicRenderer(
	ctx: CanvasRenderingContext2D,
	scene: ReturnType<typeof publicScene>
) {
	const light = lights();
	let visible: Hit[] = [];
	const boxes: LabelBox[] = [];

	function draw(view: View, center: NavigationTarget) {
		const w = ctx.canvas.clientWidth;
		const h = ctx.canvas.clientHeight;
		light.background(ctx, view, w, h);
		visible = projectCatalog(scene.nodes, center.nodeId, view, w, h, {
			size: 1.4,
		});
		visible.sort((a, b) => b.depth - a.depth);
		const namedRadius = clamp((h * 0.13) / view.distance, 1, 3);
		for (const hit of visible) {
			if (hit.node.label) {
				hit.radius = Math.max(hit.radius, namedRadius);
			}
			ctx.globalAlpha = clamp(hit.radius * 0.86, 0.46, 1);
			light.sun(
				ctx,
				hit.x,
				hit.y,
				hit.radius,
				hit.node.star?.spectral_class
			);
		}
		ctx.globalAlpha = 1;
		ctx.lineWidth = 1.8;
		for (const { node, x, y, radius } of visible) {
			const color = node.star && scene.occupied[node.star.catalog_id];
			if (color) {
				ctx.strokeStyle = color;
				ctx.beginPath();
				ctx.arc(x, y, radius + 10, 0, 2 * Math.PI);
				ctx.stroke();
			}
		}
		boxes.length = 0;
		const pivot = visible.find((hit) => hit.node === center);
		if (pivot) {
			ctx.font = 'bold 14px system-ui';
			drawLabel(ctx, pivot, starName(center), '#ffd080', boxes, pivot);
		}
		ctx.font = '13px system-ui';
		for (const hit of visible) {
			if (hit !== pivot && hit.node.label) {
				drawLabel(ctx, hit, hit.node.label, '#b7c6dd', boxes, pivot);
			}
		}
	}

	function pick(point: Point, touch: boolean) {
		const label = boxes.find(
			({ x, y, w }) =>
				point.x >= x &&
				point.x <= x + w &&
				point.y >= y - 14 &&
				point.y <= y + 3
		);
		return (label?.hit ?? nearby(visible, point, touch)[0])?.node;
	}
	return { draw, pick };
}
