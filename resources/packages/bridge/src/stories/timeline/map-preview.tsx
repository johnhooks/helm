import { useCallback, useState } from 'react';
import { Sky, type SkyCamera } from '@helm/astrometric/sky';
import { ActivityNotice, Button, GameShell, FlightSummary } from '@helm/ui';
import type { Entry } from './records';

const stars = [
	['Sol', 'G', 0, 0, 0],
	['Tau Ceti', 'G', 9, 3.6, -6.9],
	['Alpha Centauri', 'G', -3.5, 1.8, 1.9],
	['Sirius', 'A', -7.3, -3.1, 3.3],
	['Procyon', 'F', -10.5, 4, 2.7],
	['Ross 154', 'M', 4.9, -6, 5.8],
	['Epsilon Eridani', 'K', 8.6, -1.5, 5.5],
	['Vega', 'A', 19, 11, -12],
	['Altair', 'A', -14, -8, 3.7],
	['Luyten', 'M', 4, 8, 8.6],
	['Wolf 359', 'M', -4, -6, -3],
	['Barnard’s Star', 'M', 1, 4, -4.3],
	['Ross 248', 'M', -8.2, 2, -6],
	['61 Cygni', 'K', 10, 4, 4],
].map(([title, spectral, x, y, z], i) => ({
	id: i + 1,
	node_id: i + 1,
	title: String(title),
	catalog_id: 'sample-' + i,
	spectral_class: String(spectral),
	x: Number(x),
	y: Number(y),
	z: Number(z),
	mass: 1,
	radius: 1,
	node_type: 'system',
}));
const routes = [
	{ id: 'a', from: 3, to: 1 },
	{ id: 'b', from: 3, to: 4 },
	{ id: 'c', from: 1, to: 12 },
];
const overlay = [
	{ id: 'tau', from: 1, to: 2, type: 'scan', state: 'active' },
] as const;
export function MapPreview({
	entry,
	onOpen,
	onChange,
}: {
	entry: Entry;
	onOpen: () => void;
	onChange: () => void;
}) {
	const [notice, setNotice] = useState(false);
	const dismiss = useCallback(() => setNotice(false), []);
	const [session] = useState<{ camera: SkyCamera }>(() => ({
		camera: {
			nodeId: 1,
			manual: true,
			detached: false,
			view: {
				x: 0,
				y: 0,
				z: 0,
				yaw: 0,
				pitch: 0.52,
				distance: Math.max(
					20,
					(42 * window.innerHeight) / window.innerWidth
				),
			},
		},
	}));
	const [local, setLocal] = useState(false);
	const active = entry.state === 'running';
	const link = (
		<button
			className="tl-link"
			type="button"
			data-state={entry.state}
			onClick={onOpen}
		>
			<FlightSummary
				kind="scan"
				tone="lilac"
				warning
				active={active}
				progress={active ? 0.6 : undefined}
				stamp={
					active
						? 'Route scan · Low power'
						: 'Scan failed · Out of power'
				}
				title="Tau Ceti · Timeline ↗"
				detail={
					active || notice
						? [
								entry.primary[1] + ' ' + entry.primary[0],
								active
									? 'Check at 16:55'
									: entry.duration + ' · ' + entry.spent,
						  ].join(' · ')
						: undefined
				}
			/>
		</button>
	);
	return (
		<GameShell
			notification={
				notice && (
					<ActivityNotice onDismiss={dismiss}>{link}</ActivityNotice>
				)
			}
		>
			<Sky
				display="lcars"
				session={session}
				starScale={1.45}
				stars={stars}
				routes={routes}
				routeOverlays={active ? [...overlay] : []}
				currentNodeId={1}
				showLabels
				progress={active ? 0.6 : 0}
				instrument={active ? 'transmit' : undefined}
				local={local}
				onLocal={setLocal}
			/>
			<div className="tl-sim">
				<Button
					size="sm"
					variant="secondary"
					onClick={() => {
						setNotice(active);
						onChange();
					}}
				>
					{active ? 'Simulate power loss' : 'Replay scan'}
				</Button>
			</div>
			{!notice && <div className="tl-pin">{link}</div>}
		</GameShell>
	);
}
