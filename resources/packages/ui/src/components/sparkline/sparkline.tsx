import type { LcarsTone } from '../../tones';

export interface SparklineProps {
	values: number[];
	/**
	 * Use the same vertical scale when comparing multiple records.
	 */
	maximum: number;
	tone?: LcarsTone;
	/**
	 * Highlight one observation, or the most recent by default.
	 */
	index?: number;
	label: string;
}

export function Sparkline({
	values,
	maximum,
	tone = 'lilac',
	index = values.length - 1,
	label,
}: SparklineProps) {
	if (!values.length || !(maximum > 0) || !values.every(Number.isFinite)) {
		return null;
	}
	const points = values.map((value, i) => ({
		x: values.length === 1 ? 50 : (100 * i) / (values.length - 1),
		y: 30 - 28 * Math.max(0, Math.min(1, value / maximum)),
	}));
	const selected = points[index];
	return (
		<svg
			role="img"
			aria-label={label}
			className={`helm-tone--${tone}`}
			width="100%"
			height="100%"
			fill="none"
			style={{ color: 'var(--helm-tone)', overflow: 'visible' }}
		>
			<svg
				viewBox="0 0 100 32"
				preserveAspectRatio="none"
				width="100%"
				height="100%"
			>
				<path
					d="M0 30H100"
					stroke="currentColor"
					opacity=".24"
					vectorEffect="non-scaling-stroke"
				/>
				<polyline
					points={points.map(({ x, y }) => x + ',' + y).join(' ')}
					vectorEffect="non-scaling-stroke"
					stroke="currentColor"
					strokeWidth="1.8"
					strokeLinejoin="round"
				/>
			</svg>
			{selected && (
				<circle
					cx={selected.x + '%'}
					cy={(selected.y / 32) * 100 + '%'}
					r="3"
					fill="currentColor"
				/>
			)}
		</svg>
	);
}
