import { useEffect, useState } from 'react';
import { MatrixIndicator } from '../matrix-indicator/matrix-indicator';
import { Button } from '../button/button';
import type { ReactNode } from 'react';
import type { LcarsTone } from '../../tones';

export function GameShell({
	controls,
	notification,
	notice,
	children,
}: {
	controls?: ReactNode;
	notification?: ReactNode;
	notice?: ReactNode;
	children: ReactNode;
}) {
	return (
		<div className="helm-game">
			<main>{children}</main>
			<div className="helm-game__notifications">{notification}</div>
			{controls && (
				<footer className="helm-game__foot">
					{controls}
					{notice && (
						<div className="helm-game__notice">{notice}</div>
					)}
				</footer>
			)}
		</div>
	);
}

export function ActivitySummary({
	tone = 'gold',
	stamp,
	title,
	detail,
	children,
}: {
	tone?: LcarsTone;
	stamp: ReactNode;
	title: string;
	detail?: string;
	children?: ReactNode;
}) {
	return (
		<span
			className={`helm-activity helm-tone--${tone}`}
			data-compact={!detail || undefined}
		>
			<span className="helm-activity__copy">
				<small>{stamp}</small>
				<strong>{title}</strong>
				{detail && <span>{detail}</span>}
			</span>
			{children}
		</span>
	);
}

type InstrumentLink = (content: ReactNode) => ReactNode;

export function ShipInstrument({
	power,
	maximum,
	systems,
	loadout,
}: {
	power: number;
	maximum: number;
	systems: InstrumentLink;
	loadout: InstrumentLink;
}) {
	const level = maximum > 0 ? (100 * power) / maximum : 0;
	return (
		<nav className="helm-ship-instrument" aria-label="Ship">
			{systems(
				<>
					<MatrixIndicator
						rows={4}
						cols={3}
						level={level}
						tone={level < 20 ? 'coral' : 'gold'}
					/>
					<span>
						<small>Systems</small>
						<strong>{+power.toFixed(1)} MJ</strong>
					</span>
				</>
			)}
			{loadout(
				<>
					<svg
						aria-hidden="true"
						width="36"
						height="24"
						viewBox="0 0 36 24"
						fill="none"
						stroke="currentColor"
						strokeWidth="1.6"
					>
						<path d="M2 8h4l2 2h9V8h6l2-2h5l4 4v4l-4 4h-5l-2-2h-6v-2H8l-2 2H2z" />
						<ellipse cx="11" cy="12" rx="3" ry="10" />
						<path d="M2 12h4m11-2v4m4-6v8m6-10v12" />
					</svg>
					<span>
						<small>Loadout</small>
						<strong>Meridian</strong>
					</span>
				</>
			)}
		</nav>
	);
}

export function ActivityNotice({
	children,
	onDismiss,
}: {
	children: ReactNode;
	onDismiss: () => void;
}) {
	const [hover, setHover] = useState(false);
	const [focus, setFocus] = useState(false);
	useEffect(() => {
		if (hover || focus) {
			return;
		}
		const timer = setTimeout(onDismiss, 10000);
		return () => clearTimeout(timer);
	}, [hover, focus, onDismiss]);
	return (
		<div
			className="helm-activity-notice"
			onMouseEnter={() => setHover(true)}
			onMouseLeave={() => setHover(false)}
			onFocus={() => setFocus(true)}
			onBlur={() => setFocus(false)}
		>
			<div role="status">{children}</div>
			<Button
				variant="ghost"
				size="sm"
				aria-label="Dismiss notification"
				onClick={onDismiss}
			>
				×
			</Button>
		</div>
	);
}
