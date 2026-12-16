import {
	Box3,
	CanvasTexture,
	DirectionalLight,
	Group,
	PointLight,
	HemisphereLight,
	Mesh,
	MeshBasicMaterial,
	MeshStandardMaterial,
	PCFSoftShadowMap,
	PMREMGenerator,
	RepeatWrapping,
	Scene,
	SRGBColorSpace,
	WebGLRenderer,
} from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import type { LcarsTone } from '@helm/ui';

function texture(
	width: number,
	height: number,
	paint: (ctx: CanvasRenderingContext2D) => void
) {
	const canvas = document.createElement('canvas');
	canvas.width = width;
	canvas.height = height;
	paint(canvas.getContext('2d')!);
	const result = new CanvasTexture(canvas);
	result.colorSpace = SRGBColorSpace;
	result.anisotropy = 4;
	return result;
}

// Seeded scuffs, service seams and recessed fasteners. Shared UV space keeps
// the finish consistent as a pilot cycles through parts.
function paintMap() {
	const map = texture(512, 512, (ctx) => {
		let seed = 64;
		const random = () => {
			seed = (seed * 1664525 + 1013904223) % 4294967296;
			return seed / 4294967296;
		};
		ctx.fillStyle = '#e8e6e1';
		ctx.fillRect(0, 0, 512, 512);
		ctx.globalAlpha = 0.69;
		// Broad patches of soot under the clear coat. Add streaks along the
		// direction of flow, then cut through both layers with bare metal.
		for (let i = 0; i < 96; i++) {
			const x = random() * 512,
				y = random() * 512;
			const radius = 10 + random() * 90;
			const soot = ctx.createRadialGradient(x, y, 0, x, y, radius);
			soot.addColorStop(0, '#352b222a');
			soot.addColorStop(1, '#352b2200');
			ctx.fillStyle = soot;
			ctx.fillRect(x - radius, y - radius, 2 * radius, 2 * radius);
		}
		for (let i = 0; i < 250; i++) {
			const x = random() * 512,
				y = random() * 512;
			ctx.fillStyle = '#37281f16';
			for (let run = 0; run < 9; run++) {
				ctx.fillRect(
					x + random() * 60,
					y + random() * 18,
					2 + random() * 65,
					0.6 + random() * 2
				);
			}
		}
		for (let i = 0; i < 8800; i++) {
			ctx.fillStyle = i % 3 ? '#26242448' : '#faf6ec72';
			ctx.fillRect(
				random() * 512,
				random() * 512,
				1 + random() * 6,
				1 + random() * 2
			);
		}
		ctx.strokeStyle = '#342e29';
		ctx.lineWidth = 3;
		ctx.beginPath();
		ctx.moveTo(170, 10);
		ctx.lineTo(170, 53);
		ctx.lineTo(196, 79);
		ctx.lineTo(380, 79);
		ctx.lineTo(380, 10);
		ctx.moveTo(12, 378);
		ctx.lineTo(64, 378);
		ctx.lineTo(64, 500);
		ctx.stroke();
		ctx.lineWidth = 2.3;
		ctx.strokeStyle = '#4f5150';
		ctx.strokeRect(11, 11, 490, 490);
		ctx.strokeRect(26, 32, 87, 48);
		ctx.fillStyle = '#555656';
		for (const x of [22, 490]) {
			for (const y of [22, 256, 490]) {
				ctx.beginPath();
				ctx.arc(x, y, 4, 0, Math.PI * 2);
				ctx.fill();
			}
		}
		ctx.fillRect(43, 50, 48, 12);
		for (let i = 0; i < 6; i++) {
			ctx.fillRect(355 + i * 17, 453, 11, 23);
		}
		const shadow = ctx.createLinearGradient(0, 0, 0, 512);
		shadow.addColorStop(0, '#221f1d89');
		shadow.addColorStop(0.16, '#362e2b00');
		shadow.addColorStop(0.9, '#362e2b00');
		shadow.addColorStop(1, '#281f1a82');
		ctx.fillStyle = shadow;
		ctx.fillRect(0, 0, 512, 512);
	});
	map.wrapS = map.wrapT = RepeatWrapping;
	return map;
}

