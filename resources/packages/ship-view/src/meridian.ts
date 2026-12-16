import { SphereGeometry, type Group } from 'three';
import { Assembly, type Point, sides } from './fabrication';
import { variants, type PioneerMount } from './variants';

const pearl = 0xfff4da;
const ivory = 0xc6c6b9;
const red = 0xff4017;
const vermilion = 0xd6220b;
const ochre = 0xf5a840;
const steelBlue = 0x556473;
const navy = 0x243344;
const silver = 0x879aaa;
const seam = 0x111b22;
const glass = 0x103443;

function radial(x: number, angle: number, r: number): Point {
	return [x, r * Math.cos(angle), r * Math.sin(angle)];
}

// Stringers and glazing follow the same cylindrical stations as the shell.
function flutes(
	a: Assembly,
	x: number,
	r: number,
	count: number,
	length: number,
	width: number,
	color: number
) {
	for (let i = 0; i < count; i++) {
		const angle = (Math.PI * 2 * i) / count;
		a.block(color, radial(x, angle, r), [length, 0.046, width], 0, [
			angle,
			0,
			0,
		]);
	}
}

function tank(
	a: Assembly,
	x: number,
	y: number,
	z: number,
	r: number,
	color: number
) {
	a.add(new SphereGeometry(r, 24, 14), [x, y, z], color, 'metal');
	for (const s of sides) {
		a.ring(navy, [x + s * 0.307 * r, y, z], r * 0.952, 0.018);
	}
	a.ring(steelBlue, [x, y, z], r, 0.013, 'y');
	a.drum(navy, [x - r, y, z], r * 0.24, 0.067);
}

function engineRoom(a: Assembly) {
	a.drum(navy, [-5.277, 0, 0], 1.016, 0.286);
	flutes(a, -5.311, 1.019, 40, 0.136, 0.047, silver);
	for (const x of [-5.372, -5.242]) {
		a.ring(navy, [x, 0, 0], 1.018, 0.029);
	}
	for (let i = 1; i < 11; i++) {
		const angle = ((i + 0.5) * Math.PI) / 6;
		a.block(
			navy,
			radial(-5.106, angle, 1.014),
			[0.121, 0.059, 0.194],
			0.015,
			[angle, 0, 0]
		);
		a.block(
			i % 3 === 0 ? 0xffbb54 : ivory,
			radial(-5.116, angle, 1.045),
			[0.047, 0.013, 0.108],
			0,
			[angle, 0, 0],
			i % 3 === 0 ? 'light' : 'metal'
		);
	}
	a.drum(pearl, [-4.873, 0, 0], 0.923, 0.546, 'x', 1.031, 40, 'paint');
	a.drum(red, [-4.49, 0, 0], 0.937, 0.24, 'x', 0.963, 40, 'paint');
	a.drum(seam, [-4.087, 0, 0], 0.78, 0.62);
	a.drum(pearl, [-3.537, 0, 0], 0.564, 0.561, 'x', 0.905, 40, 'paint');
	flutes(a, -4.094, 0.79, 34, 0.548, 0.072, silver);
	for (const x of [-5.248, -5.149, -4.618, -3.848]) {
		a.ring(silver, [x, 0, 0], x < -5 ? 1.013 : 0.909, 0.035);
	}
	for (let i = 0; i < 6; i++) {
		const angle = (i * Math.PI) / 3;
		const [x, y, z] = radial(-4.145, angle, 1.045);
		tank(a, x, y, z, 0.367, 0xb5afa1);
		// Feed lines leave the tank through a flanged valve, then turn
		// down into the common engine manifold.
		a.drum(ochre, [x - 0.392, y, z], 0.067, 0.058, 'x', 0.067, 8, 'paint');
		const turn = radial(-4.701, angle, 1.045);
		a.pipe(silver, [x - 0.4, y, z], turn, 0.037);
		a.pipe(silver, turn, radial(-4.784, angle, 0.918), 0.041);
		a.pipe(
			navy,
			radial(-3.915, angle, 1.045),
			radial(-3.579, angle, 1.045),
			0.048
		);
		a.pipe(
			silver,
			radial(-3.579, angle, 1.045),
			radial(-3.451, angle, 0.589),
			0.046
		);
		a.block(
			steelBlue,
			radial(x, angle, 1.405),
			[0.318, 0.061, 0.096],
			0.012,
			[angle, 0, 0]
		);
	}
	a.drum(navy, [-2.749, 0, 0], 0.627, 1.164);
	for (const x of [-3.227, -2.284]) {
		a.drum(red, [x, 0, 0], 0.665, 0.146, 'x', 0.665, 36, 'paint');
		a.ring(ivory, [x + 0.088, 0, 0], 0.635, 0.027);
	}
}

