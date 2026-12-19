import type { Meta, StoryObj } from '@storybook/react-vite';
import {
	CardWidth,
	Lifecycle,
	Snapshot,
	miningAction,
	scanAction,
	systemRecords,
	deposit,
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
// Open System records to compare the original finding with later mining.
export const SavedReadings: Story = {
	render: () => {
		const records = systemRecords();
		const scan = scanAction('system');
		const findings = [35, 0].map((units, index) => {
			const find = {
				...deposit,
				key: 'ore-' + index,
				label: 'Nickel pocket ' + (index + 1),
			};
			records.discoveries.push({
				...find,
				details: { ...find.details, last_observed_units: units },
				discovered_at: '2026-12-02 12:30:00',
				last_observed_at: '2026-12-02 14:00:00',
			});
			return find;
		});
		return (
			<Snapshot
				records={records}
				action={scanAction('system', {
					created_at: '2026-12-02T11:00:00Z',
					updated_at: '2026-12-02T13:00:00Z',
					status: 'partial',
					deferred_until: null,
					result: {
						...scan.result,
						discoveries: findings,
						stop_reason: 'player_stopped',
					},
				})}
			/>
		);
	},
};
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
