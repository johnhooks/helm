import { useId, useState, type ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { LcarsTone } from '../../tones';
import { Readout, type ReadoutProps } from '../readout/readout';
import { ActionRing, type RingAction } from '../action-ring/action-ring';

interface InstrumentProps {
	kind: RingAction;
	active?: boolean;
	/**
	 * Keep the current reading still while waiting for the server.
	 */
	paused?: boolean;
	/**
	 * Fraction of the current check or leg, from 0 to 1.
	 */
	progress?: number;
	/**
	 * Independent fraction of a scan sweep, from 0 to 1.
	 */
	sweep?: number;
	warning?: boolean;
}

function Instrument({
	kind,
	active,
	paused,
	progress,
	sweep,
	warning,
}: InstrumentProps) {
	const showSweep =
		active &&
		kind === 'scan' &&
		sweep !== undefined &&
		Number.isFinite(sweep);
	return (
		<span className="helm-flight-dial" data-warning={warning || undefined}>
			<ActionRing
				kind={kind}
				progress={progress ?? (active ? 0 : 1)}
				paused={!active || paused}
			/>
			{kind === 'scan' && <span className="helm-flight-dial__star" />}
			{showSweep && <Sweep fraction={Math.min(1, Math.max(0, sweep))} />}
		</span>
	);
}

function Sweep({ fraction }: { fraction: number }) {
	return (
		<>
			<svg
				className="helm-flight-dial__sweep"
				viewBox="-24 -24 48 48"
				aria-hidden="true"
			>
				<circle r="22.5" opacity="0.2" />
				<circle
					r="22.5"
					transform="rotate(-90)"
					pathLength="100"
					strokeDasharray={`${fraction * 100} 100`}
				/>
			</svg>
			<span className="helm-flight-dial__caption">
				{sprintf(
					/* translators: %d: Percent of the current scan sweep. */
					__('Sweep %d%%', 'helm'),
					Math.floor(fraction * 100)
				)}
			</span>
		</>
	);
}

export interface FlightSummaryProps extends InstrumentProps {
	tone: LcarsTone;
	title: string;
	stamp: string;
	detail?: string;
}

/**
 * Compact link content. The host owns navigation, announcements and dismissal.
 */
export function FlightSummary({
	tone,
	title,
	stamp,
	detail,
	...instrument
}: FlightSummaryProps) {
	return (
		<span
			className={`helm-flight-summary helm-tone--${tone}`}
			data-warning={instrument.warning || undefined}
		>
			<Instrument {...instrument} />
			<span className="helm-flight-summary__text">
				<small>{stamp}</small>
				<strong>{title}</strong>
				{detail && <span>{detail}</span>}
			</span>
		</span>
	);
}

export type FlightReading = Pick<
	ReadoutProps,
	'label' | 'value' | 'tone' | 'unit' | 'precision' | 'max'
>;

export interface FlightReadingsProps {
	children?: ReactNode;
	readings: FlightReading[];
	tone?: LcarsTone;
	size?: ReadoutProps['size'];
}

export function FlightReadings({
	children,
	readings,
	tone = 'ice',
	size = 'sm',
}: FlightReadingsProps) {
	if (!readings.length && !children) {
		return null;
	}
	return (
		<div className="helm-flight-readings">
			{children}
			{readings.map((reading, index) => (
				<Readout
					key={reading.label}
					{...reading}
					size={size}
					tone={reading.tone ?? (index === 0 ? tone : 'ice')}
				/>
			))}
		</div>
	);
}

export interface FlightEntryProps extends InstrumentProps {
	tone: LcarsTone;
	action: string;
	target: string;
	outcome: ReactNode;
	time: string;
	duration?: string;
	power?: string;
	readings?: FlightReading[];
	readingInstrument?: ReactNode;
	/**
	 * Optional non-interactive illustration beside the readings.
	 */
	visual?: ReactNode;
	timing?: ReactNode;
	controls?: ReactNode;
	alert?: ReactNode;
	detailsLabel?: string;
	/**
	 * Details mount only while the entry is expanded.
	 */
	children?: ReactNode;
}

function Cost({
	duration,
	power,
}: Pick<FlightEntryProps, 'duration' | 'power'>) {
	if (!duration && !power) {
		return null;
	}
	return (
		<div className="helm-flight-cost">
			{duration && (
				<span>
					<svg aria-hidden="true" viewBox="0 0 16 16">
						<circle cx="8" cy="8" r="6.4" />
						<path d="M8 4v4l3 1.5" />
					</svg>
					<span className="helm-sr-only">
						{__('Duration', 'helm')}{' '}
					</span>
					{duration}
				</span>
			)}
			{power && (
				<span className="helm-flight-cost__power">
					<svg aria-hidden="true" viewBox="0 0 16 16">
						<path d="M9 1L3 9h4l-1 6 7-9H9Z" />
					</svg>
					<span className="helm-sr-only">
						{__('Power spent', 'helm')}{' '}
					</span>
					{power}
				</span>
			)}
		</div>
	);
}

export function FlightEntry({
	tone,
	action,
	target,
	outcome,
	time,
	duration,
	power,
	readings = [],
	readingInstrument,
	visual,
	timing,
	controls,
	alert,
	children,
	detailsLabel = __('Details', 'helm'),
	...instrument
}: FlightEntryProps) {
	const [open, setOpen] = useState(false);
	const id = useId();
	const expandable = !!children;
	return (
		<article
			className={`helm-flight-entry helm-tone--${tone}`}
			data-active={instrument.active || undefined}
			data-warning={instrument.warning || undefined}
		>
			<div className="helm-flight-entry__row">
				<div className="helm-flight-entry__instrument">
					<span className="helm-flight-entry__time">{time}</span>
					<Instrument {...instrument} />
				</div>
				<div className="helm-flight-entry__title">
					<small>{action}</small>
					<strong>{target}</strong>
				</div>
				<div className="helm-flight-entry__result">
					{outcome}
					<Cost duration={duration} power={power} />
				</div>
				{visual && (
					<div className="helm-flight-entry__visual">{visual}</div>
				)}
				{timing && (
					<div className="helm-flight-entry__timing">{timing}</div>
				)}
				<FlightReadings
					readings={readings}
					tone={tone}
					size={instrument.active ? 'md' : 'sm'}
				>
					{readingInstrument}
				</FlightReadings>
				{expandable && (
					<button
						type="button"
						className="helm-flight-entry__toggle"
						aria-label={[detailsLabel, action, target, time]
							.filter(Boolean)
							.join(', ')}
						aria-expanded={open}
						aria-controls={id}
						onClick={() => setOpen(!open)}
					>
						<svg
							viewBox="0 0 16 16"
							aria-hidden="true"
							width="16"
							height="16"
						>
							<path
								d="M3 6l5 5 5-5"
								fill="none"
								stroke="currentColor"
								strokeWidth="1.6"
							/>
						</svg>
					</button>
				)}
			</div>
			{alert && <div className="helm-flight-entry__alert">{alert}</div>}
			{controls && (
				<div className="helm-flight-entry__controls">{controls}</div>
			)}
			{expandable && (
				<div
					id={id}
					className="helm-flight-entry__details"
					hidden={!open}
				>
					{open && children}
				</div>
			)}
		</article>
	);
}
