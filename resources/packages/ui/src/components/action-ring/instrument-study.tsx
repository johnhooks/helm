import { useState, type ComponentType, type CSSProperties } from 'react';
import { ringColors, type RingAction } from './action-ring';
import './stories.css';

export interface InstrumentFamily {
	name: string;
	Ring: ComponentType<{
		kind: RingAction;
		progress?: number;
		paused?: boolean;
	}>;
	reasons: Record<RingAction, string>;
	sources: ReadonlyArray<{ label: string; url: string }>;
}

const actions: Record<RingAction, string> = {
	transmit: 'Route scan · Ship',
	scan: 'Route scan · Target',
	jump: 'Phase lock · Ship',
	'jump-target': 'Phase lock · Target',
	survey: 'System survey',
	resources: 'Resource search',
	mine: 'Mining',
	wrecks: 'Salvage search',
	salvage: 'Salvage',
};
const kinds = Object.keys(actions) as RingAction[];

// All three families use the same game events, scale and lighting.
const purpose: Record<RingAction, string> = {
	transmit:
		'The ship holds position while the scanner probes toward the next unknown connection.',
	scan: 'One sweep can end without a discovery. Only confirmed waypoints shorten the gap.',
	jump: 'The drive aligns with the next stop. Even at full lock the ship waits for confirmation.',
	'jump-target':
		'The target is the next stop on this leg. It may be a waypoint well short of the destination.',
	survey: 'The broad survey records planets and belts in orbital order as the sensors resolve them.',
	resources:
		'Focused sensors search for deposits. Study time and power accumulate between discoveries.',
	mine: 'Each successful cycle moves a batch of material from a known deposit into the hold.',
	wrecks: 'The scanner looks for a recoverable wreck. It cannot report equipment before a detection.',
	salvage:
		'Each successful transfer brings one available module aboard, subject to cargo space.',
};

const principles: Record<string, string> = {
	Continuous:
		'Open arcs frame the star. Moving tips, teeth and jaws distinguish the work in progress.',
	Field: 'A point of light follows a fine track around the star.',
	Register: 'Broad arcs open, close and turn around a fixed star.',
};

export function InstrumentStudy(family: InstrumentFamily) {
	return <InstrumentComparison families={[family]} />;
}

export function InstrumentComparison({
	families,
}: {
	families: InstrumentFamily[];
}) {
	const [selected, setSelected] = useState<string>();
	const [open, setOpen] = useState<RingAction>();
	const [gray, setGray] = useState(false);
	const [paused, setPaused] = useState(false);
	const [size, setSize] = useState(48);
	const [progress, setProgress] = useState(42);
	const [context, setContext] = useState(false);
	const family =
		families.length === 1
			? families[0]
			: families.find((item) => item.name === selected);
	const shown = family ? [family] : families;
	function sample({ Ring, name }: InstrumentFamily, kind: RingAction) {
		return (
			<span className="study-port" key={name}>
				<span className="study-star" data-kind={kind}>
					<Ring
						kind={kind}
						paused={paused}
						progress={progress / 100}
					/>
				</span>
			</span>
		);
	}
	return (
		<div
			className="helm-instrument-study"
			style={{ '--study-size': size + 'px' } as CSSProperties}
		>
			<div className="study-body">
				<header>
					<div className="study-band">
						<span />
						Helm · Astrometrics
					</div>
					<h1>{family?.name ?? 'Action instruments'}</h1>
					{families.length > 1 && (
						<nav aria-label="Instrument families">
							{[
								'Compare',
								...families.map((item) => item.name),
							].map((name) => (
								<button
									type="button"
									key={name}
									aria-pressed={
										(selected ?? 'Compare') === name
									}
									onClick={() =>
										setSelected(
											name === 'Compare'
												? undefined
												: name
										)
									}
								>
									{name}
								</button>
							))}
						</nav>
					)}
				</header>
				<div className="study-controls">
					<div className="study-switches">
						<button
							type="button"
							aria-pressed={paused}
							onClick={() => setPaused(!paused)}
						>
							{paused ? 'Resume' : 'Pause'}
						</button>
						<button
							type="button"
							aria-pressed={gray}
							onClick={() => setGray(!gray)}
						>
							{gray ? 'Restore color' : 'Grayscale'}
						</button>
						<button
							type="button"
							aria-pressed={context}
							onClick={() => setContext(!context)}
						>
							Starfield
						</button>
					</div>
					<label>
						Size{' '}
						<input
							type="range"
							min="34"
							max="88"
							value={size}
							onChange={(event) =>
								setSize(Number(event.target.value))
							}
						/>
						<output>{size} px</output>
					</label>
					<label>
						Sweep / lock{' '}
						<input
							type="range"
							min="0"
							max="100"
							value={progress}
							onChange={(event) =>
								setProgress(Number(event.target.value))
							}
						/>
						<output>{progress}%</output>
					</label>
				</div>
				<p className="study-note">
					{family
						? principles[family.name]
						: 'Select an action to compare the three designs. Choose a family above to see its full set.'}
				</p>
				<div
					className="study-marks"
					data-gray={gray}
					data-field={context}
				>
					{family ? (
						<div className="study-grid">
							{kinds.map((kind) => (
								<article key={kind}>
									{sample(family, kind)}
									<div>
										<h2 style={{ color: ringColors[kind] }}>
											{actions[kind]}
										</h2>
										<p>{family.reasons[kind]}</p>
									</div>
								</article>
							))}
						</div>
					) : (
						<>
							<div className="study-columns study-key">
								<span>Action</span>
								{families.map((item) => (
									<span key={item.name}>{item.name}</span>
								))}
							</div>
							{kinds.map((kind) => (
								<div key={kind} className="study-row">
									<button
										type="button"
										className="study-columns"
										onClick={() =>
											setOpen(
												open === kind ? undefined : kind
											)
										}
										aria-expanded={open === kind}
									>
										<span
											className="study-label"
											style={{ color: ringColors[kind] }}
										>
											<span aria-hidden>
												{open === kind ? '−' : '+'}
											</span>
											{actions[kind]}
										</span>
										{families.map((item) =>
											sample(item, kind)
										)}
									</button>
									{open === kind && (
										<div className="study-columns study-reasons">
											<p>{purpose[kind]}</p>
											{families.map((item) => (
												<p key={item.name}>
													<b>{item.name}</b>
													{item.reasons[kind]}
												</p>
											))}
										</div>
									)}
								</div>
							))}
						</>
					)}
				</div>
				<footer>
					<span>
						Only sweep and phase lock track the percentage. Other
						movement indicates active work.
					</span>
					<details>
						<summary>Action research</summary>
						<div className="study-research">
							{shown.map((item) => (
								<div key={item.name}>
									<h2>{item.name}</h2>
									<ul>
										{item.sources.map(({ url, label }) => (
											<li key={url + label}>
												<a
													href={url}
													target="_blank"
													rel="noreferrer"
												>
													{label}
												</a>
											</li>
										))}
									</ul>
								</div>
							))}
						</div>
					</details>
				</footer>
			</div>
		</div>
	);
}
