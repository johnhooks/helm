import type { NavigationTarget } from '../../types';
import {
	drawLabel,
	starTarget,
	projectCatalog,
	type LabelBox,
} from './catalog';
import { lights } from './light';
import { clamp, nearby, type Hit, type Point, type View } from './perspective';

// Coordinates in light years, spectral class, homepage label and optional
// name for stars that are only labeled while exploring a system.
// Numeric IDs are local to this chart, independent of any player's graph.
export type PublicCatalog = Record<
	string,
	[number, number, number, string, string | null, string?]
>;

// The theme supplies a display radius for each occupied system.
export function publicScene(
	catalog: PublicCatalog,
	shipRadii: Record<string, number>
) {
	const nodes = Object.entries(catalog).map(
		([key, [x, y, z, spectral, label, name]], id) => {
			const target = starTarget({
				id,
				node_id: id,
				title: label ?? name ?? '',
				catalog_id: key,
				spectral_class: spectral,
				x,
				y,
				z,
				radius: null,
				mass: null,
				node_type: 'system',
			});
			target.label = label ?? '';
			return target;
		}
	);
	const sol = nodes.find((node) => node.star?.catalog_id === 'SOL');
	if (!sol) {
		throw new Error('The star catalog is missing Sol.');
	}
	return { nodes, sol, shipRadii };
}

export function starName(node: NavigationTarget) {
	return (
		node.star?.title ||
		node.label ||
		node.star?.catalog_id.replaceAll('_', ' ') ||
		''
	);
}

// Prioritize physical neighbors. A distant star can project right beside
// the selected system, especially when looking along the galactic plane.
export function nearbyLabels(
	visible: Hit[],
	center: NavigationTarget,
	w: number,
	h: number
) {
	const distance = ({ node }: Hit) =>
		Math.hypot(node.x - center.x, node.y - center.y, node.z - center.z);
	const compact = w < 670;
	const candidates = visible
		.filter(
			({ node, x, y }) =>
				node !== center &&
				node.star?.title &&
				x > (compact ? 32 : w * 0.2) &&
				x < w - (compact ? 32 : w * 0.14) &&
				y > h * 0.1 &&
				y < h * 0.85 - 32
		)
		.sort((a, b) => distance(a) - distance(b));

	// Leave room for the selected star and for tapping a label on a phone.
	const labels: Hit[] = [];
	const pivot = visible.find((hit) => hit.node === center);
	for (const hit of candidates) {
		const crowded = (other: Hit) =>
			Math.abs(hit.x - other.x) < 86 && Math.abs(hit.y - other.y) < 44;
		if ((pivot && crowded(pivot)) || labels.some(crowded)) {
			continue;
		}
		labels.push(hit);
		if (labels.length === (compact ? 3 : 7)) {
			break;
		}
	}
	return labels;
}

export function publicRenderer(
	ctx: CanvasRenderingContext2D,
	scene: ReturnType<typeof publicScene>
) {
	const light = lights();
	let visible: Hit[] = [];
	const boxes: LabelBox[] = [];

	function draw(
		view: View,
		center: NavigationTarget,
		{ exploring, presence }: { exploring: boolean; presence: boolean }
	) {
		const w = ctx.canvas.clientWidth;
		const h = ctx.canvas.clientHeight;
		light.background(ctx, view, w, h);
		visible = projectCatalog(scene.nodes, center.nodeId, view, w, h, {
			size: 1.4,
		});
		visible.sort((a, b) => b.depth - a.depth);
		const labels = exploring
			? nearbyLabels(visible, center, w, h)
			: visible.filter((hit) => hit.node.label);
		const namedRadius = clamp((h * 0.13) / view.distance, 1, 3);
		for (const hit of visible) {
			const star = hit.node.star;
			const occupiedRadius =
				presence && star && scene.shipRadii[star.catalog_id];
			if (presence) {
				// Only ship presence affects size, even at the camera's pivot.
				hit.radius = occupiedRadius || 0.85;
			} else if (labels.includes(hit)) {
				hit.radius = Math.max(hit.radius, namedRadius);
			}
			ctx.globalAlpha = clamp(hit.radius * 0.86, 0.46, 1);
			light.sun(
				ctx,
				hit.x,
				hit.y,
				hit.radius,
				occupiedRadius ? 'G' : star?.spectral_class
			);
		}
		ctx.globalAlpha = 1;
		boxes.length = 0;
		const pivot = visible.find((hit) => hit.node === center);
		if (pivot) {
			ctx.font = 'bold 14px system-ui';
			drawLabel(ctx, pivot, starName(center), '#ffd080', boxes, pivot);
		}
		ctx.font = '13px system-ui';
		for (const hit of labels) {
			if (hit !== pivot) {
				drawLabel(
					ctx,
					hit,
					starName(hit.node),
					'#b7c6dd',
					boxes,
					pivot
				);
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
