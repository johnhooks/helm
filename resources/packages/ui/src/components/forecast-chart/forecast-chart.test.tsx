import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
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
		expect(screen.getByText('4h')).toBeVisible();
		expect(
			screen.getByRole('img', { name: /Action forecast over 4h/ })
		).toBeVisible();
	});
});
