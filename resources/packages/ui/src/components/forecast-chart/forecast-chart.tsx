import { useEffect, useId, useRef, useState } from 'react';
import type { PointerEvent } from 'react';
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
	maximum?: number;
	dashed?: boolean;
	formatValue?: (value: number) => string;
}
export interface ForecastChartProps {
	points: Array<{ hours: number; [key: string]: number }>;
	series: [ForecastSeries, ForecastSeries];
	label: string;
}
export function ForecastChart({ points, series, label }: ForecastChartProps) {
	const container = useRef<HTMLDivElement>(null);
	const [width, setWidth] = useState(320);
	const [hover, setHover] = useState<string | null>(null);
	const [selectedIndex, setSelectedIndex] = useState<number | null>(null);
	const selected = points[
		Math.min(selectedIndex ?? points.length - 1, points.length - 1)
	] ?? { hours: 0 };
	const horizon = Math.max(1 / 60, points[points.length - 1]?.hours ?? 1);
	const id = useId();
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
	const maximum = (key: string) => {
		const item = series.find((entry) => entry.key === key)!;
		return (
			item.maximum ??
			Math.ceil(Math.max(1, ...points.map((point) => point[key])) / 10) *
				10
		);
	};
	const y = (value: number, key: string) =>
		bottom - (value / maximum(key)) * (bottom - top);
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
		const py = event.clientY - bounds.top;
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
		const point = points[nearest];
		setHover(
			Math.abs(py - y(point[series[0].key], series[0].key)) <=
				Math.abs(py - y(point[series[1].key], series[1].key))
				? series[0].key
				: series[1].key
		);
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
			<svg
				width="100%"
				height="230"
				viewBox={`0 0 ${width} 230`}
				role="img"
				aria-labelledby={id}
				onPointerMove={inspect}
				onPointerDown={inspect}
				onPointerLeave={() => {
					setHover(null);
					setSelectedIndex(null);
				}}
			>
				<title id={id}>
					{label} over {formatHours(horizon)}. At{' '}
					{formatHours(selected.hours)}, {format(series[0].key)} and{' '}
					{format(series[1].key)}.
				</title>
				<text
					className="helm-forecast-chart__axis-label"
					x={left}
					y="14"
				>
					{series[0].unit}
				</text>
				<text
					className="helm-forecast-chart__axis-label"
					x={right}
					y="14"
					textAnchor="end"
				>
					{series[1].unit}
				</text>
				{[0, 0.5, 1].map((fraction) => (
					<g key={fraction}>
						<line
							className="helm-forecast-chart__grid"
							x1={left}
							x2={right}
							y1={y(
								fraction * maximum(series[1].key),
								series[1].key
							)}
							y2={y(
								fraction * maximum(series[1].key),
								series[1].key
							)}
						/>
						<text
							x={left - 8}
							y={
								y(
									fraction * maximum(series[1].key),
									series[1].key
								) + 4
							}
							textAnchor="end"
						>
							{fraction *
								maximum(series[0].key) *
								(series[0].unit === '%' ? 100 : 1)}
						</text>
						<text
							x={right + 8}
							y={
								y(
									fraction * maximum(series[1].key),
									series[1].key
								) + 4
							}
						>
							{fraction *
								maximum(series[1].key) *
								(series[1].unit === '%' ? 100 : 1)}
							{series[1].unit === '%' ? '%' : ''}
						</text>
					</g>
				))}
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
						opacity={
							hover !== null && hover !== item.key ? 0.35 : 1
						}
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
				{hover !== null && (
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
			{hover !== null && (
				<div
					role="tooltip"
					className="helm-forecast-chart__tooltip"
					style={{
						left: Math.max(
							8,
							Math.min(width - 192, x(selected.hours) + 12)
						),
					}}
				>
					<strong>{formatHours(selected.hours)}</strong>
					{series.map((item) => (
						<div
							key={item.key}
							className={
								hover === item.key
									? 'helm-forecast-chart__tooltip-active'
									: ''
							}
						>
							<span>{item.label}</span>
							<span>{format(item.key)}</span>
						</div>
					))}
					<div>
						<span>Time</span>
						<span>{formatHours(selected.hours)}</span>
					</div>
				</div>
			)}
		</div>
	);
}
