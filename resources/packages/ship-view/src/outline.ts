import {
	Camera,
	Color,
	Group,
	LinearMipmapLinearFilter,
	Mesh,
	MeshBasicMaterial,
	RedFormat,
	Scene,
	ShaderMaterial,
	Vector2,
	WebGLRenderTarget,
	WebGLRenderer,
} from 'three';
import { FullScreenQuad } from 'three/examples/jsm/postprocessing/Pass.js';

// A single visibility mask distinguishes the sky (0), the rest of the ship
// (0.25) and the visible surface of the selected module (1).
export function createOutline() {
	const scene = new Scene();
	const mask = new WebGLRenderTarget(1, 1, {
		format: RedFormat,
		generateMipmaps: true,
		minFilter: LinearMipmapLinearFilter,
	});
	const on = new MeshBasicMaterial({ color: 0xffffff });
	const off = new MeshBasicMaterial({ color: new Color().setScalar(0.25) });
	const pixel = new Vector2();
	const tint = new Color();
	const glow = new ShaderMaterial({
		transparent: true,
		depthWrite: false,
		depthTest: false,
		uniforms: {
			mask: { value: mask.texture },
			pixel: { value: pixel },
			tint: { value: tint },
		},
		vertexShader: `
			varying vec2 coord;
			void main() {
				coord = uv;
				gl_Position = vec4(position.xy, 0., 1.);
			}
		`,
		fragmentShader: `
			varying vec2 coord;
			uniform sampler2D mask;
			uniform vec2 pixel;
			uniform vec3 tint;

			float selected(float value) {
				return clamp((value - .251) / .749, 0., 1.);
			}
			void main() {
				float surface = texture2D(mask, coord).r;
				float inside = selected(surface);
				// Sample on both sides of the edge. Lower-resolution levels
				// provide a soft falloff without a separate blur pass.
				float edge = 0.;
				for (int i = 0; i < 8; ++i) {
					float angle = float(i) * 0.785398;
					vec2 delta = vec2(cos(angle), sin(angle)) * pixel;
					edge += selected(texture2D(mask, coord + delta).r);
				}
				float rim = smoothstep(0.04, 0.39, abs(edge / 8. - inside));
				float halo = abs(selected(textureLod(mask, coord, 3.).r) - inside);
				float alpha = min(1., rim + halo * 0.84);
				float shade = .48 * step(.12, surface) * (1. - inside) * (1. - alpha);
				vec3 light = mix(tint * tint, tint + 0.22, rim);
				gl_FragColor = vec4(light * alpha / max(.001, alpha + shade), alpha + shade);
				#include <colorspace_fragment>
			}
		`,
	});
	const quad = new FullScreenQuad(glow);
	function update(
		groups: Group[],
		selected: Group | undefined,
		color: Color
	) {
		scene.clear();
		if (!selected) {
			return;
		}
		tint.copy(color);
		for (const group of groups) {
			for (const part of group.children) {
				if (part instanceof Mesh) {
					// The main pass has already placed the module in its socket.
					const silhouette = new Mesh(
						part.geometry,
						group === selected ? on : off
					);
					silhouette.matrixAutoUpdate = false;
					silhouette.matrix = part.matrixWorld;
					scene.add(silhouette);
				}
			}
		}
	}
	function draw(renderer: WebGLRenderer, camera: Camera) {
		if (!scene.children.length) {
			return;
		}
		const canvas = renderer.domElement;
		mask.setSize(canvas.width, canvas.height);
		pixel.set(1.3 / canvas.clientWidth, 1.3 / canvas.clientHeight);
		renderer.setRenderTarget(mask);
		renderer.render(scene, camera);
		renderer.setRenderTarget(null);
		renderer.autoClear = false;
		quad.render(renderer);
		renderer.autoClear = true;
	}
	function dispose() {
		scene.clear();
		for (const resource of [mask, on, off, glow, quad]) {
			resource.dispose();
		}
	}
	return { update, draw, dispose };
}