// The pressurised passage is only a small tube. Loads travel through the
// four longitudinal spars and alternate diagonals of the open lattice.
function lattice(a: Assembly) {
	a.drum(seam, [-1.04, 0, 0], 0.154, 2.37);
	for (let i = 0; i < 4; i++) {
		const angle = (i * Math.PI) / 2 + Math.PI / 4;
		a.pipe(
			ivory,
			radial(-2.225, angle, 0.583),
			radial(0.065, angle, 0.583),
			0.063,
			'paint'
		);
		a.pipe(
			ochre,
			radial(-2.225, angle, 0.381),
			radial(0.065, angle, 0.381),
			0.026
		);
		for (let j = 0; j < 3; j++) {
			const left = -2.172 + 0.719 * j;
			const right = left + 0.719;
			const next = angle + Math.PI / 2;
			a.pipe(
				silver,
				radial(left, j === 1 ? next : angle, 0.578),
				radial(right, j === 1 ? angle : next, 0.578),
				0.038
			);
		}
	}
	for (const x of [-1.455, -0.736]) {
		a.ring(navy, [x, 0, 0], 0.576, 0.052);
		a.ring(red, [x + 0.012, 0, 0], 0.606, 0.025, 'x', 'paint');
	}
	a.drum(navy, [0.843, 0, 0], 0.283, 1.91);
	a.drum(red, [0.022, 0, 0], 0.768, 0.168, 'x', 0.768, 32, 'paint');
	a.drum(ivory, [1.972, 0, 0], 0.558, 0.654, 'x', 0.684, 32, 'paint');
	for (const side of sides) {
		for (const y of [-0.498, 0.498]) {
			const z = 0.82 * side;
			tank(a, 2.013, y, z, 0.458, y < 0 ? 0x9da6a7 : 0xcacaba);
			a.pipe(
				ochre,
				[1.71, y, z + side * 0.338],
				[2.32, y, z + side * 0.338],
				0.026
			);
			for (const x of [1.71, 2.32]) {
				a.pipe(
					silver,
					[x, y, z + side * 0.338],
					[x, y, side * 0.552],
					0.032
				);
			}
			a.pipe(navy, [2.013, 0, 0.34 * side], [2.013, y, z], 0.132);
		}
		a.pipe(
			ivory,
			[1.676, -0.941, side * 0.386],
			[2.706, -0.627, side * 0.942],
			0.06,
			'paint'
		);
	}
	a.drum(navy, [2.963, 0, 0], 0.598, 1.482);
}

