import type { Meta, StoryObj } from '@storybook/react-vite';
import type { DraftAction, ShipAction } from '@helm/actions';
import { ActiveScanCard } from './active-scan-card';
import { scanItinerary } from '../itineraries';
import { firstCycleScan, runningScan, stoppedScan } from './scan-fixtures';
import { RealActionStory } from '../story-fixtures/action-store';

const draft: DraftAction<'scan_route'> = {
	type: 'scan_route',
	params: { source_node_id: 1, target_node_id: 7 },
};

const firstDiscovery = {
	from_node_id: 1,
	target_node_id: 7,
	discovered_node_id: 2,
	discovered_edge_id: 101,
};
const finalDiscovery = {
	from_node_id: 2,
	target_node_id: 7,
	discovered_node_id: 7,
	discovered_edge_id: 102,
};

const baseAction: ShipAction<'scan_route'> = {
	id: 101,
	ship_post_id: 42,
	type: 'scan_route',
	status: 'running',
	params: { ...draft.params },
	result: null,
	deferred_until: new Date(Date.now() + 300_000).toISOString(),
	created_at: '2026-10-03T12:00:00Z',
	updated_at: '2026-10-03T13:10:00Z',
};

const meta = {
	title: 'Ship Actions/Scan',
	parameters: { layout: 'centered' },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const Draft: Story = {
	render: () => <RealActionStory scenario={{ kind: 'scan_route', draft }} />,
};
export const Pending: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: {
					...firstCycleScan(),
					status: 'pending',
					created_at: new Date().toISOString(),
					updated_at: new Date().toISOString(),
				},
			}}
		/>
	),
};
export const Running: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: runningScan(),
			}}
		/>
	),
};
export const FirstCycle: Story = {
	render: () => (
		<RealActionStory
			scenario={{ kind: 'scan_route', action: firstCycleScan() }}
		/>
	),
};

export const Stopping: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: runningScan(),
				requestStop: () =>
					new Promise<void>((resolve) => setTimeout(resolve, 2000)),
			}}
		/>
	),
};

export const StopFailed: Story = {
	render: () => {
		let busy = true;
		return (
			<RealActionStory
				scenario={{
					kind: 'scan_route',
					action: runningScan(),
					requestStop: async () => {
						if (busy) {
							busy = false;
							throw new Error('Checkpoint in progress');
						}
					},
				}}
			/>
		);
	},
};

export const StoppedWithDiscoveries: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: stoppedScan(runningScan()),
			}}
		/>
	),
};

export const StoppedWithoutDiscoveries: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: stoppedScan(firstCycleScan()),
			}}
		/>
	),
};

export const Fulfilled: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: {
					...baseAction,
					status: 'fulfilled',
					deferred_until: null,
					result: {
						path: [1, 2, 7],
						discoveries: [firstDiscovery, finalDiscovery],
						discovered_edge_ids: [101, 102],
						discovered_node_ids: [2, 7],
					},
				},
			}}
		/>
	),
};
export const Partial: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: {
					...baseAction,
					status: 'partial',
					deferred_until: null,
					result: {
						path: [1, 2],
						discoveries: [firstDiscovery],
						discovered_edge_ids: [101],
						discovered_node_ids: [2],
					},
				},
			}}
		/>
	),
};
export const Failed: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: {
					...baseAction,
					status: 'failed',
					deferred_until: null,
					result: {
						error: {
							code: 'helm.action.failed',
							message: 'Scan interrupted',
						},
					},
				},
			}}
		/>
	),
};

export const CycleLimit: Story = {
	render: () => (
		<RealActionStory
			scenario={{
				kind: 'scan_route',
				action: {
					...baseAction,
					status: 'fulfilled',
					deferred_until: null,
					result: {
						path: [1],
						discoveries: [],
						discovered_edge_ids: [],
						discovered_node_ids: [],
						progress: {
							cycle_seconds: 420,
							completed_cycles: 10,
							cycle_number: 10,
							discovery_depth: 0,
							accumulated_work: 4,
							required_work: 72,
							work_progress: 0.05555555555555555,
							estimated_peak_seconds: null,
							discovery_chance: null,
							maximum_discovery_chance: 0.6,
							next_cycle_cost: { power: 0 },
							spent: { power: 10 },
							stop_reason: 'cycle_limit_reached',
							stop_message:
								'Scanning stopped at its cycle limit.',
						},
					},
				},
			}}
		/>
	),
};

export const PowerRisk: Story = {
	parameters: { layout: 'padded' },
	render: () => {
		const action = runningScan();
		return (
			<ActiveScanCard
				action={action}
				targetName="Tau Ceti"
				powerAtCheck={1.6}
				itinerary={scanItinerary(action, 'Tau Ceti', {
					1: { kind: 'star', label: 'Sol' },
					2: { kind: 'waypoint', label: 'Waypoint #2' },
					7: { kind: 'star', label: 'Tau Ceti' },
				})}
			/>
		);
	},
};
