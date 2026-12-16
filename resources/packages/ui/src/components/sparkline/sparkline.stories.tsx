import type { Meta, StoryObj } from '@storybook/react-vite';
import { Sparkline } from './sparkline';

const meta = {
	title: 'Indicators/Sparkline',
	component: Sparkline,
	decorators: [
		(Story) => (
			<div style={{ width: 140, height: 36 }}>
				<Story />
			</div>
		),
	],
	args: {
		values: [2, 4, 7, 11, 15.4, 2, 3, 4, 5, 7.3],
		maximum: 20,
		label: 'Chance per check. Last 7.3%, peak 15.4%.',
	},
} satisfies Meta<typeof Sparkline>;
export default meta;
export const Latest: StoryObj<typeof meta> = {};
export const Peak: StoryObj<typeof meta> = { args: { index: 4, tone: 'gold' } };
