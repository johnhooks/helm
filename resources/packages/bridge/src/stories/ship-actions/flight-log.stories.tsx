import type { Meta, StoryObj } from '@storybook/react-vite';
import type { ShipAction } from '@helm/actions';
import { RealActionStory } from '../../../../shell/src/ship-actions/story-fixtures/action-store';
import { runningScan } from '../../../../shell/src/ship-actions/scan/scan-fixtures';
import { runningJump } from '../../../../shell/src/ship-actions/jump/jump-fixtures';
import {
	deposit,
	wreck,
	preview,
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

function Log({
	jump = false,
	search,
}: {
	jump?: boolean;
	search?: 'running' | 'draft';
}) {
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
		scanAction('system', {
			status: 'partial',
			result: {
				...scanAction('system').result,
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
		scanAction('system', {
			status: 'partial',
			result: {
				...scanAction('system').result,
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
	const active = scanAction('system');
	const searchAction = scanAction('system', {
		created_at: at(510),
		updated_at: at(0),
		result: {
			...active.result,
			completed_cycles: 102,
			power_per_hour: 20.45,
			spent_power: 154,
			endurance_seconds: 9922,
			discoveries: [
				{ ...deposit, elapsed_seconds: 8400 },
				{ ...wreck, elapsed_seconds: 15300 },
				{
					...deposit,
					key: 'deposit:2',
					label: 'Copper seam',
					elapsed_seconds: 20400,
				},
			],
		},
	});
	const routeAction = jump ? transit : scan;
	const current = search ? searchAction : routeAction;
	return (
		<div style={{ maxWidth: 960, margin: 'auto' }}>
			<RealActionStory
				scenario={{
					kind: current.type,
					action: search === 'draft' ? undefined : current,
					draft:
						search === 'draft'
							? { type: 'survey', params: searchAction.params }
							: undefined,
					snapshots: search === 'draft' ? [searchAction] : undefined,
					systemApi: {
						fetchPreview: async () => ({
							...preview('system'),
							retained_work: 0,
							initial_power: 100,
							power_per_hour: 16,
							endurance_seconds: 40522,
						}),
					},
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

export const SystemScan: Story = { render: () => <Log search="running" /> };
export const PlanSystemScan: Story = { render: () => <Log search="draft" /> };
