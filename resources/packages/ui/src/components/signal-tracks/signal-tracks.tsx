import { formatTime } from '../countdown';
import { Readout } from '../readout';
import type { LcarsTone } from '../../tones';

interface Channel {
	label: string;
	tone: LcarsTone;
}

interface Rate extends Channel {
	rate?: number;
}

// The scale covers all current loadouts. The hairline marks 1×.
export function SignalRates({
	label,
	channels,
	active = false,
}: {
	label: string;
	channels: Rate[];
	active?: boolean;
}) {
	const scale = Math.max(
		5,
		...channels.map(({ rate }) => Math.ceil(rate ?? 0))
	);
	return (
		<div
			className="helm-signal-rates"
			role="group"
			aria-label={label}
			data-active={active || undefined}
		>
			{channels.map(({ label: name, tone, rate }) => (
				<div
					key={name}
					className={`helm-signal-track helm-tone--${tone}`}
				>
					<Readout
						label={name}
						value={rate ?? '—'}
						tone={tone}
						unit="×"
						size="sm"
					/>
					<span
						className="helm-signal-track__rail"
						aria-hidden="true"
					>
						{rate !== undefined && (
							<span
								className="helm-signal-track__level"
								style={{ width: `${(100 * rate) / scale}%` }}
							/>
						)}
						<span
							className="helm-signal-track__reference"
							style={{ left: `${100 / scale}%` }}
						/>
					</span>
				</div>
			))}
		</div>
	);
}

interface Track extends Channel {
	events: { key: string; seconds: number; title: string }[];
}

// Events have a text equivalent in the accompanying list.
export function EventTracks({
	label,
	duration,
	tracks,
}: {
	label: string;
	duration: number;
	tracks: Track[];
}) {
	if (!(duration > 0)) {
		return null;
	}
	return (
		<figure className="helm-event-tracks" aria-label={label}>
			{tracks.map(({ label: name, tone, events }) => (
				<div
					key={name}
					className={`helm-signal-track helm-tone--${tone}`}
				>
					<span>{name}</span>
					<div className="helm-event-tracks__rail" aria-hidden="true">
						{events.map(({ key, seconds, title }) => (
							<span
								key={key}
								className="helm-event-tracks__mark"
								title={`${title} · ${formatTime(seconds)}`}
								style={{
									left: `${(100 * seconds) / duration}%`,
								}}
							/>
						))}
					</div>
				</div>
			))}
			<div className="helm-event-tracks__axis" aria-hidden="true">
				<span>0</span>
				<span>{formatTime(duration / 2)}</span>
				<span>{formatTime(duration)}</span>
			</div>
		</figure>
	);
}
