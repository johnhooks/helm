import { useState } from 'react';
import {
	ActionRing,
	CapacityBar,
	PlanetGlyph,
	StarGlyph,
	SystemGauge,
	Button,
	RouteStepIndicator,
	SegmentedControl,
	Sparkline,
	TitleBar,
} from '@helm/ui';
import {
	history,
	retries,
	running,
	failure,
	percent,
	type Entry,
} from './records';
import { MapPreview } from './map-preview';
import './timeline.css';

type Layout = 'log' | 'attempts' | 'ledger';
const layouts = [
	{ value: 'log', label: 'Flight log' },
	{ value: 'attempts', label: 'Attempts' },
	{ value: 'ledger', label: 'Ledger' },
];

function Reading({ pair }: { pair: [string, string] }) {
	return (
		<span className="tl-reading">
			<strong>{pair[0]}</strong>
			<small>{pair[1]}</small>
		</span>
	);
}

function Instrument({ entry }: { entry: Entry }) {
	const live = entry.state === 'running';
	return (
		<span className="tl-dial">
			<ActionRing
				kind={entry.kind}
				paused={!live}
				progress={live ? 0.6 : 1}
			/>
			{entry.kind === 'scan' && <span className="tl-core" />}
		</span>
	);
}

function Trace({ checks, index }: { checks: number[]; index?: number }) {
	return (
		<Sparkline
			values={checks}
			maximum={20}
			index={index}
			label={`Discovery chance per check. Last ${percent(
				checks[checks.length - 1]
			)}, peak ${percent(Math.max(...checks))}.`}
		/>
	);
}

function Inspection({ checks }: { checks: number[] }) {
	const [index, setIndex] = useState(checks.length - 1);
	const peak = Math.max(...checks);
	return (
		<div className="tl-inspect">
			<div>
				<span>
					Check {index + 1} · <b>{percent(checks[index])}</b>
				</span>
				<span>
					Peak {percent(peak)} · #{checks.indexOf(peak) + 1}
				</span>
			</div>
			<div className="tl-plot">
				<Trace checks={checks} index={index} />
				<input
					type="range"
					aria-label="Inspect completed checks"
					aria-valuetext={`Check ${index + 1}, ${percent(
						checks[index]
					)}`}
					min={1}
					max={checks.length}
					value={index + 1}
					onChange={(event) =>
						setIndex(Number(event.target.value) - 1)
					}
				/>
			</div>
			<small>Discovery chance per completed check</small>
		</div>
	);
}

function RouteMark() {
	return (
		<span className="tl-path" aria-hidden="true">
			<StarGlyph spectralClass="K" size="xs" />
			<span />
			<StarGlyph spectralClass="G" size="xs" />
		</span>
	);
}

function Finds({ labels = false }: { labels?: boolean }) {
	return (
		<span className="tl-finds">
			<span>
				<PlanetGlyph type="desert" size={labels ? 'md' : 'xs'} />
				{labels && 'B I'}
			</span>
			<span>
				<PlanetGlyph type="terrestrial" size={labels ? 'lg' : 'sm'} />
				{labels && 'B II'}
			</span>
			<span>
				<PlanetGlyph type="frozen" size={labels ? 'sm' : 'xxs'} />
				{labels && 'B II a'}
			</span>
		</span>
	);
}

