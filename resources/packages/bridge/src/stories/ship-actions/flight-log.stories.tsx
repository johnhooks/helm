import type { Meta, StoryObj } from '@storybook/react-vite';
import type { ShipAction } from '@helm/actions';
import { RealActionStory } from '../../../../shell/src/ship-actions/story-fixtures/action-store';
import { runningScan } from '../../../../shell/src/ship-actions/scan/scan-fixtures';
import { runningJump } from '../../../../shell/src/ship-actions/jump/jump-fixtures';
import {
	scanAction,
	miningAction,
	salvageAction,
	systemRecords,
} from './story-fixtures';
import { SystemDiscoveries } from '../../components/system-discoveries';

const meta = {
	title: 'Ship Actions/Flight log',
	parameters: {
		layout: 'padded',
		docs: {
			description: {
				component:
					'Interactive timeline using the live action renderers and a local WordPress data registry. All records are sample snapshots.',
			},
		},
	},
} satisfies Meta;
export default meta;
type Story = StoryObj<typeof meta>;

function Log({ jump = false }: { jump?: boolean }) {
	const scan = runningScan();
	const transit = runningJump();
	const at = (minutes: number) =>
		new Date(Date.now() - minutes * 60000).toISOString();
	const history: ShipAction[] = [];
	function record(action: ShipAction, ago: number, minutes: number) {
		history.push({
			...action,
			id: 99 - history.length,
			deferred_until: null,
			created_at: at(ago + minutes),
			updated_at: at(ago),
		});
	}
	if (jump) {
		record(
			{
				...scan,
				status: 'fulfilled',
				result: {
					path: [1, 2, 7],
					discovered_node_ids: [2, 7],
					discovered_edge_ids: [101, 102],
					discoveries: [
						...scan.result!.discoveries!,
						{
							from_node_id: 2,
							target_node_id: 7,
							discovered_node_id: 7,
							discovered_edge_id: 102,
						},
					],
				},
			},
			480,
			95
		);
	}
	for (const [ago, cycles, work] of [
		[600, 16, 33.6],
		[960, 9, 21.85],
	]) {
		record(
			{
				...scan,
				status: 'failed',
				result: {
					...scan.result,
					progress: {
						...scan.result!.progress!,
						completed_cycles: cycles,
						cycle_number: cycles + 1,
						spent: { power: 2.5 * cycles },
						accumulated_work: work,
						work_progress: work / 60,
						discovery_chance: null,
						stop_reason: 'resource_exhausted',
						stop_message: 'Too little power for the next check.',
					},
				},
			},
			ago,
			cycles * 5
		);
	}
	const salvage = salvageAction();
	record(
		{
			...salvage,
			status: 'fulfilled',
			result: { ...salvage.result, stop_reason: 'target_exhausted' },
		},
		1050,
		2
	);
	record(
		scanAction('salvage', {
			status: 'partial',
			result: {
				...scanAction('salvage').result,
				stop_reason: 'player_stopped',
			},
		}),
		1060,
		120
	);
	record(
		miningAction({
			status: 'partial',
			result: { ...miningAction().result, stop_reason: 'cargo_full' },
		}),
		1200,
		2
	);
	record(
		scanAction('resources', {
			status: 'partial',
			result: {
				...scanAction('resources').result,
				stop_reason: 'power_depleted',
			},
		}),
		1210,
		120
	);
	record(
		scanAction('survey', {
			status: 'partial',
			result: { ...scanAction().result, stop_reason: 'player_stopped' },
		}),
		1380,
		120
	);
	record(
		{
			...transit,
			status: 'fulfilled',
			params: { from_node_id: 7, target_node_id: 1, route: [102, 101] },
			result: {
				current_node_id: 1,
				core_before: 100,
				remaining_core_life: 92,
				phases: [
					{
						core_before: 100,
						core_cost: 4,
						remaining_core_life: 96,
						completed_at: at(1780),
					},
					{
						core_before: 96,
						core_cost: 4,
						remaining_core_life: 92,
						completed_at: at(1540),
					},
				],
			},
		},
		1540,
		480
	);
	return (
		<div style={{ maxWidth: 960, margin: 'auto' }}>
			<RealActionStory
				scenario={{
					kind: jump ? 'jump' : 'scan_route',
					action: jump ? transit : scan,
					history,
					records: systemRecords(),
				}}
				renderSystemRecords={(nodeId, onDraft, actionId) => (
					<SystemDiscoveries
						nodeId={nodeId}
						onDraft={onDraft}
						actionId={actionId}
					/>
				)}
			/>
		</div>
	);
}

export const Retry: Story = { render: () => <Log /> };
export const InTransit: Story = { render: () => <Log jump /> };
