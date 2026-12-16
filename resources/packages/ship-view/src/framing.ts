import { MathUtils, Vector3, type PerspectiveCamera } from 'three';

type Section = [
	aft: number,
	fore: number,
	bottom: number,
	top: number,
	halfWidth: number,
];

// The common installation envelope keeps the camera still when hardware
// changes. Project its corners onto the camera axes so a high orbit can
// show the full spine even on a shallow, wide display.
export function cameraRange(
	sections: Section[],
	minimum: number,
	margin = 1.075
) {
	const corners = sections.flatMap(([aft, fore, bottom, top, side]) =>
		[aft, fore].flatMap((x) =>
			[bottom, top].flatMap((y) =>
				[-side, side].map((z) => new Vector3(x, y, z))
			)
		)
	);
	return (camera: PerspectiveCamera, pivot: Vector3) => {
		const inverse = camera.quaternion.clone().invert();
		const scale = margin / Math.tan(MathUtils.degToRad(camera.fov * 0.5));
		const point = new Vector3();
		let distance = minimum;
		for (const corner of corners) {
			point.subVectors(corner, pivot).applyQuaternion(inverse);
			distance = Math.max(
				distance,
				point.z +
					scale *
						Math.max(
							Math.abs(point.x) / camera.aspect,
							Math.abs(point.y)
						)
			);
		}
		return distance;
	};
}