function Details({ entry }: { entry: Entry }) {
	return (
		<div className="tl-detail">
			{entry.checks && <Inspection checks={entry.checks} />}
			{entry.kind === 'survey' && <Finds labels />}
			{entry.kind === 'salvage' && (
				<div className="tl-part">
					<SystemGauge
						mount="sensor"
						tone="teal"
						level={72}
						label="Sensor condition"
					/>
					<span>ACU Mk I</span>
				</div>
			)}
			{entry.kind === 'mine' && (
				<CapacityBar
					label="Iron deposit recovered"
					max={16}
					unit="m³"
					segments={[{ label: 'In hold', value: 12, tone: 'gold' }]}
				/>
			)}
			{entry.kind === 'resources' && (
				<CapacityBar
					label="Known deposits"
					max={23}
					unit="m³"
					segments={[
						{ label: 'Iron', value: 16, tone: 'gold' },
						{ label: 'Nickel', value: 7, tone: 'blue' },
					]}
				/>
			)}
			{entry.kind === 'jump' && (
				<div className="tl-route">
					<div>
						<span>Alpha Centauri</span>
						<span>Sol</span>
					</div>
					<RouteStepIndicator
						label="Arrival route"
						state="completed"
						size="sm"
						nodes={[
							{
								id: 1,
								label: 'Alpha Centauri',
								state: 'complete',
							},
							{
								id: 2,
								kind: 'waypoint',
								label: 'Waypoint',
								state: 'complete',
							},
							{
								id: 3,
								label: 'Sol',
								state: 'complete',
								current: true,
							},
						]}
						legs={[
							{
								state: 'complete',
								distanceLy: 2.17,
								details: ['15h', '16.9 MJ', '4 core life used'],
							},
							{
								state: 'complete',
								distanceLy: 2.2,
								details: ['15h', '17.1 MJ', '4 core life used'],
							},
						]}
					/>
					<div>
						<span>16.9 MJ · 4 core</span>
						<span>17.1 MJ · 4 core</span>
					</div>
				</div>
			)}
			<div className="tl-explanation">
				<dl>
					{entry.facts.map(([label, value]) => (
						<div key={label}>
							<dt>{label}</dt>
							<dd>{value}</dd>
						</div>
					))}
				</dl>
				<p>{entry.note}</p>
			</div>
		</div>
	);
}

function Chevron() {
	return (
		<svg viewBox="0 0 16 16" className="tl-chevron" aria-hidden="true">
			<path
				d="M3 6l5 5 5-5"
				fill="none"
				stroke="currentColor"
				strokeWidth="1.6"
			/>
		</svg>
	);
}

function Cost({ entry }: { entry: Entry }) {
	return (
		<span className="tl-cost">
			<span>
				<svg aria-hidden="true" viewBox="0 0 16 16">
					<circle cx="8" cy="8" r="6.4" />
					<path d="M8 4v4l3 1.5" />
				</svg>
				<span className="helm-sr-only">Duration </span>
				{entry.duration}
			</span>
			<span>
				<svg aria-hidden="true" viewBox="0 0 16 16">
					<path d="M9 1L3 9h4l-1 6 7-9H9Z" />
				</svg>
				<span className="helm-sr-only">Power spent </span>
				{entry.spent}
			</span>
		</span>
	);
}

function RecordRow({
	entry,
	expanded,
	toggle,
}: {
	entry: Entry;
	expanded: boolean;
	toggle: () => void;
}) {
	return (
		<article
			className={`tl-record helm-tone--${entry.tone}`}
			data-state={entry.state}
		>
			<button
				type="button"
				className="tl-row"
				aria-expanded={expanded}
				onClick={toggle}
			>
				<span className="tl-time">{entry.time}</span>
				<Instrument entry={entry} />
				<span className="tl-title">
					<small>
						{entry.action}
						{entry.attempt &&
							' · ' + String(entry.attempt).padStart(2, '0')}
					</small>
					<strong>{entry.target}</strong>
				</span>
				<span className="tl-result">
					{entry.outcome}
					{entry.state === 'running' && (
						<span className="tl-low">Low power · 1.9 MJ left</span>
					)}
				</span>
				<Cost entry={entry} />
				<span className="tl-trace">
					{entry.kind === 'jump' && <RouteMark />}
					{entry.kind === 'survey' && <Finds />}
					{entry.checks && <Trace checks={entry.checks} />}
				</span>
				<Reading pair={entry.primary} />
				<Reading pair={entry.secondary} />
				<Chevron />
			</button>
			{expanded && <Details entry={entry} />}
		</article>
	);
}