// The fixed section is a pressure post, two rails and the underslung
// wheelhouse. Without the instruments the opening between the rails is empty.
function keel(a: Assembly) {
	a.drum(steelBlue, [3.551, 0, 0], 0.633, 0.417);
	a.ring(ochre, [3.601, 0, 0], 0.641, 0.036);
	a.block(steelBlue, [3.867, -0.15, 0], [0.424, 1.373, 1.312], 0.078);
	a.block(vermilion, [3.892, -0.144, 0], [0.157, 1.395, 1.344], 0.037);
	a.block(navy, [4.698, 0.452, 0], [1.832, 0.11, 1.339], 0.029);
	a.block(steelBlue, [4.646, -0.49, 0], [1.746, 0.113, 1.243], 0.028);
	for (const side of sides) {
		a.block(silver, [4.702, 0.476, side * 0.68], [1.735, 0.055, 0.037]);
		a.block(ochre, [5.461, -0.488, side * 0.616], [0.084, 0.117, 0.041]);
	}

	// A short pressure cabin drops below the sensor line. Its sightline
	// remains open even with the long DeepScan instrument installed.
	a.plate(
		ivory,
		[
			[3.895, -0.526],
			[5.414, -0.526],
			[5.468, -0.897],
			[5.368, -1.367],
			[5.142, -1.506],
			[4.281, -1.506],
			[3.895, -1.131],
		],
		0,
		1.128,
		0.06
	);
	a.block(red, [4.695, -0.747, 0], [1.61, 0.145, 1.263], 0.03);
	a.block(navy, [4.97, -1.129, 0], [1.011, 0.282, 1.246], 0.054);
	a.block(pearl, [4.983, -0.953, 0], [1.095, 0.081, 1.324], 0.031);
	a.block(steelBlue, [4.729, -1.545, 0], [0.628, 0.094, 0.73], 0.035);
	for (let i = 0; i < 7; i++) {
		a.lamp(
			[5.482, -1.113, (i - 3) * 0.148],
			[0.021, 0.101, 0.099],
			0xffd481
		);
	}
	for (const side of sides) {
		const z = side * 0.636;
		for (let i = 0; i < 6; i++) {
			a.lamp(
				[4.596 + i * 0.144, -1.113, z],
				[0.088, 0.091, 0.032],
				i === 1 ? 0x90e5fe : 0xffcc73
			);
		}
		a.drum(navy, [4.195, -1.039, z], 0.193, 0.069, 'z', 0.193, 16);
		a.ring(silver, [4.195, -1.039, z + side * 0.039], 0.152, 0.018, 'z');
		a.drum(ochre, [4.195, -1.039, z + side * 0.046], 0.074, 0.033, 'z');
		a.block(
			steelBlue,
			[4.936, -1.384, side * 0.628],
			[0.568, 0.069, 0.023]
		);
	}
}

// The sensor includes the full-length centre section. Its rear bulkhead
// stays on the pressure post at x=4.06 while the aperture moves forward.
const instrumentOffset = [-0.72, -0.45, -0.112];
function instrumentBay(a: Assembly, v: number) {
	const aft = 4.06 - instrumentOffset[v];
	const length = 6.053 - aft;
	const mid = aft + length / 2;
	const width = [1.103, 1.31, 1.203][v];
	a.block(navy, [mid, -0.022, 0], [length, 0.833, width], 0.046);
	for (const side of sides) {
		const z = side * (width / 2 + 0.018);
		if (v === 0) {
			a.plate(
				pearl,
				[
					[aft + 0.033, 0.338],
					[5.79, 0.338],
					[6.02, 0.147],
					[6.02, -0.363],
					[aft + 0.033, -0.363],
				],
				z,
				0.084,
				0.033
			);
			a.block(
				steelBlue,
				[mid, -0.019, z + side * 0.06],
				[0.687, 0.182, 0.027],
				0.01
			);
			for (let i = -1; i <= 1; i++) {
				a.lamp(
					[mid + i * 0.172, -0.021, z + side * 0.078],
					[0.109, 0.055, 0.016],
					0x8adbe9
				);
			}
		} else if (v === 1) {
			// The medium instrument wraps the visor around the cabin sides.
			for (const sign of sides) {
				a.block(
					pearl,
					[mid, sign * 0.26 - 0.015, z],
					[length - 0.06, 0.244, 0.14],
					0.048
				);
			}
			a.block(
				glass,
				[mid, -0.017, z],
				[length - 0.133, 0.227, 0.081],
				0.028,
				[0, 0, 0],
				'glass'
			);
			for (let i = 0; i < 5; i++) {
				a.block(
					silver,
					[aft + 0.18 + i * 0.251, -0.018, z + side * 0.045],
					[0.036, 0.202, 0.019]
				);
			}
			a.block(
				red,
				[aft + 0.267, 0.241, z + side * 0.075],
				[0.244, 0.213, 0.016]
			);
		} else {
			// DeepScan exposes three shielded receiver banks on each flank.
			for (let i = 0; i < 3; i++) {
				const x = aft + (length * (i + 0.5)) / 3;
				a.block(
					i === 0 ? red : ivory,
					[x, -0.014, z],
					[length / 3 - 0.043, 0.764, 0.299],
					0.055
				);
				a.block(
					steelBlue,
					[x, -0.012, z + side * 0.15],
					[0.334, 0.52, 0.037],
					0.015
				);
				for (let j = -1; j <= 1; j++) {
					a.block(
						navy,
						[x + j * 0.085, -0.012, z + side * 0.172],
						[0.046, 0.393, 0.019]
					);
				}
			}
		}
	}
}

