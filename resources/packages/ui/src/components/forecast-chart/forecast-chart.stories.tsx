import type { Meta, StoryObj } from '@storybook/react-vite';
import { ForecastChart } from './forecast-chart';
import { formatTime } from '../countdown/countdown';

const meta = {
	title: 'Indicators/ForecastChart',
	component: ForecastChart,
	args: {
		label: 'Route scan forecast',
		points: [
			{ hours: 0, power: 100, chance: 0 },
			{ hours: 1, power: 84, chance: 0.1 },
			{ hours: 2, power: 65, chance: 0.25 },
			{ hours: 3, power: 39, chance: 0.48 },
			{ hours: 4, power: 10, chance: 0.71 },
		],
		series: [
			{
				key: 'power',
				label: 'Energy remaining',
				unit: 'MJ',
				maximum: 100,
				tone: 'gold',
			},
			{
				key: 'chance',
				label: 'Discovery by then',
				unit: '%',
				maximum: 1,
				tone: 'lilac',
				dashed: true,
				formatValue: (value) => Math.round(value * 100) + '%',
			},
		],
	},
} satisfies Meta<typeof ForecastChart>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Normal: Story = {};
export const Accelerated: Story = {
	args: {
		formatTime: (hours) =>
			formatTime(hours * 3600) +
			' game · ' +
			formatTime(hours * 60) +
			' real',
	},
};
