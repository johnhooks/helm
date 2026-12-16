import {
	BoxGeometry,
	BufferAttribute,
	BufferGeometry,
	Color,
	CylinderGeometry,
	ExtrudeGeometry,
	Group,
	Mesh,
	Quaternion,
	Shape,
	TorusGeometry,
	Vector3,
} from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { mergeGeometries } from 'three/examples/jsm/utils/BufferGeometryUtils.js';

// Roughly six metres per unit for visual scale, with the drive on -X and the dorsal hatches on +Y.
export type Point = [number, number, number];
type Axis = 'x' | 'y' | 'z';
export const sides = [-1, 1];
type Surface = 'paint' | 'metal' | 'glass' | 'light';

const up = new Vector3(0, 1, 0);
const origin: Point = [0, 0, 0];

// Weld the small pieces into a handful of draw calls per replaceable assembly.
// The renderer supplies the materials so the model is testable without WebGL.
export class Assembly {
	private batches = new Map<Surface, BufferGeometry[]>();

	add(raw: BufferGeometry, position: Point, color: number, surface: Surface) {
		const geometry = raw.index ? raw.toNonIndexed() : raw;
		geometry.translate(...position);
		const vertices = geometry.getAttribute('position');
		const tint = new Color(color);
		const colors = new Float32Array(vertices.count * 3);
		for (let i = 0; i < vertices.count; i++) {
			tint.toArray(colors, 3 * i);
		}
		geometry.setAttribute('color', new BufferAttribute(colors, 3));
		if (!this.batches.has(surface)) {
			this.batches.set(surface, []);
		}
		this.batches.get(surface)!.push(geometry);
	}

	block(
		color: number,
		position: Point,
		size: Point,
		radius = 0,
		rotation: Point = origin,
		surface: Surface = 'paint'
	) {
		const g = radius
			? new RoundedBoxGeometry(...size, 1, radius)
			: new BoxGeometry(...size);
		g.rotateX(rotation[0]).rotateY(rotation[1]).rotateZ(rotation[2]);
		this.add(g, position, color, surface);
	}

	// Extrude an elevation into a thick plate, leaving a small machined bevel.
	plate(
		color: number,
		outline: [number, number][],
		z: number,
		depth: number,
		bevel = 0.025,
		surface: Surface = 'paint'
	) {
		const shape = new Shape();
		shape.moveTo(...outline[0]);
		for (const point of outline.slice(1)) {
			shape.lineTo(...point);
		}
		shape.closePath();
		const g = new ExtrudeGeometry(shape, {
			depth,
			bevelEnabled: bevel > 0,
			bevelSegments: 1,
			bevelSize: bevel,
			bevelThickness: bevel,
		});
		// Vary the wear pattern between neighbouring plates.
		const uv = g.getAttribute('uv');
		const offset = outline[0][0] * 0.69;
		for (let i = 0; i < uv.count; i++) {
			uv.setY(i, uv.getY(i) + offset);
		}
		this.add(g, [0, 0, z - depth / 2], color, surface);
	}

	// Radius at the positive end, followed by the negative end.
	drum(
		color: number,
		position: Point,
		radius: number,
		length: number,
		axis: Axis = 'x',
		base = radius,
		segments = 32,
		surface: Surface = 'metal'
	) {
		const g = new CylinderGeometry(radius, base, length, segments);
		if (axis === 'x') {
			g.rotateZ(-Math.PI / 2);
		}
		if (axis === 'z') {
			g.rotateX(Math.PI / 2);
		}
		this.add(g, position, color, surface);
	}

	ring(
		color: number,
		position: Point,
		radius: number,
		tube: number,
		axis: Axis = 'x',
		surface: Surface = 'metal'
	) {
		const g = new TorusGeometry(radius, tube, 6, 40);
		if (axis === 'x') {
			g.rotateY(Math.PI / 2);
		}
		if (axis === 'y') {
			g.rotateX(Math.PI / 2);
		}
		this.add(g, position, color, surface);
	}

	pipe(
		color: number,
		start: Point,
		end: Point,
		radius: number,
		surface: Surface = 'metal'
	) {
		const a = new Vector3(...start),
			b = new Vector3(...end);
		const direction = b.clone().sub(a);
		const g = new CylinderGeometry(radius, radius, direction.length(), 8);
		g.applyQuaternion(
			new Quaternion().setFromUnitVectors(up, direction.normalize())
		);
		this.add(g, a.lerp(b, 0.5).toArray(), color, surface);
	}

	lamp(position: Point, size: Point, color = 0xffba61) {
		this.block(color, position, size, 0, origin, 'light');
	}

	build(name: string) {
		const group = new Group();
		group.name = name;
		for (const [surface, parts] of this.batches) {
			const geometry = mergeGeometries(parts);
			const mesh = new Mesh(geometry, []);
			mesh.name = surface;
			mesh.castShadow = mesh.receiveShadow = surface !== 'light';
			group.add(mesh);
		}
		this.batches.clear();
		return group;
	}
}
