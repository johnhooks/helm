import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ForecastChart } from './forecast-chart';

describe('ForecastChart', () => {
	it('keeps percentage axes in percent and allows action-specific value formatting', () => {
		render(
			<ForecastChart
				label="Action forecast"
				points={[
					{ hours: 0, draw: 12, chance: 0 },
					{ hours: 4, draw: 24, chance: 0.9999 },
				]}
				series={[
					{ key: 'draw', label: 'Draw', unit: 'MJ/h', tone: 'gold' },
					{
						key: 'chance',
						label: 'Discovery',
						unit: '%',
						maximum: 1,
						tone: 'lilac',
						formatValue: () => '>99.9%',
					},
				]}
			/>
		);
		expect(screen.getByText('100%')).toBeVisible();
		expect(screen.getByText('50%')).toBeVisible();
		expect(screen.queryByText('1%')).not.toBeInTheDocument();
		expect(screen.getByText('>99.9%')).toBeVisible();
		expect(screen.getByLabelText('Forecast time')).toHaveTextContent('4h');
		expect(
			screen.getByRole('img', { name: /Action forecast over 4h/ })
		).toBeVisible();
	});

	it('shows all three series at the hovered time and labels the shared numeric scale', () => {
		render(
			<ForecastChart
				label="Scan forecast"
				points={[
					{ hours: 0, power: 100, draw: 20, chance: 0 },
					{ hours: 4, power: 40, draw: 80, chance: 0.5 },
				]}
				series={[
					{
						key: 'power',
						label: 'Energy',
						unit: 'MJ',
						tone: 'gold',
						maximum: 100,
					},
					{
						key: 'chance',
						label: 'Discovery',
						unit: '%',
						tone: 'lilac',
						maximum: 1,
						dashed: true,
					},
					{
						key: 'draw',
						label: 'Scan draw',
						unit: 'MJ/h',
						tone: 'violet',
						axis: 'left',
					},
				]}
			/>
		);
		const chart = screen.getByRole('img', { name: /Scan forecast/ });
		vi.spyOn(chart, 'getBoundingClientRect').mockReturnValue({
			left: 0,
			top: 0,
			width: 320,
		} as DOMRect);
		fireEvent.pointerMove(chart, { clientX: 34, clientY: 63 });
		expect(screen.getByText('100.0 MJ')).toBeVisible();
		expect(screen.getByText('20.0 MJ/h')).toBeVisible();
		expect(screen.getByText('0.0%')).toBeVisible();
		expect(screen.getByLabelText('Forecast time')).toHaveTextContent('0h');
		expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
		expect(screen.getByText('MJ · MJ/h')).toBeVisible();
		fireEvent.pointerLeave(chart);
		expect(screen.getByLabelText('Forecast time')).toHaveTextContent('4h');
	});
});
