import { clamp, horizon, type Hit, type View } from './perspective';

const TAU = 2 * Math.PI;
const spectrum: Record<string, string> = {
	O: '#8888ff',
	B: '#99bbff',
	A: '#ccddff',
	F: '#eeeaff',
	G: '#ffcc66',
	K: '#ff9966',
	M: '#ff7766',
};

export function plotStar(
	ctx: CanvasRenderingContext2D,
	hit: Hit,
	classic = false
) {
	const { x, y, radius, node } = hit;
	const tone = spectrum[node.star?.spectral_class?.[0] ?? ''] ?? '#ccccff';
	const r = classic ? radius : Math.min(radius * 1.25, radius + 1);
	ctx.fillStyle = tone;
	if (r < 1.2) {
		ctx.fillRect(x - r, y - r, 2 * r, 2 * r);
		return;
	}
	ctx.beginPath();
	ctx.arc(x, y, r, 0, TAU);
	ctx.fill();
	if (r < 4 || classic) {
		return;
	}
	ctx.save();
	ctx.strokeStyle = tone;
	ctx.lineWidth = 1;
	ctx.beginPath();
	ctx.arc(x, y, r + 3, 0, TAU);
	ctx.stroke();
	ctx.restore();
}

// The dotted equator stays at infinity.
export function chart(
	ctx: CanvasRenderingContext2D,
	view: View,
	w: number,
	h: number
) {
	ctx.fillStyle = '#050508';
	ctx.fillRect(0, 0, w, h);
	const band = horizon(view, w, h);
	ctx.save();
	if (band.y > -100 && band.y < h + 100) {
		ctx.fillStyle = '#9999cc';
		for (let x = 0; x < w; x += 5) {
			const az = band.longitude(x);
			for (let j = -13; j <= 13; j++) {
				const energy =
					0.4 +
					Math.cos(az * 9 + j * 0.1) * 0.18 +
					Math.sin(az * 24 + j * 0.4) * 0.15;
				const y = j * 5 + Math.sin(az * 6) * 12;
				ctx.globalAlpha = clamp(
					energy * 0.38 * (1 - Math.abs(j) / 14),
					0,
					1
				);
				ctx.fillRect(x, band.y + y, 1.4, 1.4);
			}
		}
	}
	ctx.restore();
}
