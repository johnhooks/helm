import type { Meta, StoryObj } from '@storybook/react-vite';
import {
	CardWidth,
	Lifecycle,
	Snapshot,
	salvageAction,
	failure,
} from './story-fixtures';
const action = salvageAction();
const meta = {
	title: 'Ship Actions/Salvage Recovery',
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
export const Draft: Story = { render: () => <Lifecycle kind="salvage" /> };
export const Running: Story = {
	render: () => <Snapshot action={action} remaining={35} />,
};
export const AwaitingServer: Story = {
	render: () => <Snapshot action={action} remaining={0} />,
};
export const CargoFull: Story = {
	render: () => (
		<Snapshot
			action={salvageAction({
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
			action={salvageAction({
				status: 'partial',
				deferred_until: null,
				result: {
					...action.result,
					spent_power: 6,
					stop_reason: 'power_depleted',
				},
			})}
		/>
	),
};
export const StoppedWithCargo: Story = {
	render: () => (
		<Snapshot
			action={salvageAction({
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
			action={salvageAction({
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
			action={salvageAction({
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
	render: () => <Lifecycle kind="salvage" />,
};
export const WreckStripped: Story = {
	render: () => (
		<Snapshot
			action={salvageAction({
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...action.result,
					spent_power: 6,
					stop_reason: 'target_exhausted',
				},
			})}
		/>
	),
};
export const WreckMovedAfterFirstRecovery: Story = {
	render: () => (
		<Snapshot
			action={salvageAction({
				status: 'partial',
				deferred_until: null,
				result: {
					...action.result,
					items: action.result?.items?.slice(0, 1),
					spent_power: 6,
					stop_reason: 'target_unavailable',
				},
			})}
		/>
	),
};
export const AnotherShipTookTheLastModule: Story = {
	render: () => (
		<Snapshot
			action={salvageAction({
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...action.result,
					items: [],
					completed_cycles: 1,
					spent_power: 3,
					stop_reason: 'target_exhausted',
				},
			})}
		/>
	),
};
