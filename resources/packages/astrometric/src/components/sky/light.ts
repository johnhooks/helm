import { clamp, horizon } from './perspective';
import type { View } from './perspective';

function texture(width: number, height = width) {
	const canvas = document.createElement('canvas');
	canvas.width = width;
	canvas.height = height;
	return canvas.getContext('2d')!;
}

function generator() {
	let seed = 16381;
	return () => {
		seed = (seed * 16807) % 2147483647;
		return seed / 2147483647;
	};
}

// Distant dust and grain have no selectable objects or local parallax.
function dust() {
	const random = generator();
	const w = 1536,
		h = 512;
	const ctx = texture(w, h);
	for (let octave = 0; octave < 7; octave++) {
		const s = 2 ** octave;
		const layer = texture(12 * s, 4 * s);
		const data = layer.createImageData(12 * s, 4 * s);
		for (let i = 0; i < data.data.length; i += 4) {
			data.data[i] = data.data[i + 1] = data.data[i + 2] = 255;
			data.data[i + 3] = random() * 255;
		}
		layer.putImageData(data, 0, 0);
		ctx.globalAlpha = 0.42 * Math.pow(0.74, octave);
		ctx.drawImage(layer.canvas, 0, 0, w, h);
	}
	const data = ctx.getImageData(0, 0, w, h);
	for (let i = 0; i < w * h; i++) {
		const x = i % w,
			y = Math.floor(i / w) - h / 2;
		const cloud = (data.data[i * 4 + 3] - 116) / 86;
		const v = y + 30 * Math.sin(x / 200) + cloud * 72;
		const u = clamp(0.65 + cloud, 0, 1.3);
		const gain =
			(0.4 + u * u) *
			Math.exp(-Math.abs(v / 88)) *
			(1 - 0.86 * Math.exp(-Math.abs((v + 15) / 14)));
		const warm = (Math.sin(x / 120) + 1) / 2;
		data.data[i * 4] = 100 + warm * 108;
		data.data[i * 4 + 1] = 135 + warm * 18;
		data.data[i * 4 + 2] = 220 - warm * 68;
		data.data[i * 4 + 3] =
			gain *
			(30 + random() * 16) *
			Math.min(1, x / 150, (w - x) / 150, (h / 2 - Math.abs(y)) / 65);
	}
	ctx.putImageData(data, 0, 0);
	ctx.fillStyle = '#ccd9fd';
	for (let i = 0; i < 19000; i++) {
		const x = random() * w,
			y =
				h / 2 +
				(random() + random() + random() - 1.5) * 143 -
				30 * Math.sin(x / 200);
		ctx.globalAlpha =
			random() ** 3 * 0.48 * Math.min(1, x / 150, (w - x) / 150);
		ctx.fillRect(x, y, random() * 1.2 + 0.4, 1);
	}
	return ctx.canvas;
}

const tones: Record<string, string> = {
	O: '#819fff',
	B: '#92b7ff',
	A: '#bad8ff',
	F: '#fff5eb',
	G: '#ffd294',
	K: '#ffaf73',
	M: '#ff835d',
};

function corona(tone: string) {
	const ctx = texture(768);
	const random = generator();
	ctx.translate(384, 384);
	const glow = ctx.createRadialGradient(0, 0, 0, 0, 0, 384);
	for (const [at, alpha] of [
		[0, 'ff'],
		[0.076, 'ff'],
		[0.088, 'b0'],
		[0.11, '59'],
		[0.19, '23'],
		[0.42, '0c'],
		[1, '00'],
	] as const) {
		glow.addColorStop(at, tone + alpha);
	}
	ctx.fillStyle = glow;
	ctx.fillRect(-384, -384, 768, 768);
	ctx.globalCompositeOperation = 'lighter';
	ctx.strokeStyle = tone;
	ctx.lineWidth = 0.7;
	for (let i = 0; i < 3200; i++) {
		const a = random() * Math.PI * 2;
		const len =
			32 +
			random() ** 3 * (22 + 12 * Math.sin(a * 13) + 9 * Math.sin(39 * a));
		ctx.globalAlpha = 0.015 + random() * 0.07;
		ctx.beginPath();
		ctx.moveTo(29 * Math.cos(a), 29 * Math.sin(a));
		ctx.lineTo(len * Math.cos(a), len * Math.sin(a));
		ctx.stroke();
	}
	ctx.globalAlpha = 1;
	ctx.globalCompositeOperation = 'source-over';
	const sphere = ctx.createRadialGradient(-5, -6, 4, 0, 0, 31);
	sphere.addColorStop(0, 'white');
	sphere.addColorStop(0.8, '#fff9e8');
	sphere.addColorStop(1, tone);
	ctx.fillStyle = sphere;
	ctx.beginPath();
	ctx.arc(0, 0, 31, 0, Math.PI * 2);
	ctx.fill();
	return ctx.canvas;
}

export function lights() {
	const band = dust();
	const sprites = new Map<string, HTMLCanvasElement>();
	function background(
		ctx: CanvasRenderingContext2D,
		view: View,
		w: number,
		h: number
	) {
		ctx.fillStyle = '#03050b';
		ctx.fillRect(0, 0, w, h);
		const { y, longitude, pixelsPerRadian } = horizon(view, w, h);
		// Project vertical strips of the distant panorama. Overlap the feathered
		// borders at the wrap so the band stays continuous across a full turn.
		const period = (2 * Math.PI) / 3;
		const span = band.width - 150;
		const height = (pixelsPerRadian * period * band.height) / span;
		if (
			Math.abs(view.pitch) > 1.05 ||
			y + height / 2 < 0 ||
			y - height / 2 > h
		) {
			return;
		}
		ctx.save();
		ctx.globalAlpha = clamp((1.05 - Math.abs(view.pitch)) * 4, 0, 1);
		for (let x = 0; x < w; x += 12) {
			const u = longitude(x) / period + 0.82;
			const start = (u - Math.floor(u)) * span;
			const width = ((longitude(x + 12) - longitude(x)) * span) / period;
			ctx.drawImage(
				band,
				start,
				0,
				width,
				band.height,
				x,
				y - height / 2,
				12,
				height
			);
			if (start < 150) {
				ctx.drawImage(
					band,
					start + span,
					0,
					width,
					band.height,
					x,
					y - height / 2,
					12,
					height
				);
			}
		}
		ctx.restore();
	}
	function sun(
		ctx: CanvasRenderingContext2D,
		x: number,
		y: number,
		r: number,
		spectral?: string | null
	) {
		const tone = tones[spectral?.[0] ?? ''] ?? '#deebff';
		if (r < 0.95) {
			ctx.fillStyle = tone;
			ctx.fillRect(x - r, y - r, 2 * r, 2 * r);
			return;
		}
		let sprite = sprites.get(tone);
		if (!sprite) {
			sprite = corona(tone);
			sprites.set(tone, sprite);
		}
		const size = r * 12;
		ctx.drawImage(sprite, x - size, y - size, size * 2, size * 2);
		if (r < 4) {
			ctx.fillStyle = tone;
			ctx.beginPath();
			ctx.arc(x, y, r, 0, Math.PI * 2);
			ctx.fill();
			ctx.fillStyle = '#fff';
			ctx.fillRect(x - r / 2, y - r / 2, r, r);
		}
	}
	return { background, sun };
}
