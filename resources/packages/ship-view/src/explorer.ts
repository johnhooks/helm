import {
	Color,
	Mesh,
	MeshBasicMaterial,
	type PerspectiveCamera,
	type Vector3,
} from 'three';
import { cameraRange } from './framing';
import type { PioneerDesign } from './renderer';
import { meridianFrame, meridianPart } from './meridian';
import { engines, ringDrive } from './propulsion';
import { sky } from './sky';

const range = cameraRange(
	[
		[-6.73, -4.73, -1.2, 1.2, 1.18],
		[-3.14, -2.36, -2.98, 2.98, 2.98],
		[-2.25, 3, -1.35, 1.59, 1.6],
		[3, 6.18, -1.6, 1.55, 1.64],
		[4.03, 6.04, 1.0, 2.25, 0.96],
		[6.0, 7.19, -1.26, 1.09, 1.31],
	],
	40,
	1.055
);
export function meridianRange(camera: PerspectiveCamera, centre: Vector3) {
	centre.x = -0.1;
	return range(camera, centre);
}

// The pilot fits the ring. The twin sublight bank belongs to the frame.
// Keep jump playback and the experimental motor chooser in Storybook.
export const explorer: PioneerDesign = {
	name: 'Meridian',
	frame: meridianFrame,
	system: (mount, slug) =>
		mount === 'drive' ? ringDrive(slug) : meridianPart(mount, slug),
	yaw: 0,
	pitch: 0,
	accessory: { id: 'Twin', build: () => engines('Twin') },
	setup(scene) {
		const background = sky();
		scene.background = background;
		const winding = new MeshBasicMaterial({
			color: new Color().setScalar(0.15),
			vertexColors: true,
			toneMapped: false,
		});
		return {
			distance(camera, centre) {
				// Crop the sky to the viewport so stars stay round on wide displays.
				const aspect = background.image.width / background.image.height;
				const x = Math.min(1, camera.aspect / aspect);
				const y = Math.min(1, aspect / camera.aspect);
				background.repeat.set(x, y);
				background.offset.set((1 - x) * 0.5, (1 - y) * 0.45);
				return meridianRange(camera, centre);
			},
			fit(part) {
				if (part.userData.mount === 'drive') {
					const light = part.getObjectByName('light');
					if (light instanceof Mesh) {
						light.material = winding;
					}
				}
			},
			dispose() {
				background.dispose();
				winding.dispose();
			},
		};
	},
};
