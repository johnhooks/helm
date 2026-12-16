import type { Meta, StoryObj } from '@storybook/react-vite';
import { TimelineStudy } from './timeline';

const meta = {
	title: 'Design Explorations/Timeline',
	component: TimelineStudy,
	parameters: {
		layout: 'fullscreen',
		controls: { disable: true },
		docs: {
			description: {
				component:
					'Simulated log for Aurora. Compare layouts with the same history. Open a record and drag across the trace to inspect completed checks. The three Tau Ceti attempts illustrate proposed history fields. Older scans may have no recorded chance. On the star map, simulate a power loss and follow the notification back to its record.',
			},
		},
	},
} satisfies Meta<typeof TimelineStudy>;
export default meta;
type Story = StoryObj<typeof meta>;
export const FlightLog: Story = { args: { layout: 'log' } };
export const Attempts: Story = { args: { layout: 'attempts' } };
export const Ledger: Story = { args: { layout: 'ledger' } };
export const StarMap: Story = { args: { startOnMap: true } };
