import {
	AdditiveBlending,
	Color,
	DoubleSide,
	Group,
	MathUtils,
	Mesh,
	MeshBasicMaterial,
	Plane,
	PlaneGeometry,
	TorusGeometry,
	PointLight,
	Scene,
	ShaderMaterial,
	Vector3,
	type PerspectiveCamera,
	type WebGLRenderer,
} from 'three';
import { sky } from '../sky';
import { meridianRange } from '../explorer';
import { sides } from '../fabrication';

type Playback = { progress: number; show: (progress: number) => void };

// The rail charges from the feeds toward both ends. The remainder of the
// emissive geometry, including work lights, stays at normal brightness.
function coils(charge: { value: number }) {
	const rail = new MeshBasicMaterial({
		vertexColors: true,
		toneMapped: false,
	});
	rail.onBeforeCompile = (shader) => {
		shader.uniforms.charge = charge;
		shader.uniforms.railColor = { value: new Color(0x44ffe0) };
		shader.vertexShader =
			'varying float axial;\n' +
			shader.vertexShader.replace(
				'#include <begin_vertex>',
				`#include <begin_vertex>\naxial = abs(atan(position.z,position.y))*.75;`
			);
		shader.fragmentShader =
			`
			uniform float charge;
			uniform vec3 railColor;
			varying float axial;
		` +
			shader.fragmentShader.replace(
				'#include <color_fragment>',
				`
			#include <color_fragment>
			if (distance(diffuseColor.rgb,railColor)<0.01) {
				float front = charge * 2.75 - axial;
				float activeCoil = smoothstep(0.,0.3,front);
				float peak = exp(-40.*pow(abs(front - 0.17),2.));
				diffuseColor.rgb = railColor*(0.15+activeCoil*1.25)+vec3(peak);
			}
		`
			);
	};
	return rail;
}

// A field cross-section in the ship's local YZ plane. The iris takes its
// shape from several phase-shifted waves converging on one boundary.
function aperture() {
	const material = new ShaderMaterial({
		transparent: true,
		depthWrite: false,
		side: DoubleSide,
		blending: AdditiveBlending,
		uniforms: { time: { value: 0 }, open: { value: 0 } },
		vertexShader: `
			varying vec2 field;
			void main(){
				field = position.xy;
				gl_Position=projectionMatrix * modelViewMatrix * vec4(position,1.);
			}
		`,
		fragmentShader: `
			uniform float time;
			uniform float open;
			varying vec2 field;
			void main(){
				float r = length(field);
				float a = atan(field.y,field.x);
				float drift=sin(5.*a+time*26.)*.05+sin(13.*a-time*21.)*.022;
				float d = r - 4.27*open - drift;
				float boundary = exp(-abs(d)*5.);
				float thread = exp(-abs(d)*48.);
				float fringe = 0.;
				for(int i=1;i<6;i++){
					float phase=float(i)*2.;
					float w = d+sin(phase+a*3.+time*27.)*.105+drift*phase*.25;
					fringe += exp(-abs(w)*82.)*.4;
				}
				float inner = max(0.,-d);
				float caustic = sin(27.*inner-6.*a+drift*12.+time*67.);
				float depth = (0.14 + 0.08*caustic) * exp(-inner*.68)*step(d,0.);
				float crest = pow(abs(cos(a+.32)),8.);
				float light = (boundary*.69+fringe+depth+thread)*(.7+crest*1.4);
				vec3 tint=mix(vec3(.23,.84,.77),vec3(.57,.76,1.),sin(a*3.)*.5+.5);
				gl_FragColor=vec4(tint+vec3(thread*.65),min(1.,light*open));
			}
		`,
	});
	const plane = new Mesh(new PlaneGeometry(11, 11), material);
	plane.rotation.y = Math.PI / 2;
	plane.raycast = () => {};
	return plane;
}

