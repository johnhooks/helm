import type { CSSProperties, ReactNode } from 'react';
import type { LcarsTone } from '../../tones';

export interface ReadoutProps {
	/**
	 * Readout label
	 */
	label: string;
	/**
	 * Primary value to display
	 */
	value: ReactNode;
	/**
	 * Numeric baseline. The arrow is omitted when the rounded values match.
	 */
	previousValue?: number;
	/**
	 * Ruled readouts use a tone-colored edge and inline units.
	 */
	variant?: 'default' | 'ruled';
	/**
	 * Optional max value (displayed smaller and muted)
	 */
	max?: ReactNode;
	/**
	 * Unit label
	 */
	unit?: string;
	/**
	 * Color tone
	 */
	tone?: LcarsTone;
	/**
	 * Size variant
	 */
	size?: 'sm' | 'md' | 'lg';
	/**
	 * Maximum decimal places when value is a number. Trailing zeros are trimmed.
	 */
	precision?: number;
	/**
	 * Text alignment
	 */
	align?: 'left' | 'center' | 'right';
	/**
	 * Additional CSS class names
	 */
	className?: string;
	/**
	 * Inline styles
	 */
	style?: CSSProperties;
	/**
	 * Test ID for testing
	 */
	'data-testid'?: string;
}

export function Readout({
	label,
	value,
	previousValue,
	variant = 'default',
	max,
	unit,
	tone = 'neutral',
	size = 'md',
	align = 'left',
	precision = 2,
	className = '',
	style,
	'data-testid': testId,
}: ReadoutProps) {
	const displayValue = formatValue(value, precision);
	const previous = formatValue(previousValue, precision);
	const comparison =
		typeof previous === 'number' &&
		typeof displayValue === 'number' &&
		Number.isFinite(previous) &&
		Number.isFinite(displayValue) &&
		previous !== displayValue;
	const ruled = variant === 'ruled';
	const displayMax = formatValue(max, precision);
	const classNames = [
		'helm-readout',
		ruled && 'helm-readout--ruled',
		`helm-readout--${size}`,
		`helm-readout--${align}`,
		`helm-tone--${tone}`,
		className,
	]
		.filter(Boolean)
		.join(' ');

	return (
		<dl className={classNames} style={style} data-testid={testId}>
			<dt className="helm-readout__label-row">
				<span className="helm-readout__label">{label}</span>
				{!ruled && unit && (
					<span className="helm-readout__unit">{unit}</span>
				)}
			</dt>
			<dd className="helm-readout__value-row">
				{comparison && (
					<span
						className={`helm-readout__previous helm-readout__previous--${
							previous < displayValue ? 'up' : 'down'
						}`}
					>
						{previous} {previous < displayValue ? '↗' : '↘'}{' '}
					</span>
				)}
				<span className="helm-readout__value">{displayValue}</span>
				{max !== undefined && (
					<span className="helm-readout__max">/{displayMax}</span>
				)}
				{ruled && unit && (
					<span className="helm-readout__unit"> {unit}</span>
				)}
			</dd>
		</dl>
	);
}

function formatValue(value: ReactNode, precision: number): ReactNode {
	if (typeof value !== 'number' || !Number.isFinite(value)) {
		return value;
	}
	return Number(value.toFixed(precision));
}
