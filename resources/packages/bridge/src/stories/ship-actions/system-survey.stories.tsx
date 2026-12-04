import type { Meta, StoryObj } from '@storybook/react-vite';
import { DraftExplorationView } from '../../../../shell/src/ship-actions/exploration/draft-exploration-view';
import {
	CardWidth,
	Lifecycle,
	Snapshot,
	scanAction,
	planet,
	belt,
	failure,
} from './story-fixtures';

const focus = 'survey' as const;
const action = scanAction(focus);
const meta = {
	title: 'Ship Actions/System Survey',
	parameters: {
		layout: 'centered',
		docs: {
			description: {
				component:
					'Production cards using public action snapshots. Survey coverage uses the pilot’s discovered structural bodies and the server’s structural total. Details open in a modal. Fixtures do not call a game server.',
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
export const Running: Story = { render: () => <Snapshot action={action} /> };
export const BeforeFirstFinding: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				result: {
					...action.result,
					survey_total: 12,
					discoveries: [],
					survey_work: 0.3,
					completed_cycles: 3,
					survey_discovered: 0,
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
export const StructureCharted: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...action.result,
					survey_complete: true,
					survey_discovered: 6,
					stop_reason: 'survey_complete',
				},
			})}
		/>
	),
};
export const ManyBodies: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				result: {
					...action.result,
					survey_discovered: 9,
					survey_total: 12,
					discoveries: [
						planet,
						belt,
						...Array.from({ length: 7 }, (_, index) => ({
							...planet,
							key: `planet:${index + 2}`,
							label: `Planet ${index + 2}`,
						})),
					],
				},
			})}
		/>
	),
};

export const RingedPlanet: Story = {
	render: () => (
		<Snapshot
			action={scanAction(focus, {
				result: {
					...action.result,
					discoveries: [
						{
							...planet,
							details: {
								type: 'gas-giant',
								orbit_au: 5.2,
								ringed: 1,
							},
						},
					],
				},
			})}
		/>
	),
};
