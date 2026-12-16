import { ExtrudeGeometry, Shape } from 'three';
import { Assembly, type Point, sides } from './fabrication';
import { variants } from './variants';

export type Sublight = 'Twin' | 'Quad';
const cream = 0xfff2ca;
const graphite = 0x1e222e;
const nickel = 0x9da1a2;
const copper = 0xb76433;
const coil = 0x44ffe0;
const red = 0xf04a1b;

// Angle travels around the track, depth runs along the axle.
export function ringDrive(slug: string) {
	const model = variants.drive.indexOf(slug);
	if (model < 0) {
		throw new Error('Unknown ring drive');
	}
	const radius = 2.6;
	const center: Point = [-2.75, 0, 0];
	const a = new Assembly();
	function at(angle: number, r: number, d = 0): Point {
		const x = r * Math.cos(angle),
			y = r * Math.sin(angle);
		return [center[0] + d, x, y];
	}
	function sector(
		paint: number,
		angle: number,
		span: number,
		r: number,
		width: number,
		depth: number,
		offset = 0
	) {
		const shape = new Shape();
		const count = Math.ceil(span / 0.066);
		for (const sign of sides) {
			for (let j = 0; j <= count; j++) {
				const t = angle + sign * (0.5 - j / count) * span;
				const x = (r + (sign * width) / 2) * Math.cos(t),
					y = (r + (sign * width) / 2) * Math.sin(t);
				if (sign < 0 && j === 0) {
					shape.moveTo(-y, x);
				} else {
					shape.lineTo(-y, x);
				}
			}
		}
		shape.closePath();
		const geometry = new ExtrudeGeometry(shape, {
			depth,
			bevelSegments: 1,
			bevelSize: 0.012,
			bevelThickness: 0.012,
		});
		geometry.rotateY(Math.PI / 2);
		a.add(geometry, at(0, 0, offset - depth * 0.5), paint, 'paint');
	}
	a.drum(graphite, center, 0.775, 0.46, 'x', 0.775, 24);
	for (const d of sides) {
		a.ring(nickel, at(0, 0, d * 0.224), 0.758, 0.05);
	}
	for (let i = 0; i < 4; i++) {
		const t = ((i + 0.5) * Math.PI) / 2;
		for (const sign of sides) {
			a.pipe(
				nickel,
				at(t + sign * 0.23, 0.716, 0.12),
				at(t, radius - 0.09, 0.08),
				0.069
			);
			a.pipe(copper, at(t, 0.75, -0.16), at(t, radius, -0.16), 0.043);
		}
		sector(red, t, 0.22, 0.82, 0.13, 0.47);
	}
	// The outer winding remains visible from the plane of the ring.
	a.ring(coil, center, radius + 0.205, 0.036, 'x', 'light');
	const banks = model === 2 ? [-0.182, 0.182] : [0];
	const count = 8 + model * 2;
	const pitch = (2 * Math.PI) / count;
	for (const d of banks) {
		const width = model === 0 ? 0.17 : 0.284;
		const depth = model === 1 ? 0.389 : 0.209;
		a.ring(graphite, at(0, 0, d), radius, 0.107, 'x');
		for (const side of sides) {
			a.ring(
				copper,
				at(0, 0, d + side * depth * 0.46),
				radius - 0.047,
				0.054,
				'x'
			);
			a.ring(
				coil,
				at(0, 0, d + side * (depth * 0.5 + 0.023)),
				radius - 0.019,
				0.033,
				'x',
				'light'
			);
		}
		for (let i = 0; i < count; i++) {
			const t = i * pitch + (d > 0 ? pitch * 0.5 : 0);
			const casing = model === 0 ? 0.52 : 0.812;
			sector(
				i % 3 === 0 ? red : cream,
				t,
				pitch * casing,
				radius + 0.038,
				width,
				depth,
				d
			);
			sector(
				i % 3 === 0 ? graphite : red,
				t - pitch * 0.197,
				pitch * 0.057,
				radius + 0.043,
				width + 0.027,
				depth + 0.03,
				d
			);
			sector(
				nickel,
				t + pitch * 0.49,
				pitch * 0.078,
				radius,
				0.28,
				depth + 0.061,
				d
			);
			if (i % 2 === 0) {
				sector(
					graphite,
					t + 0.065,
					0.083,
					radius + width * 0.54,
					0.129,
					depth + 0.053,
					d
				);
				a.lamp(
					at(t + 0.066, radius + width * 0.54 + 0.077, d),
					[0.063, 0.063, 0.063]
				);
			}
		}
	}
	return a.build(slug);
}

// These nozzles handle ordinary thrust. The catalogue's drive slot
// controls the gate alone, so the sublight choice never changes stats.
export function engines(variant: Sublight) {
	const a = new Assembly();
	const x = -5.42;
	const twin = variant === 'Twin';
	const radius = twin ? 0.492 : 0.347;
	const length = twin ? 1.18 : 0.857;
	a.drum(graphite, [x, 0, 0], 1.002, 0.19, 'x', 0.996, 16);
	a.ring(nickel, [x - 0.09, 0, 0], 0.94, 0.054);
	for (const side of sides) {
		const z = side * (twin ? 0.563 : 0.445);
		for (const y of twin ? [0] : [-0.411, 0.411]) {
			const at = (offset: number): Point => [x - offset, y, z];
			a.drum(
				graphite,
				at(0.271),
				radius * 1.04,
				0.49,
				'x',
				radius * 0.771,
				16
			);
			a.drum(
				red,
				at(0.265),
				radius * 1.079,
				0.305,
				'x',
				radius * 0.91,
				16,
				'paint'
			);
			a.drum(
				nickel,
				at(length * 0.68),
				radius * 0.554,
				length * 0.63,
				'x',
				radius,
				28
			);
			a.ring(copper, at(length * 0.577), radius * 0.742, 0.06);
			for (let i = 0; i < 3; i++) {
				a.ring(
					graphite,
					at(length * (0.74 + i * 0.084)),
					radius * (0.844 + 0.052 * i),
					0.025
				);
			}
			a.drum(graphite, at(length + 0.012), radius * 0.935, 0.042);
			a.ring(nickel, at(length + 0.028), radius * 0.946, 0.034);
			a.ring(
				0x70ceff,
				at(length + 0.041),
				radius * 0.625,
				0.023,
				'x',
				'light'
			);
			a.drum(
				0x28698b,
				at(length + 0.046),
				radius * 0.48,
				0.019,
				'x',
				radius * 0.48,
				28,
				'light'
			);
			a.drum(
				0xe2ffff,
				at(length + 0.063),
				radius * 0.246,
				0.023,
				'x',
				radius * 0.246,
				28,
				'light'
			);
			// A segmented shroud catches light along the bell and leaves
			// separation between the nozzle and the propellant manifold.
			for (let i = 0; i < 12; i++) {
				const angle = (i * Math.PI) / 6;
				const spoke = (r: number, d: number): Point => [
					x - d,
					y + r * radius * Math.cos(angle),
					z + r * radius * Math.sin(angle),
				];
				a.pipe(
					graphite,
					spoke(0.54, length + 0.056),
					spoke(0.83, length + 0.042),
					0.014
				);
				a.pipe(
					i % 3 === 0 ? copper : nickel,
					spoke(0.93, length * 0.97),
					spoke(0.79, length * 0.547),
					0.019
				);
			}
		}
	}
	return a.build(variant);
}
