import { ringColors, type RingAction } from '../action-ring';
import './field-ring.css';

export const fieldReasons: Record<RingAction, string> = {
	transmit:
		'A point sweeps the arc facing the target. The far side stays open.',
	scan: 'One thin track measures the sweep. The tip stays at the measured fraction, even on a miss.',
	jump: 'Two points approach the same bearing. They meet at full lock while the star stays put.',
	'jump-target':
		'A point turns with an open arc around the next stop, leaving the destination visible.',
	survey: 'One light circles the entire star to show a broad survey.',
	resources:
		'A light samples a narrow band above the star, like reading part of a spectrum.',
	mine: 'The light dips inward, suggesting repeated extraction from a known deposit.',
	wrecks: 'Two lights sweep opposite sides of the star like a side scan.',
	salvage:
		'Paired lights draw inward together to suggest a grip on a known wreck.',
};

export const fieldSources = [
	{
		label: 'Beam pointing and phase lock · NASA',
		url: 'https://science.nasa.gov/learn/basics-of-space-flight/chapter10-1/',
	},
	{
		label: 'Measured progress · Apple',
		url: 'https://developer.apple.com/design/human-interface-guidelines/progress-indicators',
	},
	{
		label: 'Sky survey · ESA Gaia',
		url: 'https://www.esa.int/media/gaia-scanning-the-sky-en-338906',
	},
	{
		label: 'Mineral spectra · NASA EMIT',
		url: 'https://earth.jpl.nasa.gov/emit/',
	},
	{
		label: 'Excavation drums · NASA IPEx',
		url: 'https://www.nasa.gov/infrastructure-pilot-excavator/',
	},
	{
		label: 'Side-scan sonar · NOAA',
		url: 'https://www.nauticalcharts.noaa.gov/learn/hydrographic-survey-equipment.html',
	},
	{
		label: 'Grapple · Canadian Space Agency',
		url: 'https://www.asc-csa.gc.ca/eng/iss/canadarm2/about.asp',
	},
];

interface FieldRingProps {
	kind: RingAction;
	progress?: number;
	paused?: boolean;
}

function geometry(kind: RingAction, fraction: number) {
	switch (kind) {
		case 'transmit':
			return (
				<>
					<path d="M8 -15 A17 17 0 0 1 8 15" />
					<circle className="field-aim" cx="17" r="2.5" />
				</>
			);
		case 'scan':
			return (
				<>
					<circle className="field-track" r="17" opacity=".32" />
					<circle
						className="field-track"
						r="17"
						pathLength="100"
						strokeDasharray={`${fraction * 100} 100`}
						transform="rotate(-90)"
						strokeWidth="2.4"
					/>
					<g transform={`rotate(${fraction * 360})`}>
						<circle cy="-17" r="2.6" className="field-tip" />
					</g>
				</>
			);
		case 'jump':
			return (
				<>
					<circle className="field-track" r="17" opacity=".6" />
					{[-1, 1].map((side) => (
						<g
							key={side}
							transform={`rotate(${side * (1 - fraction) * 82})`}
						>
							<circle cx="17" r="2.7" />
						</g>
					))}
					<path className="field-align" d="M22 0H15" />
				</>
			);
		case 'jump-target':
			return (
				<g className="field-receive">
					<path d="M-9 -15 A17.5 17.5 0 1 1 -9 15" />
					<circle cx="-17" r="2.5" />
				</g>
			);
		case 'survey':
			return (
				<>
					<circle className="field-track" r="17" opacity=".62" />
					<g className="field-turn">
						<path
							d="M-12 -12A17 17 0 0 1 0 -17"
							strokeWidth="2.6"
						/>
						<circle cy="-17" r="2.5" />
					</g>
				</>
			);
		case 'resources':
			return (
				<>
					<path d="M-13 -11A17 17 0 0 1 13 -11 M-9 14Q0 20 9 14" />
					<circle className="field-aim" cy="-17" r="2.5" />
				</>
			);
		case 'mine':
			return (
				<>
					<path d="M-14 8A16 16 0 0 0 14 8" />
					<circle className="field-lift" cy="19" r="2.6" />
				</>
			);
		case 'wrecks':
			return (
				<>
					<path d="M-12 -12A17 17 0 0 0 -12 12M12 -12A17 17 0 0 1 12 12" />
					<g className="field-aim">
						<circle cx="-17" r="2.4" />
						<circle cx="17" r="2.4" />
					</g>
				</>
			);
		case 'salvage':
			return (
				<>
					<path d="M-13 -10Q-22 0 -13 10 M13 -10Q22 0 13 10" />
					<g className="field-grip">
						<circle cx="-13" r="2.5" />
						<circle cx="13" r="2.5" />
					</g>
				</>
			);
	}
}

export function FieldRing({
	kind,
	progress = 0,
	paused = false,
}: FieldRingProps) {
	return (
		<svg
			className="helm-action-ring-sample helm-field-ring"
			viewBox="-24 -24 48 48"
			width="100%"
			height="100%"
			data-action={kind}
			data-paused={paused}
			style={{ color: ringColors[kind] }}
			aria-hidden="true"
		>
			{geometry(kind, Math.max(0, Math.min(1, progress)))}
		</svg>
	);
}
