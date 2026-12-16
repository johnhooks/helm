import type { LcarsTone } from '../../tones';

export interface CapacitySegment {
	label: string;
	value: number;
	tone?: LcarsTone;
}

export interface CapacityBarProps {
	label: string;
	max: number;
	unit?: string;
	segments: readonly CapacitySegment[];
	tone?: LcarsTone;
	className?: string;
}

/**
 * A fixed capacity shared by several allocations. Empty track is unallocated.
 */
export function CapacityBar({
	label,
	max,
	unit,
	segments,
	tone = 'neutral',
	className = '',
}: CapacityBarProps) {
	if (!Number.isFinite(max) || max <= 0) {
		return null;
	}
	const allocated = segments.filter(
		({ value }) => Number.isFinite(value) && value > 0
	);
	const total = allocated.reduce((sum, segment) => sum + segment.value, 0);
	const format = (amount: number) =>
		unit ? `${amount} ${unit}` : String(amount);
	const breakdown = allocated.map(
		(segment) => `${segment.label} ${format(segment.value)}`
	);
	return (
		<div
			className={`helm-capacity-bar helm-tone--${tone} ${className}`}
			role="meter"
			aria-label={label}
			aria-valuemin={0}
			aria-valuemax={max}
			aria-valuenow={Math.min(total, max)}
			aria-valuetext={[
				`${format(total)} / ${format(max)}`,
				...breakdown,
			].join(', ')}
		>
			{allocated.map((segment) => (
				<span
					key={segment.label}
					className={`helm-capacity-bar__segment helm-tone--${
						segment.tone ?? tone
					}`}
					style={{
						width:
							(segment.value / Math.max(total, max)) * 100 + '%',
					}}
				/>
			))}
		</div>
	);
}