function Attempts({
	current,
	expanded,
	toggle,
}: {
	current: Entry;
	expanded?: string;
	toggle: (key: string) => void;
}) {
	const attempts = [...retries].reverse().concat(current);
	const selected = attempts.find((entry) => entry.time === expanded);
	return (
		<section
			className="tl-attempts helm-tone--lilac"
			data-state={current.state}
			aria-label="Route scan attempts"
		>
			<header>
				<Instrument entry={current} />
				<div>
					<small>Route scan · 11.9 ly</small>
					<strong>Sol → Tau Ceti</strong>
				</div>
				<span>
					{current.state === 'running'
						? 'Low power · 1.9 MJ left'
						: 'Out of power'}
				</span>
			</header>
			<div className="tl-comparison">
				{attempts.map((entry) => (
					<button
						key={entry.time}
						type="button"
						aria-expanded={entry === selected}
						onClick={() => toggle(entry.time)}
					>
						<span className="tl-attempt-heading">
							<small>Attempt 0{entry.attempt}</small>
							{entry.time}
						</span>
						<strong>
							{entry.primary[0]} <span>{entry.primary[1]}</span>
						</strong>
						<span className="tl-peak">
							{entry.checks &&
								'Peak ' + percent(Math.max(...entry.checks))}
						</span>
						<span className="tl-attempt-trace">
							{entry.checks && <Trace checks={entry.checks} />}
						</span>
						<span className="tl-attempt-status">
							{entry.outcome}
						</span>
						<Cost entry={entry} />
						<span className="tl-saved">
							{entry.secondary[1]} · {entry.secondary[0]}
							<Chevron />
						</span>
					</button>
				))}
			</div>
			{selected && <Details key={selected.time} entry={selected} />}
		</section>
	);
}

export function TimelineStudy({
	layout = 'log',
	startOnMap = false,
}: {
	layout?: Layout;
	startOnMap?: boolean;
}) {
	const [view, setView] = useState(layout);
	const [map, setMap] = useState(startOnMap);
	const [stopped, setStopped] = useState(false);
	const [expanded, setExpanded] = useState<string>();
	const current = stopped ? failure : running;
	const toggle = (key: string) =>
		setExpanded(expanded === key ? undefined : key);
	function row(entry: Entry) {
		return (
			<RecordRow
				key={entry.time}
				entry={entry}
				expanded={expanded === entry.time}
				toggle={() => toggle(entry.time)}
			/>
		);
	}
	return (
		<div className="timeline-study">
			{map ? (
				<MapPreview
					entry={current}
					onChange={() => setStopped(!stopped)}
					onOpen={() => {
						setExpanded(current.time);
						setMap(false);
					}}
				/>
			) : (
				<div className="tl-sheet" data-layout={view}>
					<TitleBar
						variant="page"
						title="Timeline"
						subtitle="Aurora · Simulated history"
					>
						<SegmentedControl
							size="sm"
							tone="gold"
							aria-label="Timeline layout"
							value={view}
							options={layouts}
							onChange={(value) => setView(value as Layout)}
						/>
						<Button
							size="sm"
							variant="ghost"
							onClick={() => setMap(true)}
						>
							Star map ↗
						</Button>
					</TitleBar>
					<h2>
						Today <span>{stopped ? '16:55' : '16:53'} UTC</span>
					</h2>
					{view === 'ledger' && (
						<div className="tl-columns" aria-hidden="true">
							<span>Time</span>
							<span />
							<span>Action / target</span>
							<span>Outcome</span>
							<span>Duration</span>
							<span>Power</span>
							<span>Result</span>
							<span>Detail</span>
						</div>
					)}
					{view === 'attempts' ? (
						<Attempts
							current={current}
							expanded={expanded}
							toggle={toggle}
						/>
					) : (
						[current, ...retries].map(row)
					)}
					{row(history[0])}
					<h2>Two days ago</h2>
					{history.slice(1).map(row)}
				</div>
			)}
		</div>
	);
}
