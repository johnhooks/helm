import { useEffect, useRef, useState } from 'react';
import type { PointerEvent } from 'react';
import { __ } from '@wordpress/i18n';
import type { LcarsTone } from '../../tones';
import './forecast-chart.css';

function formatHours(hours: number): string {
	const minutes = Math.round(hours * 60);
	return `${Math.floor(minutes / 60)}h${
		minutes % 60 ? ` ${minutes % 60}m` : ''
	}`;
}

export interface ForecastSeries {
	key: string;
	label: string;
	unit: string;
	tone: LcarsTone;
	axis?: 'left' | 'right';
	maximum?: number;
	dashed?: boolean;
	formatValue?: (value: number) => string;
}
export interface ForecastChartProps {
	points: Array<{ hours: number; [key: string]: number }>;
	series: [ForecastSeries, ForecastSeries, ...ForecastSeries[]];
	label: string;
	formatTime?: (hours: number) => string;
}
export function ForecastChart({
	points,
	series,
	label,
	formatTime = formatHours,
}: ForecastChartProps) {
	const container = useRef<HTMLDivElement>(null);
	const [width, setWidth] = useState(320);
	const [selectedIndex, setSelectedIndex] = useState<number | null>(null);
	const selected = points[
		Math.min(selectedIndex ?? points.length - 1, points.length - 1)
	] ?? { hours: 0 };
	const horizon = Math.max(1 / 60, points[points.length - 1]?.hours ?? 1);
	useEffect(() => {
		if (!container.current) {
			return;
		}
		const observer = new ResizeObserver(([entry]) =>
			setWidth(Math.max(160, entry.contentRect.width))
		);
		observer.observe(container.current);
		return () => observer.disconnect();
	}, []);
	const left = 34;
	const right = width - 40;
	const top = 30;
	const bottom = 195;
	const x = (hours: number) => left + (hours / horizon) * (right - left);
	const axisFor = (item: ForecastSeries) =>
		item.axis ?? (item === series[0] ? 'left' : 'right');
	const axisSeries = (axis: 'left' | 'right') =>
		series.filter((item) => axisFor(item) === axis);
	const axisMaximum = (axis: 'left' | 'right') =>
		Math.max(
			...axisSeries(axis).map(
				(item) =>
					item.maximum ??
					Math.ceil(
						Math.max(1, ...points.map((point) => point[item.key])) /
							10
					) * 10
			)
		);
	const axisUnit = (axis: 'left' | 'right') =>
		[...new Set(axisSeries(axis).map((item) => item.unit))].join(' · ');
	const y = (value: number, key: string) => {
		const item = series.find((entry) => entry.key === key)!;
		return bottom - (value / axisMaximum(axisFor(item))) * (bottom - top);
	};
	const format = (key: string) => {
		const item = series.find((entry) => entry.key === key)!;
		const value = selected[key] ?? 0;
		if (item.formatValue) {
			return item.formatValue(value);
		}
		if (item.unit === '%') {
			return `${(value * 100).toFixed(1)}%`;
		}
		return `${value.toFixed(1)} ${item.unit}`;
	};
	const inspect = (event: PointerEvent<SVGSVGElement>) => {
		const bounds = event.currentTarget.getBoundingClientRect();
		const px = ((event.clientX - bounds.left) * width) / bounds.width;
		const hours = Math.max(
			0,
			Math.min(horizon, ((px - left) / (right - left)) * horizon)
		);
		let nearest = 0;
		points.forEach((point, index) => {
			if (
				Math.abs(point.hours - hours) <
				Math.abs(points[nearest].hours - hours)
			) {
				nearest = index;
			}
		});
		setSelectedIndex(nearest);
	};
	return (
		<div ref={container} className="helm-forecast-chart__plot">
			<div className="helm-forecast-chart__legend">
				{series.map((item) => (
					<div
						key={item.key}
						className={`helm-forecast-chart__legend-item helm-tone--${item.tone}`}
					>
						<span
							className={`helm-forecast-chart__swatch ${
								item.dashed
									? 'helm-forecast-chart__swatch--dashed'
									: ''
							}`}
						/>
						<span>{item.label}</span>
						<strong>{format(item.key)}</strong>
					</div>
				))}
			</div>
			<div className="helm-forecast-chart__time">
				<span>{__('Time', 'helm')}</span>
				<output aria-label={__('Forecast time', 'helm')}>
					{formatTime(selected.hours)}
				</output>
			</div>
			<svg
				width="100%"
				height="230"
				viewBox={`0 0 ${width} 230`}
				role="img"
				aria-label={`${label} over ${formatHours(
					horizon
				)}. At ${formatTime(selected.hours)}, ${series
					.map((item) => `${item.label}: ${format(item.key)}`)
					.join(', ')}.`}
				onPointerMove={inspect}
				onPointerDown={inspect}
				onPointerLeave={() => {
					setSelectedIndex(null);
				}}
			>
				<text
					className="helm-forecast-chart__axis-label"
					x={left}
					y="14"
				>
					{axisUnit('left')}
				</text>
				<text
					className="helm-forecast-chart__axis-label"
					x={right}
					y="14"
					textAnchor="end"
				>
					{axisUnit('right')}
				</text>
				{[0, 0.5, 1].map((fraction) => {
					const lineY = bottom - fraction * (bottom - top);
					return (
						<g key={fraction}>
							<line
								className="helm-forecast-chart__grid"
								x1={left}
								x2={right}
								y1={lineY}
								y2={lineY}
							/>
							{(['left', 'right'] as const).map((axis) => (
								<text
									key={axis}
									x={axis === 'left' ? left - 8 : right + 8}
									y={lineY + 4}
									textAnchor={
										axis === 'left' ? 'end' : 'start'
									}
								>
									{fraction *
										axisMaximum(axis) *
										(axisUnit(axis) === '%' ? 100 : 1)}
									{axisUnit(axis) === '%' ? '%' : ''}
								</text>
							))}
						</g>
					);
				})}
				{(width < 320
					? [0, horizon / 2, horizon]
					: [0, horizon / 4, horizon / 2, (horizon * 3) / 4, horizon]
				).map((hours) => (
					<text
						key={hours}
						x={x(hours)}
						y={bottom + 21}
						textAnchor="middle"
					>
						{formatHours(hours)}
					</text>
				))}
				{series.map((item) => (
					<path
						key={item.key}
						className={`helm-forecast-chart__curve helm-tone--${item.tone}`}
						strokeDasharray={item.dashed ? '5 3' : undefined}
						d={points
							.map(
								(point, index) =>
									`${index ? 'L' : 'M'}${x(point.hours)},${y(
										point[item.key],
										item.key
									)}`
							)
							.join(' ')}
					/>
				))}
				{selectedIndex !== null && (
					<g>
						<line
							className="helm-forecast-chart__cursor"
							x1={x(selected.hours)}
							x2={x(selected.hours)}
							y1={top}
							y2={bottom}
						/>
						{series.map((item) => (
							<circle
								key={item.key}
								className={`helm-forecast-chart__point helm-tone--${item.tone}`}
								cx={x(selected.hours)}
								cy={y(selected[item.key], item.key)}
								r="4"
							/>
						))}
					</g>
				)}
			</svg>
		</div>
	);
}
