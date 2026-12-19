import type { Meta, StoryObj } from '@storybook/react-vite';
import { EventTracks, SignalRates } from './signal-tracks';

const meta = {
	title: 'Display/Signal tracks',
	component: SignalRates,
	args: {
		label: 'Search speed relative to standard sensors',
		channels: [
			{ label: 'Prospecting', tone: 'gold', rate: 0.7 },
			{ label: 'Wreck hunting', tone: 'teal', rate: 3.5 },
		],
	},
	decorators: [
		(Story) => (
			<div style={{ maxWidth: 420 }}>
				<Story />
			</div>
		),
	],
} satisfies Meta<typeof SignalRates>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Rates: Story = {};
export const Searching: Story = { args: { active: true } };
export const History: Story = {
	render: () => (
		<EventTracks
			label="Discoveries during this scan"
			duration={43200}
			tracks={[
				{
					label: 'Deposits',
					tone: 'gold',
					events: [5400, 14500, 22000, 39100].map((seconds) => ({
						key: String(seconds),
						seconds,
						title: 'Iron pocket',
					})),
				},
				{
					label: 'Wrecks',
					tone: 'teal',
					events: [
						{ key: '1', seconds: 27100, title: 'Abandoned ship' },
					],
				},
			]}
		/>
	),
};
