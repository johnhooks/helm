import type { Meta, StoryObj } from '@storybook/react-vite';
import {
	CardWidth,
	Lifecycle,
	Snapshot,
	miningAction,
	failure,
} from './story-fixtures';
const action = miningAction();
const meta = {
	title: 'Ship Actions/Mining',
	parameters: {
		layout: 'centered',
		docs: {
			description: {
				component:
					'Production recovery cards. Energy is prepaid and observed availability is historical. No cargo-capacity or equipment-condition percentage is invented.',
			},
		},
	},
	args: { width: 380 },
	argTypes: {
		width: { control: { type: 'range', min: 280, max: 720, step: 20 } },
	},
	decorators: [
		(Story, context) => (
			<CardWidth width={context.args.width}>
				<Story />
			</CardWidth>
		),
	],
} satisfies Meta<{ width: number }>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Draft: Story = { render: () => <Lifecycle kind="mine" /> };
export const Running: Story = {
	render: () => <Snapshot action={action} remaining={35} />,
};
export const AwaitingServer: Story = {
	render: () => <Snapshot action={action} remaining={0} />,
};
export const CargoFull: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'partial',
				deferred_until: null,
				result: {
					...action.result,
					completed_cycles: 3,
					stop_reason: 'cargo_full',
				},
			})}
		/>
	),
};
export const CannotPowerNextCycle: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'partial',
				deferred_until: null,
				result: {
					...action.result,
					spent_power: 4,
					stop_reason: 'power_depleted',
				},
			})}
		/>
	),
};
export const StoppedWithCargo: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'partial',
				deferred_until: null,
				result: { ...action.result, stop_reason: 'player_stopped' },
			})}
		/>
	),
};
export const FailedAfterRecovery: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'failed',
				deferred_until: null,
				result: { ...action.result, error: failure },
			})}
		/>
	),
};
export const MissingResult: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'failed',
				deferred_until: null,
				result: { error: failure },
			})}
		/>
	),
};
export const Narrow: Story = {
	args: { width: 280 },
	render: () => <Snapshot action={action} remaining={35} />,
};
export const BroadcastLifecycle: Story = {
	render: () => <Lifecycle kind="mine" />,
};
export const DepositExhausted: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...action.result,
					quantity: 25,
					completed_cycles: 3,
					remaining_units: 0,
					stop_reason: 'target_exhausted',
				},
			})}
		/>
	),
};
export const AnotherShipTookTheLastUnits: Story = {
	render: () => (
		<Snapshot
			action={miningAction({
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...action.result,
					quantity: 0,
					remaining_units: 0,
					completed_cycles: 1,
					spent_power: 2,
					stop_reason: 'target_exhausted',
				},
			})}
		/>
	),
};
