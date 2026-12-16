import type { CSSProperties } from 'react';

export type ShipRing =
	| 'jump'
	| 'transmit'
	| 'survey'
	| 'resources'
	| 'wrecks'
	| 'mine'
	| 'salvage';

export type RingAction = ShipRing | 'jump-target' | 'scan';

export const ringColors: Record<RingAction, string> = {
	jump: '#91d1ff',
	'jump-target': '#91d1ff',
	scan: '#dfb1ff',
	transmit: '#dfb1ff',
	survey: '#c59aff',
	resources: '#ffcd7e',
	mine: '#ffcd7e',
	wrecks: '#73e1da',
	salvage: '#73e1da',
};

export interface ActionRingProps {
	kind: RingAction;
	progress?: number;
	paused?: boolean;
}

// Only the sweep and lock use the action clock. Foreground motion can
// signal activity between checkpoints without advancing those readings.
function marks(kind: RingAction, fraction: number, lockAngle: number) {
	switch (kind) {
		case 'jump':
			return {
				fixed: (
					<>
						<path d="M10 -12 A16 16 0 0 1 10 12 M-10 12 A16 16 0 0 1 -10 -12" />
						<path
							transform={`rotate(${lockAngle})`}
							d="M13 -16 A20.6 20.6 0 0 1 13 16 M-13 16 A20.6 20.6 0 0 1 -13 -16"
						/>
					</>
				),
				live: <path strokeWidth="3" d="M14 0H22 M-14 0H-22" />,
			};
		case 'jump-target':
			return {
				fixed: null,
				live: (
					<path
						strokeWidth="2.4"
						d="M-13 -13A18.4 18.4 0 0 1 13 -13 M-13 13A18.4 18.4 0 0 0 13 13"
					/>
				),
			};
		case 'transmit':
			return {
				fixed: (
					<path d="M-12 -11 A16 16 0 0 0 -12 11 M11 -12 A16 16 0 0 1 11 12" />
				),
				live: <path d="M17 -12 A21 21 0 0 1 17 12" />,
			};
		case 'scan':
			return {
				fixed: (
					<>
						<circle r="17" opacity=".4" />
						<circle
							r="17"
							pathLength="100"
							transform="rotate(-90)"
							strokeDasharray={`${fraction * 100} 100`}
						/>
					</>
				),
				live: (
					<circle
						transform={`rotate(${fraction * 360})`}
						cy="-17"
						r="3.2"
						fill="currentColor"
						stroke="none"
					/>
				),
			};
		case 'survey':
			return {
				fixed: (
					<circle
						r="16"
						pathLength="100"
						strokeDasharray="19 6"
						transform="rotate(11)"
						opacity=".75"
					/>
				),
				live: <path d="M0 -13V-22 A22 22 0 0 0 -13 -17.75 M0 13V22" />,
			};
		case 'resources':
			return {
				fixed: (
					<path d="M-14 10 A17 17 0 0 1 -14 -10 M14 10 A17 17 0 0 0 14 -10" />
				),
				live: (
					<path d="M-8 -15V-19 M-4 -16V-22 M0 -16V-19 M4 -16V-22 M8 -15V-19 M-8 15V19 M-4 16V22 M0 16V19 M4 16V22 M8 15V19" />
				),
			};
		case 'wrecks':
			return {
				fixed: (
					<path d="M-17 -10V-17H-10 M10 -17H17V-10 M17 10V17H10 M-10 17H-17V10" />
				),
				live: (
					<g fill="currentColor" stroke="none">
						{[0, 90, 180, 270].map((angle) => (
							<circle
								key={angle}
								r="2.1"
								cy="-15"
								transform={`rotate(${angle})`}
							/>
						))}
					</g>
				),
			};
		case 'mine':
			return {
				fixed: (
					<path d="M-11 -11 A16 16 0 0 0 -11 11 M11 -11 A16 16 0 0 1 11 11" />
				),
				live: (
					<path d="M-7 -21L0 -17L7 -21 M-7 -16L0 -12L7 -16 M-7 13L0 17L7 13 M-7 18L0 22L7 18" />
				),
			};
		case 'salvage':
			return {
				fixed: <path d="M-7 -15H7 M-7 15H7" />,
				live: (
					<path d="M-13 -10L-18 -6V6L-13 10 M13 -10L18 -6V6L13 10 M-21 0H-13 M13 0H21" />
				),
			};
	}
}

export function ActionRing({
	kind,
	progress = 0,
	paused = false,
}: ActionRingProps) {
	const fraction = Math.max(0, Math.min(1, progress));
	const lockAngle = (1 - fraction) * 90;
	const { fixed, live } = marks(kind, fraction, lockAngle);
	return (
		<span
			aria-hidden="true"
			className="helm-action-ring"
			style={
				{
					color: ringColors[kind],
					'--helm-lock-angle':
						kind === 'jump' ? `${lockAngle}deg` : undefined,
				} as CSSProperties
			}
			data-action={kind}
			data-paused={paused}
		>
			{fixed && <svg viewBox="-24 -24 48 48">{fixed}</svg>}
			<svg viewBox="-24 -24 48 48" className="helm-action-ring__live">
				{live}
			</svg>
		</span>
	);
}
