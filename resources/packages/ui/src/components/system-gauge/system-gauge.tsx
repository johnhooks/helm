import type { LcarsTone } from '../../tones';
import { ArcIndicator } from '../arc-indicator';
import { SystemGlyph, type SystemMount } from './system-glyph';

export function SystemGauge({
	mount,
	label,
	tone,
	level,
}: {
	mount: SystemMount;
	label: string;
	tone: LcarsTone;
	level?: number;
}) {
	const percent =
		typeof level === 'number' && Number.isFinite(level)
			? Math.round(Math.min(100, Math.max(0, level)))
			: undefined;
	return (
		<span
			className={`helm-system-gauge helm-tone--${tone}`}
			role={percent === undefined ? 'img' : 'meter'}
			aria-label={percent === undefined ? label + ' unavailable' : label}
			aria-valuenow={percent}
			aria-valuemin={percent === undefined ? undefined : 0}
			aria-valuemax={percent === undefined ? undefined : 100}
		>
			{percent !== undefined && (
				<ArcIndicator level={percent} size="2xl" tone={tone} />
			)}
			<SystemGlyph mount={mount} />
			<span className="helm-system-gauge__reading">
				{percent === undefined ? '—' : percent + '%'}
			</span>
		</span>
	);
}