export function meridianFrame(): Group {
	const a = new Assembly();
	engineRoom(a);
	lattice(a);
	keel(a);
	return a.build('meridian');
}

function core(a: Assembly, v: number) {
	const radius = [0.724, 0.862, 1.012][v];
	a.drum(seam, [0.861, 0, 0], radius, 1.517);
	for (const x of [0.148, 1.586]) {
		a.drum(
			ochre,
			[x, 0, 0],
			radius + 0.118,
			0.141,
			'x',
			radius + 0.118,
			20,
			'paint'
		);
		a.ring(silver, [x, 0, 0], radius + 0.12, 0.032);
	}
	if (v === 0) {
		a.drum(
			pearl,
			[0.876, 0, 0],
			radius + 0.035,
			1.304,
			'x',
			radius + 0.035,
			32,
			'paint'
		);
		a.drum(
			vermilion,
			[0.61, 0, 0],
			radius + 0.042,
			0.481,
			'x',
			radius + 0.042,
			32,
			'paint'
		);
		flutes(a, 1.182, radius + 0.039, 30, 0.47, 0.039, ivory);
	} else {
		const count = v === 1 ? 4 : 9;
		for (let i = 0; i < count; i++) {
			const x = 0.246 + (1.242 / count) * (i + 0.5);
			a.ring(
				v === 1 ? 0xff8832 : 0x63c7e4,
				[x, 0, 0],
				radius + 0.012,
				0.021,
				'x',
				'light'
			);
			a.drum(
				v === 1 ? ivory : silver,
				[x + 0.44 / count, 0, 0],
				radius + 0.101,
				0.64 / count,
				'x',
				radius + 0.101,
				36,
				'paint'
			);
		}
	}
	for (let i = 0; i < (v === 2 ? 6 : 4); i++) {
		const angle = (i * Math.PI) / (v === 2 ? 3 : 2);
		a.block(
			navy,
			radial(0.873, angle, radius + 0.156),
			[1.544, 0.143, 0.251],
			0.032,
			[angle, 0, 0]
		);
		a.block(
			v === 2 ? ochre : red,
			radial(0.873, angle, radius + 0.235),
			[1.173, 0.054, 0.13],
			0.016,
			[angle, 0, 0]
		);
		for (const x of [0.308, 1.434]) {
			a.block(
				silver,
				radial(x, angle, radius + 0.249),
				[0.105, 0.07, 0.253],
				0.015,
				[angle, 0, 0]
			);
			a.block(
				seam,
				radial(x, angle, radius + 0.288),
				[0.057, 0.022, 0.097],
				0,
				[angle, 0, 0]
			);
		}
	}
}

function shield(a: Assembly, v: number) {
	const r = [0.932, 1.177, 1.383][v];
	a.drum(navy, [2.913, 0, 0], r, 0.905);
	const count = [4, 6, 8][v];
	for (let i = 0; i < count; i++) {
		const angle = (2 * Math.PI * i) / count + (v === 1 ? 0.5236 : 0);
		const width = 1.24 - v * 0.093;
		a.block(
			steelBlue,
			radial(2.936, angle, r),
			[0.886, 0.269, width],
			0.088,
			[angle, 0, 0]
		);
		a.block(
			v === 2 ? red : pearl,
			radial(2.953, angle, r + 0.168),
			[0.922, 0.157, width - 0.064],
			0.066,
			[angle, 0, 0]
		);
		a.block(
			navy,
			radial(2.83, angle, r + 0.257),
			[0.135, 0.053, width - 0.122],
			0.017,
			[angle, 0, 0]
		);
		a.block(
			0x96ffdf,
			radial(2.83, angle, r + 0.286),
			[0.043, 0.017, width - 0.286],
			0,
			[angle, 0, 0],
			'light'
		);
		a.block(
			v === 2 ? ivory : red,
			radial(3.165, angle, r + 0.254),
			[0.184, 0.034, width - 0.088],
			0.008,
			[angle, 0, 0]
		);
		a.block(
			steelBlue,
			radial(2.628, angle, r + 0.253),
			[0.104, 0.021, 0.517],
			0.008,
			[angle, 0, 0]
		);
		for (const offset of sides) {
			a.block(
				navy,
				radial(3.34, angle + offset * 0.185, r + 0.224),
				[0.068, 0.049, 0.115],
				0.003,
				[angle, 0, 0]
			);
		}
	}
}