export function hangar(scene: Scene, renderer: WebGLRenderer) {
	const studio = new RoomEnvironment();
	const generator = new PMREMGenerator(renderer);
	const reflected = generator.fromScene(studio, 0.04);
	scene.environment = reflected.texture;
	scene.environmentIntensity = 0.135;
	generator.dispose();
	studio.dispose();
	renderer.shadowMap.enabled = true;
	renderer.shadowMap.type = PCFSoftShadowMap;
	renderer.shadowMap.autoUpdate = false;
	const key = new DirectionalLight(0xffe7c1, 3.95);
	key.position.set(5, 6.1, -0.96);
	key.castShadow = true;
	key.shadow.mapSize.set(1536, 1536);
	Object.assign(key.shadow.camera, {
		left: -7,
		right: 7,
		top: 7,
		bottom: -7,
		near: 0.1,
		far: 26,
	});
	key.shadow.camera.updateProjectionMatrix();
	key.shadow.normalBias = 0.007;
	key.shadow.bias = -0.00023;
	const rim = new DirectionalLight(0x9fcfff, 7.2);
	rim.position.set(-5, 1.27, -5.42);
	const bounce = new DirectionalLight(0xff8641, 0.28);
	bounce.position.set(-4, -2, 1);
	scene.add(key, rim, bounce, new HemisphereLight(0xe1e9eb, 0x302328, 0.19));
	const thruster = new PointLight(0x6cc7ff, 1.35, 2);
	thruster.position.set(-7.55, 0.1, 0.51);
	const dock = new PointLight(0xffb86b, 6.6, 5.6);
	dock.position.set(3.7, -2.1, 3.8);
	const bay = new PointLight(0xa4cdff, 6, 5.8);
	bay.position.set(-1.7, 3.7, 3.2);
	const inspection = new PointLight(0xffcc66, 0, 4.2);
	scene.add(thruster, dock, bay, inspection);
	// Light the selected part from its service side, clear of its casing.
	function inspect(part?: Group, tone?: LcarsTone) {
		inspection.intensity = 0;
		if (!part) {
			return inspection.color;
		}
		const bounds = new Box3().setFromObject(part);
		bounds.getCenter(inspection.position);
		inspection.position.y += 0.81;
		inspection.position.z = bounds.max.z + 1.04;
		const color = getComputedStyle(renderer.domElement)
			.getPropertyValue('--helm-ui-color-' + tone)
			.trim();
		inspection.color.set(color || 0xffeec9);
		inspection.intensity = 1.62;
		return inspection.color;
	}
	const finish = paintMap();
	// The green channel controls roughness. Brushed metal retains a
	// sharper highlight near its polished edges and catch points.
	const brushing = texture(256, 256, (ctx) => {
		ctx.fillStyle = '#aaa';
		ctx.fillRect(0, 0, 256, 256);
		for (let i = 0; i < 256; i++) {
			const level =
				154 +
				Math.round(33 * Math.sin(i * 8.11) + 16 * Math.cos(i * 0.259));
			ctx.fillStyle = 'rgb(' + level + ',' + level + ',' + level + ')';
			ctx.fillRect(0, i, 256, 1);
		}
		ctx.strokeStyle = '#626262';
		ctx.lineWidth = 5;
		ctx.strokeRect(0, 0, 256, 256);
	});
	brushing.colorSpace = '';
	brushing.wrapS = brushing.wrapT = RepeatWrapping;
	const materials = {
		paint: new MeshStandardMaterial({
			vertexColors: true,
			map: finish,
			roughness: 0.6,
			roughnessMap: finish,
			bumpMap: finish,
			bumpScale: 0.004,
			metalness: 0.14,
		}),
		metal: new MeshStandardMaterial({
			vertexColors: true,
			roughness: 0.63,
			roughnessMap: brushing,
			metalness: 0.78,
		}),
		glass: new MeshStandardMaterial({
			vertexColors: true,
			roughness: 0.16,
			metalness: 0.62,
			emissive: 0x0d170d,
		}),
		light: new MeshBasicMaterial({ vertexColors: true, toneMapped: false }),
	};
	function apply(group: Group) {
		for (const mesh of group.children) {
			if (mesh instanceof Mesh) {
				mesh.material = materials[mesh.name as keyof typeof materials];
			}
		}
	}
	function dispose() {
		key.shadow.dispose();
		reflected.dispose();
		for (const resource of [
			finish,
			brushing,
			...Object.values(materials),
		]) {
			resource.dispose();
		}
	}
	return { apply, inspect, dispose };
}
