import { ringColors, type RingAction } from '../action-ring';
import './register-ring.css';

export const registerReasons: Record<RingAction, string> = {
	transmit: 'A short arc moves outward toward the next unknown connection.',
	scan: 'One band fills over the course of a sweep. The bright edge marks elapsed time.',
	jump: 'Two blue arcs close the spaces between them as the drive aligns. At full lock the ship still holds.',
	'jump-target':
		'Two short bands turn around the next stop, leaving the center open for its star or waypoint.',
	survey: 'Two linked arcs turn together, surveying the whole system.',
	resources:
		'A narrow band slides across a wider one to suggest comparison with a known mineral signature.',
	mine: 'The inner band scoops upward from the deposit below. Only the cargo count confirms a haul.',
	wrecks: 'A pair of bands scans from side to side, leaving the center clear.',
	salvage:
		'The sides of the ring close in on the star like a gripper recovering a module.',
};

export const registerSources = [
	{
		label: 'NASA · Coded ranging and elapsed time',
		url: 'https://science.nasa.gov/learn/basics-of-space-flight/chapter13-1/',
	},
	{
		label: 'NASA · Phase lock and reference signals',
		url: 'https://science.nasa.gov/learn/basics-of-space-flight/chapter11-2/',
	},
	{
		label: 'ESA · Gaia telescope geometry',
		url: 'https://gea.esac.esa.int/archive/documentation/GEDR3/Introduction/chap_cu0int/cu0int_sec_mission/cu0int_ssec_spacecraft_intro.html',
	},
	{
		label: 'NASA · EMIT mineral signatures',
		url: 'https://science.nasa.gov/photojournal/emit-instruments-first-light-2/',
	},
	{
		label: 'NASA · RASSOR excavation drums',
		url: 'https://technology.nasa.gov/patent/KSC-TOPS-7',
	},
	{
		label: 'NOAA · Side-scan sonar for wreck surveys',
		url: 'https://oceanexplorer.noaa.gov/technology/sonar-side-scan/',
	},
	{
		label: 'ESA · ClearSpace-1 capture system (PDF)',
		url: 'https://conference.sdo.esoc.esa.int/proceedings/sdc9/paper/317/SDC9-paper317.pdf',
	},
];

function marks(kind: RingAction, progress: number) {
	switch (kind) {
		case 'transmit':
			return (
				<>
					<path d="M9 -10 Q17 0 9 10" opacity=".52" />
					<path className="register-send" d="M14 -13 Q24 0 14 13" />
				</>
			);
		case 'scan':
			return (
				<>
					<circle r="16" opacity=".25" />
					<circle
						r="16"
						pathLength="100"
						transform="rotate(-90)"
						strokeDasharray={`${progress * 100} 100`}
					/>
					<g transform={`rotate(${progress * 360})`}>
						<path
							className="register-tip"
							stroke="white"
							strokeWidth="2"
							d="M0 -19V-13"
						/>
					</g>
				</>
			);
		case 'jump':
			return (
				<g className="register-lock">
					<circle
						r="16"
						pathLength="100"
						transform="rotate(-90)"
						strokeDasharray={`${30 + progress * 20} ${
							20 - progress * 20
						}`}
					/>
				</g>
			);
		case 'jump-target':
			return (
				<path
					className="register-receive"
					d="M-10 -13 Q0 -19 10 -13 M-10 13 Q0 19 10 13"
				/>
			);
		case 'survey':
			return (
				<circle
					className="register-orbit"
					r="16"
					pathLength="100"
					strokeDasharray="55 5 25 15"
				/>
			);
		case 'resources':
			return (
				<>
					<path d="M-13 -10 Q0 -23 13 -10" opacity=".42" />
					<path
						className="register-compare"
						d="M-6 -15 Q0 -18 6 -15"
					/>
				</>
			);
		case 'mine':
			return (
				<>
					<path d="M-14 12Q0 26 14 12" opacity=".5" />
					<path className="register-lift" d="M-9 9Q0 17 9 9" />
				</>
			);
		case 'wrecks':
			return (
				<g className="register-scan">
					<path d="M-12 -11 Q-21 0 -12 11 M12 -11 Q21 0 12 11" />
				</g>
			);
		case 'salvage':
			return (
				<g className="register-grip">
					<path d="M-9 -14 Q-27 0 -9 14 M9 -14 Q27 0 9 14" />
				</g>
			);
	}
}

export function RegisterRing({
	kind,
	progress = 0,
	paused = false,
}: {
	kind: RingAction;
	progress?: number;
	paused?: boolean;
}) {
	return (
		<svg
			aria-hidden="true"
			className="helm-action-ring-sample helm-register-ring"
			data-action={kind}
			data-paused={paused}
			viewBox="-24 -24 48 48"
			fill="none"
			stroke="currentColor"
			strokeWidth="5"
			style={{ color: ringColors[kind] }}
		>
			{marks(kind, Math.max(0, Math.min(1, progress)))}
		</svg>
	);
}
