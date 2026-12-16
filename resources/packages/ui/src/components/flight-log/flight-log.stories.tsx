import type { Meta, StoryObj } from '@storybook/react-vite';
import { Button } from '../button/button';
import { Countdown } from '../countdown';
import { Sparkline } from '../sparkline/sparkline';
import { FlightEntry, FlightReadings, FlightSummary } from './flight-log';

const meta = {
	title: 'Layout/Flight Log',
	component: FlightEntry,
	decorators: [
		(Story) => (
			<div style={{ width: 'min(94vw, 960px)', margin: '20px auto' }}>
				<Story />
			</div>
		),
	],
	parameters: { layout: 'fullscreen' },
	args: {
		kind: 'scan',
		tone: 'lilac',
		action: 'Route scan',
		target: 'Tau Ceti',
		outcome: 'Out of power',
		warning: true,
		time: '14:18',
		duration: '3h 20m',
		power: '78 MJ',
		readings: [
			{ label: 'Checks', value: '10' },
			{ label: 'Leg work', value: 23.5, unit: '%' },
		],
		children: (
			<FlightReadings
				readings={[
					{ label: 'Distance', value: 11.9, unit: 'LY' },
					{ label: 'Waypoints', value: '1' },
					{ label: 'Last check', value: '14:18' },
				]}
			/>
		),
	},
} satisfies Meta<typeof FlightEntry>;

export default meta;
type Story = StoryObj<typeof meta>;

export const History: Story = {};

export const Retry: Story = {
	name: 'Retry · proposed chance history',
	render: (args) => (
		<>
			<small
				style={{
					color: 'var(--helm-ui-color-ice)',
					fontFamily: 'var(--helm-ui-font-family)',
				}}
			>
				Concept preview · Last chance and the chart use simulated check
				history.
			</small>
			<FlightEntry
				kind="scan"
				tone="lilac"
				action="Route scan"
				target="Tau Ceti"
				time="Now"
				active
				progress={0.6}
				sweep={0.43}
				outcome="Scanning from Waypoint 1"
				duration="2h 12m"
				power="46.8 MJ"
				timing={
					<div className="helm-flex helm-items-center helm-gap-x-3">
						<Countdown
							label="Next check"
							remaining={480}
							tone="lilac"
							size="sm"
						/>
						<Button disabled size="sm" variant="tertiary">
							Cancel
						</Button>
					</div>
				}
				readings={[
					{ label: 'Next chance', value: 12.1, unit: '%' },
					{ label: 'Checks', value: '6' },
					{ label: 'Per check', value: 7.8, unit: 'MJ' },
					{
						label: 'Power left',
						value: 9.2,
						unit: 'MJ',
						tone: 'coral',
					},
				]}
			>
				<FlightReadings
					readings={[
						{ label: 'Started', value: '15:00' },
						{ label: 'Check interval', value: 20, unit: 'MIN' },
					]}
				/>
			</FlightEntry>
			<FlightEntry
				{...args}
				readings={[
					{ label: 'Last chance', value: 7.3, unit: '%' },
					{ label: 'Checks', value: '10' },
				]}
				visual={
					<Sparkline
						values={[2, 4, 7, 11, 15.4, 2, 3, 4, 5, 7.3]}
						maximum={20}
						label="Chance per check. Last 7.3%, peak 15.4%."
					/>
				}
			/>
			<FlightEntry
				kind="jump"
				tone="sky"
				action="Jump"
				target="Sol"
				outcome="Arrived from Proxima Centauri"
				time="09:00"
				duration="1h 42m"
				readings={[
					{ label: 'Distance', value: 4.2, unit: 'LY' },
					{ label: 'Cores', value: '1' },
				]}
			/>
			<FlightEntry
				kind="salvage"
				tone="teal"
				action="Salvage"
				target="Derelict freighter"
				outcome="Recovered drive components"
				time="07:12"
				duration="8m"
				power="2 MJ"
				readings={[{ label: 'Recovered', value: '3' }]}
			/>
		</>
	),
};

export const Notification: Story = {
	render: () => (
		<a href="#timeline" style={{ textDecoration: 'none' }}>
			<FlightSummary
				kind="scan"
				tone="lilac"
				stamp="Route scan · Out of power"
				title="Tau Ceti"
				detail="10 checks · 78 MJ spent"
				warning
			/>
		</a>
	),
};