// The navigation cassette slides between the upper deck rails.
// Each tier carries its own computer enclosure and observation windows.
function nav(a: Assembly, v: number) {
	const y = [1.4, 1.52, 1.65, 1.49, 1.82][v];
	const roof = [pearl, red, ivory, steelBlue, pearl][v];
	a.plate(
		navy,
		[
			[3.67, 0.96],
			[3.87, y - 0.07],
			[5.15, y - 0.07],
			[5.46, 1.05],
			[5.46, 0.95],
		],
		0,
		1.51,
		0.045
	);
	a.plate(
		roof,
		[
			[3.65, 1.08],
			[3.93, y],
			[5.14, y],
			[5.43, 1.14],
			[5.31, 1.072],
			[3.85, 1.03],
		],
		0,
		1.66,
		0.025
	);
	for (const side of sides) {
		const z = side * 0.855;
		a.block(navy, [4.555, y - 0.139, z], [1.29, 0.207, 0.058], 0.022);
		a.block(
			glass,
			[4.565, y - 0.141, z + side * 0.028],
			[1.18, 0.139, 0.023],
			0.01,
			[0, 0, 0],
			'glass'
		);
		for (let j = 0; j < 7; j++) {
			a.lamp(
				[4.087 + j * 0.157, y - 0.14, z + side * 0.048],
				[0.099, 0.052, 0.016],
				j % 3 === 0 ? 0x8fedff : 0xffcf76
			);
		}
		a.block(roof, [4.536, y - 0.008, z], [1.385, 0.064, 0.176], 0.02);
		a.block(ochre, [3.92, 1.08, z], [0.112, 0.103, 0.096], 0.018);
	}
	if (v === 0) {
		// A low, striped cassette following the curve of the pressure hull.
		a.block(red, [4.44, y, 0], [0.477, 0.054, 1.691], 0.018);
		a.block(steelBlue, [4.47, y + 0.031, 0], [0.673, 0.095, 0.836], 0.032);
		for (let j = 0; j < 6; j++) {
			a.block(
				ivory,
				[4.227 + 0.095 * j, y + 0.087, 0],
				[0.052, 0.038, 0.68],
				0.008
			);
		}
	} else if (v === 1 || v === 3) {
		// Twin memory banks. The high-throughput variant carries shielded drums.
		for (const side of sides) {
			const z = side * 0.455;
			if (v === 1) {
				a.block(
					ivory,
					[4.54, y + 0.081, z],
					[1.06, 0.229, 0.486],
					0.067
				);
				for (let i = 0; i < 6; i++) {
					a.block(
						seam,
						[4.271 + i * 0.11, y + 0.191, z],
						[0.047, 0.022, 0.341]
					);
				}
			} else {
				a.drum(
					pearl,
					[4.497, y + 0.117, z],
					0.32,
					1.176,
					'x',
					0.32,
					20,
					'paint'
				);
				a.drum(
					vermilion,
					[4.047, y + 0.117, z],
					0.327,
					0.233,
					'x',
					0.327,
					20,
					'paint'
				);
				a.drum(navy, [3.894, y + 0.117, z], 0.237, 0.059);
				for (const x of [4.2, 4.825]) {
					a.ring(navy, [x, y + 0.117, z], 0.323, 0.026);
				}
			}
		}
	} else {
		// Wide optical console or a taller, stepped navigation deck.
		const span = v === 2 ? 1.77 : 1.391;
		const rise = v === 2 ? 0.119 : 0.249;
		a.block(seam, [4.601, y + rise * 0.5, 0], [0.854, rise, span], 0.039);
		a.block(
			v === 2 ? ochre : red,
			[4.563, y + rise, 0],
			[1.016, 0.136, span + 0.079],
			0.04
		);
		for (let i = 0; i < 9; i++) {
			a.lamp(
				[5.036, y + rise * 0.34, span * (i - 4) * 0.103],
				[0.027, 0.053, 0.09],
				0x7dd9fb
			);
		}
		if (v === 4) {
			a.block(
				ivory,
				[4.42, y + rise + 0.088, 0],
				[0.497, 0.107, 1.173],
				0.041
			);
			for (const sign of sides) {
				a.block(
					navy,
					[4.42, y + rise + 0.144, sign * 0.398],
					[0.327, 0.029, 0.184],
					0.009
				);
			}
		}
	}
}

