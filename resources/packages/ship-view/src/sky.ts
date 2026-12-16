import { CanvasTexture, SRGBColorSpace } from 'three';

// Paint the sky once, then stipple distant stars and a sunlit planetary limb.
export function sky() {
	const canvas = document.createElement('canvas');
	canvas.width = 1536;
	canvas.height = 864;
	const ctx = canvas.getContext('2d')!;
	let seed = 52;
	function random() {
		seed = (seed * 16807) % 2147483647;
		return seed / 2147483647;
	}
	function haze(x: number, y: number, r: number, color: string) {
		const gradient = ctx.createRadialGradient(x, y, 0, x, y, r);
		gradient.addColorStop(0, color);
		gradient.addColorStop(1, 'transparent');
		ctx.fillStyle = gradient;
		ctx.fillRect(x - r, y - r, 2 * r, 2 * r);
	}
	ctx.fillStyle = '#030711';
	ctx.fillRect(0, 0, canvas.width, canvas.height);
	ctx.globalCompositeOperation = 'lighter';
	for (let i = 0; i < 270; i++) {
		const x = random() * 1720 - 72;
		const y = 180 + x * 0.33 + (random() - 0.5) * 420;
		haze(x, y, 15 + random() ** 2 * 292, '#1847ab15');
	}
	haze(1303, 521, 586, '#2c948466');
	haze(257, 76, 449, '#84274461');
	for (let i = 0; i < 1030; i++) {
		const x = random() * 1536,
			y = random() * 864;
		const r = 0.23 + random() ** 5;
		ctx.globalAlpha = 0.2 + random() * 0.74;
		ctx.fillStyle = i % 3 === 0 ? '#ffe0a4' : '#c2ddff';
		ctx.fillRect(x, y, r, r);
		if (i % 26 === 0) {
			haze(x, y, 4 + r * 9, '#84a4fc48');
		}
	}
	ctx.globalAlpha = 1;
	for (const [x, y, r] of [
		[217, 196, 44],
		[1290, 319, 26],
		[803, 89, 11],
		[306, 748, 9],
	]) {
		haze(x, y, 3 * r, '#3494ff6b');
		haze(x, y, r, '#ffe5b4c2');
		ctx.fillStyle = '#fcfff9';
		ctx.beginPath();
		for (let k = 0; k < 8; k++) {
			const size = k % 2 ? 1.7 : r;
			ctx.lineTo(
				x + size * Math.sin((k * Math.PI) / 4),
				y + size * Math.cos((k * Math.PI) / 4)
			);
		}
		ctx.fill();
	}
	ctx.globalCompositeOperation = 'source-over';
	// A low, grazing sunrise. The horizon stays below the service bays.
	const x = 1730,
		y = 1775,
		r = 1210;
	const horizon = ctx.createRadialGradient(x, y, 0, x, y, r + 160);
	const base = r / (r + 160);
	horizon.addColorStop(0, '#040617');
	horizon.addColorStop(base - 0.115, '#10243c');
	horizon.addColorStop(base - 0.025, '#1a7599');
	horizon.addColorStop(base - 0.004, '#80e1ed');
	horizon.addColorStop(base, '#fff2bc');
	horizon.addColorStop(base + 0.004, '#488fdb88');
	horizon.addColorStop(1, 'transparent');
	ctx.fillStyle = horizon;
	ctx.fillRect(0, 0, 1536, 864);
	const texture = new CanvasTexture(canvas);
	texture.colorSpace = SRGBColorSpace;
	return texture;
}
