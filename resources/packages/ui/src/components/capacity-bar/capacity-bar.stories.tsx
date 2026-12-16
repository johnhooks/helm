import type { Meta, StoryObj } from '@storybook/react-vite';
import { CapacityBar } from './capacity-bar';
import { LCARS_TONES } from '../../tones';

const meta = {
	title: 'Display/CapacityBar',
	component: CapacityBar,
	argTypes: { tone: { control: 'select', options: LCARS_TONES } },
	decorators: [
		(Story) => (
			<div style={{ width: 'min(75vw, 460px)' }}>
				<Story />
			</div>
		),
	],
	args: {
		label: 'Storage',
		max: 300,
		unit: 'm³',
		segments: [
			{ label: 'Supplies', value: 90 },
			{ label: 'Ore', value: 65 },
		],
	},
} satisfies Meta<typeof CapacityBar>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Default: Story = {};
export const Tones: Story = {
	args: {
		segments: [
			{ label: 'Drive', value: 45, tone: 'coral' },
			{ label: 'Core', value: 25, tone: 'gold' },
			{ label: 'Shields', value: 20, tone: 'teal' },
			{ label: 'Sensors', value: 25, tone: 'lilac' },
		],
	},
};
