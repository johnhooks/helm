import type { Meta, StoryObj } from '@storybook/react-vite';
import { SystemGauge } from './system-gauge';

const meta = {
	title: 'UI/Indicators/SystemGauge',
	component: SystemGauge,
	args: { mount: 'drive', tone: 'coral', label: 'Drive output', level: 70 },
	argTypes: { level: { control: { type: 'range', min: 0, max: 100 } } },
	parameters: { layout: 'centered' },
} satisfies Meta<typeof SystemGauge>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Default: Story = {};
export const FittedSystems: Story = {
	render: () => (
		<div style={{ display: 'flex', gap: 24, flexWrap: 'wrap' }}>
			<SystemGauge
				mount="core"
				tone="gold"
				label="Core life"
				level={60}
			/>
			<SystemGauge
				mount="drive"
				tone="coral"
				label="Drive output"
				level={70}
			/>
			<SystemGauge
				mount="sensor"
				tone="lilac"
				label="Accuracy"
				level={85}
			/>
			<SystemGauge
				mount="nav"
				tone="blue"
				label="Efficiency"
				level={50}
			/>
			<SystemGauge mount="shield" tone="teal" label="Charge" level={95} />
		</div>
	),
};