// Instruments use local coordinates about the lower bay centreline.
function sensor(a: Assembly, v: number) {
	a.block(navy, [6.102, 0, 0], [0.141, 0.781, 1.367], 0.04);
	a.block(red, [6.199, 0, 0], [0.151, 0.74, 1.229], 0.04);
	if (v === 0) {
		// Short-range optics recessed into a single armoured cap.
		a.drum(ivory, [6.315, 0, 0], 0.368, 0.173, 'x', 0.404, 12, 'paint');
		a.drum(seam, [6.4, 0, 0], 0.283, 0.039);
		a.drum(glass, [6.421, 0, 0], 0.211, 0.02, 'x', 0.211, 24, 'glass');
		a.ring(ochre, [6.425, 0, 0], 0.219, 0.018);
		return;
	}
	if (v === 1) {
		a.block(navy, [6.339, 0, 0], [0.324, 0.579, 1.079], 0.102);
		for (const sign of sides) {
			a.block(
				pearl,
				[6.319, sign * 0.224, 0],
				[0.429, 0.176, 1.122],
				0.057
			);
		}
		a.block(
			glass,
			[6.502, 0, 0],
			[0.031, 0.23, 0.962],
			0.01,
			[0, 0, 0],
			'glass'
		);
		for (const z of [-0.31, 0, 0.31]) {
			a.lamp([6.521, 0, z], [0.014, 0.032, 0.18], 0x75daee);
		}
		// A pair of side-looking receivers flank the wide visor.
		for (const side of sides) {
			a.plate(
				ivory,
				[
					[5.69, 0.115],
					[6.167, 0.161],
					[6.321, -0.097],
					[5.89, -0.375],
					[5.608, -0.268],
				],
				side * 0.89,
				0.558,
				0.045
			);
			a.drum(
				navy,
				[5.947, -0.105, side * 1.203],
				0.196,
				0.101,
				'z',
				0.196,
				16
			);
			a.ring(ochre, [5.947, -0.105, side * 1.267], 0.155, 0.021, 'z');
			a.drum(
				glass,
				[5.947, -0.105, side * 1.261],
				0.118,
				0.039,
				'z',
				0.118,
				16,
				'glass'
			);
		}

		return;
	}
	// DeepScan carries a long, enclosed telescope on the centreline.
	a.block(steelBlue, [6.597, 0, 0], [0.933, 0.731, 0.809], 0.075);
	a.block(pearl, [6.521, 0, 0], [0.546, 0.814, 0.891], 0.067);
	for (const x of [6.827, 7.049]) {
		a.block(navy, [x, 0, 0], [0.099, 0.806, 0.877], 0.036);
	}
	a.block(
		glass,
		[7.104, 0, 0],
		[0.024, 0.552, 0.599],
		0.012,
		[0, 0, 0],
		'glass'
	);
	a.ring(ochre, [7.123, 0, 0], 0.222, 0.018);
	for (const sign of sides) {
		for (const x of [6.389, 6.513, 6.637]) {
			a.block(seam, [x, 0, sign * 0.447], [0.065, 0.477, 0.018]);
		}
		a.lamp([6.949, 0, sign * 0.41], [0.081, 0.196, 0.023], 0x96ebff);
	}
}

const builds = { core, shield, nav, sensor };
export function meridianPart(
	mount: Exclude<PioneerMount, 'drive'>,
	slug: string
): Group {
	const a = new Assembly();
	const index = variants[mount].indexOf(slug);
	if (index < 0) {
		throw new Error('Unknown Meridian hardware');
	}
	if (mount === 'sensor') {
		instrumentBay(a, index);
	}
	builds[mount](a, index);
	const group = a.build(slug);
	if (mount === 'sensor') {
		group.position.x = instrumentOffset[index];
	} else if (mount === 'nav') {
		group.position.set(0.181, -0.424, 0);
		group.scale.z = 0.836;
	}
	return group;
}
