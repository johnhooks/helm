import type { Meta, StoryObj } from '@storybook/react-vite';
import { DraftExplorationView } from '../../../../shell/src/ship-actions/exploration/draft-exploration-view';
import {
	CardWidth,
	Lifecycle,
	Snapshot,
	scanAction,
	preview,
	failure,
} from './story-fixtures';

const focus = 'system' as const;
const action = scanAction(focus);
const sustainedRates = {
	sustained: true,
	endurance_seconds: undefined,
	work_per_hour: 0.442,
	resource_rate: 0.309,
	salvage_rate: 1.547,
	power_per_hour: 2.5,
};
const meta = {
	title: 'Ship Actions/System Scan',
	parameters: {
		layout: 'centered',
		docs: {
			description: {
				component:
					'Production cards using public action snapshots. Checkpoint progress is local timing, not a discovery percentage. Fixtures do not call a game server.',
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
export const Draft: Story = { render: () => <Lifecycle focus={focus} /> };
export const SustainedPreview: Story = {
	render: () => (
		<DraftExplorationView
			draft={{ type: 'survey', params: { node_id: 1, focus } }}
			systemName="Sol"
			scan={{
				...preview(focus),
				...sustainedRates,
				retained_work: 24,
				recharge_per_hour: 2.5,
			}}
			onCancel={() => {}}
			onConfirm={() => {}}
		/>
	),
};
export const Running: Story = { render: () => <Snapshot action={action} /> };
export const Sustained: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				result: {
					...action.result,
					...sustainedRates,
					survey_work: 24.884,
					resource_work: 17.419,
					salvage_work: 87.094,
					spent_power: 5,
				},
			})}
		/>
	),
};
export const BeforeFirstFinding: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				result: {
					...action.result,
					discoveries: [],
					survey_work: 0.3,
					resource_work: 0.39,
					salvage_work: 0.24,
					completed_cycles: 3,
					spent_power: 2.5,
				},
			})}
		/>
	),
};
export const AwaitingServer: Story = {
	render: () => <Snapshot action={action} remaining={0} />,
};
export const PowerDepleted: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				status: 'partial',
				deferred_until: null,
				result: { ...action.result, stop_reason: 'power_depleted' },
			})}
		/>
	),
};
export const FailedWithRetainedFindings: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				status: 'failed',
				deferred_until: null,
				result: { ...action.result, error: failure },
			})}
		/>
	),
};
export const PreviewUnavailable: Story = {
	render: () => (
		<DraftExplorationView
			draft={{ type: 'survey', params: { node_id: 1, focus } }}
			systemName="Sol"
			error="Unable to load scan estimates."
			onCancel={() => {}}
			onConfirm={() => {}}
		/>
	),
};
export const PreviewLoading: Story = {
	render: () => (
		<DraftExplorationView
			draft={{ type: 'survey', params: { node_id: 1, focus } }}
			systemName="Sol"
			loading
			onCancel={() => {}}
			onConfirm={() => {}}
		/>
	),
};
export const Narrow: Story = {
	args: { width: 280 },
	render: () => <Snapshot action={action} />,
};
export const BroadcastLifecycle: Story = {
	render: () => <Lifecycle focus={focus} />,
};
