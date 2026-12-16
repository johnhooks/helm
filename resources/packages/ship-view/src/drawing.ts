import {
	Color,
	Group,
	Mesh,
	NearestFilter,
	type Camera,
	Scene,
	ShaderMaterial,
	Vector2,
	WebGLRenderTarget,
	type WebGLRenderer,
} from 'three';
import { FullScreenQuad } from 'three/examples/jsm/postprocessing/Pass.js';
import { mounts, type PioneerMount } from './variants';
import type { PioneerViewProps } from './pioneer-view';

// Record the nearest visible surface. Adjacent triangles on smooth surfaces
// share a part number and paint, so their tessellation never becomes ink.
function surface(id: number, lamp: boolean) {
	return new ShaderMaterial({
		vertexColors: true,
		uniforms: { part: { value: id / 8 }, lamp: { value: Number(lamp) } },
		vertexShader: `
			varying vec3 paint;
			void main(){
				paint=color.rgb;
				gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.);
			}
		`,
		fragmentShader: `
			varying vec3 paint;
			uniform float part,lamp;
			void main(){
				float enamel=dot(paint,vec3(.3,.6,.1));
				float stripe=step(.54,paint.r)*step(paint.g,.14);
				gl_FragColor=vec4(part,gl_FragCoord.z,enamel,max(.5*stripe,lamp));
			}
		`,
	});
}

export function createDrawing(canvas: HTMLCanvasElement) {
	const scene = new Scene();
	const target = new WebGLRenderTarget(1, 1, {
		minFilter: NearestFilter,
		magFilter: NearestFilter,
	});
	const materials = Array.from({ length: 7 }, (_, i) => [
		surface(i, false),
		surface(i, true),
	]);
	const style = getComputedStyle(canvas);
	const tone = (name: string) =>
		new Color(
			style.getPropertyValue('--helm-ui-color-' + name).trim() ||
				'#f0e6d2'
		);
	const colors = Array.from({ length: 7 }, () => tone('text'));
	const stepSize = new Vector2();
	const pen = new ShaderMaterial({
		depthTest: false,
		depthWrite: false,
		uniforms: {
			surfaces: { value: target.texture },
			pixel: { value: stepSize },
			colors: { value: colors },
			selection: { value: 0 },
			paper: { value: tone('bg') },
			amber: { value: tone('gold') },
			coral: { value: tone('coral') },
		},
		vertexShader: `
			varying vec2 coord;
			void main() {
				coord=uv;
				gl_Position=vec4(position.xy,0.,1.);
			}
		`,
		fragmentShader: `
			varying vec2 coord;
			uniform sampler2D surfaces;
			uniform vec2 pixel;
			uniform vec3 colors[7],paper,amber,coral;
			uniform int selection;
			int id(vec4 sampleValue){return int(sampleValue.r*8.+.5);}
			void main(){
				vec4 c=texture2D(surfaces,coord);
				int centre=id(c), index=centre;
				float edge=0., seam=0.;
				for(int i=0;i<8;i++){
					float angle=float(i)*.78539816;
					vec2 d=vec2(cos(angle),sin(angle))*pixel;
					vec4 n=texture2D(surfaces,coord+d);
					int adjacent=id(n);
					if(adjacent!=centre){
						edge+=1.;
						if(index==0 || (selection>0 && adjacent==selection)) index=adjacent;
					} else if(centre>0){
						float depth=smoothstep(.004,.015,abs(n.g-c.g));
						float panel=smoothstep(.28,.57,abs(n.b-c.b));
						seam+=max(depth,panel);
					}
				}
				vec3 ink=colors[index];
				bool activePart=selection>0 && index==selection;
				float weight=smoothstep(.3,3.,edge);
				float detail=min(.43,seam*.096);
				vec3 col=mix(paper,ink,detail*.78);
				if(c.a>.8 && centre>0) col=amber;
				else if(c.a>.3 && centre>0 && seam>.5) col=mix(col,coral,.67);
				if(selection>0 && centre==selection) col=mix(col,ink,.064);
				col=mix(col,ink,weight*(activePart ? 1. : .82));
				if(selection>0 && !activePart){
					vec3 grey=vec3(dot(col,vec3(.2126,.7152,.0722)));
					col=mix(paper,mix(grey,col,.16),.19);
				}
				gl_FragColor=vec4(col,1.);
				#include <colorspace_fragment>
			}
		`,
	});
	const quad = new FullScreenQuad(pen);
	function update(
		groups: Group[],
		slots: PioneerViewProps['slots'],
		selected?: PioneerMount
	) {
		scene.clear();
		for (const group of groups) {
			const mount: PioneerMount | undefined = group.userData.mount;
			const id = mount ? mounts.indexOf(mount) + 2 : 1;
			if (mount) {
				colors[id].copy(tone(slots[mount].tone ?? 'text'));
			}
			group.updateMatrixWorld();
			for (const mesh of group.children) {
				if (!(mesh instanceof Mesh)) {
					continue;
				}
				const proxy = new Mesh(
					mesh.geometry,
					materials[id][Number(mesh.name === 'light')]
				);
				proxy.matrixAutoUpdate = false;
				proxy.matrix.copy(mesh.matrixWorld);
				scene.add(proxy);
			}
		}
		pen.uniforms.selection.value = selected
			? mounts.indexOf(selected) + 2
			: 0;
	}
	function draw(renderer: WebGLRenderer, camera: Camera) {
		target.setSize(canvas.width, canvas.height);
		stepSize.set(1 / canvas.clientWidth, 1 / canvas.clientHeight);
		renderer.setRenderTarget(target);
		renderer.render(scene, camera);
		renderer.setRenderTarget(null);
		quad.render(renderer);
	}
	function dispose() {
		scene.clear();
		for (const material of materials.flat()) {
			material.dispose();
		}
		target.dispose();
		pen.dispose();
		quad.dispose();
	}
	return { update, draw, dispose };
}