// A narrow sheath of scattered light follows the physical ring.
// Its alpha rises at the same wavefront as the embedded winding.
function corona(charge: { value: number }, cut: Plane) {
	const geometry = new TorusGeometry(2.6 + 0.205, 0.184, 16, 112);
	geometry.rotateY(Math.PI / 2).translate(-2.75, 0, 0);
	const material = new ShaderMaterial({
		transparent: true,
		depthWrite: false,
		blending: AdditiveBlending,
		uniforms: { charge, cutoff: { value: cut.constant } },
		vertexShader: `
			varying vec3 eye,n,point;
			void main(){
				vec4 mv=modelViewMatrix*vec4(position,1.);
				eye=-mv.xyz;
				n=normalMatrix*normal;
				point=position;
				gl_Position=projectionMatrix*mv;
			}
		`,
		fragmentShader: `
			uniform float charge;
			uniform float cutoff;
			varying vec3 eye,n,point;
			void main(){
				if(point.x>cutoff)discard;
				float a=abs(atan(point.z,point.y));
				float f=smoothstep(.0,.28,charge*2.75-a*.75);
				float g=pow(max(0.,dot(normalize(eye),normalize(n))),3.);
				gl_FragColor=vec4(.14,.95,1.,g*f*.54);
			}
		`,
	});
	const mesh = new Mesh(geometry, material);
	mesh.raycast = () => {};
	return mesh;
}

export function installField(
	scene: Scene,
	renderer: WebGLRenderer,
	redraw: () => void,
	controller: Playback
) {
	const background = sky();
	scene.background = background;
	const gate = aperture();
	const charge = { value: 0 };
	const rail = coils(charge);
	const cut = new Plane(new Vector3(-1, 0, 0), 8);
	const sheath = corona(charge, cut);
	const lights = sides.map((s) => {
		const light = new PointLight(0x63ffdc, 0, 4.5);
		light.position.set(-2.28, -0.44, s * 3.15);
		return light;
	});
	const source = new PointLight(0xffae43, 0, 3.6);
	source.position.set(-1.76, 1.65, 0.24);
	const wash = new PointLight(0x8efde4, 0, 7.5);
	scene.add(...lights, gate, source, wash);
	renderer.localClippingEnabled = true;
	scene.add(sheath);
	function fit(part: Group) {
		for (const mesh of part.children) {
			if (!(mesh instanceof Mesh)) {
				continue;
			}
			if (part.userData.mount === 'drive' && mesh.name === 'light') {
				mesh.material = rail;
			}
			mesh.material.clippingPlanes = [cut];
		}
	}
	function show(progress: number) {
		controller.progress = progress;
		const ramp = (from: number, to: number) =>
			MathUtils.smoothstep(progress, from, to);
		const open = ramp(0.375, 0.602) * (1 - ramp(0.91, 0.99));
		const transit = ramp(0.674, 0.949);
		charge.value = ramp(0.12, 0.46);
		gate.visible = open > 0;
		gate.material.uniforms.time.value = progress;
		gate.material.uniforms.open.value = open;
		const bow = 7.52;
		gate.position.x = MathUtils.lerp(bow, -7.03, transit);
		cut.constant = gate.position.x;
		sheath.visible = charge.value > 0;
		sheath.material.uniforms.cutoff.value = cut.constant;
		wash.position.set(gate.position.x - 0.88, 2.51, 1.23);
		wash.intensity = 22 * open;
		source.intensity = ramp(0.014, 0.17) * (1 - ramp(0.27, 0.46)) * 6;
		const angle = charge.value * Math.PI;
		lights.forEach((light, i) => {
			light.position.set(
				-3.24,
				2.4 * Math.cos(angle),
				sides[i] * 2.4 * Math.sin(angle)
			);
			light.intensity = 8 * charge.value * (1 - ramp(0.71, 0.89));
		});
		redraw();
	}
	controller.show = show;
	show(controller.progress);
	function distance(camera: PerspectiveCamera, centre: Vector3) {
		const open = gate.material.uniforms.open.value;
		const range = meridianRange(camera, centre);
		const gateRange = Math.max(78, 104 / camera.aspect);
		return MathUtils.lerp(range, Math.max(range, gateRange), open);
	}
	function dispose() {
		controller.show = (progress) => {
			controller.progress = progress;
		};
		scene.remove(...lights, source, wash, gate);
		sheath.removeFromParent();
		sheath.geometry.dispose();
		sheath.material.dispose();
		background.dispose();
		rail.dispose();
		gate.geometry.dispose();
		gate.material.dispose();
	}
	return { fit, distance, outline: () => controller.progress === 0, dispose };
}
