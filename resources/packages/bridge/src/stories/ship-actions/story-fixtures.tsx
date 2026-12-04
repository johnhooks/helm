import type { ReactNode } from 'react';
import type { ShipAction, SystemScanFocus } from '@helm/actions';
import { RealActionStory } from '../../../../shell/src/ship-actions/story-fixtures/action-store';
import { SystemDiscoveries } from '../../components/system-discoveries';
import {
	planet,
	belt,
	deposit,
	wreck,
	failure,
	scanAction,
	miningAction,
	salvageAction,
	preview,
	systemRecords,
} from '../../../../shell/src/ship-actions/exploration/action-fixtures';
export {
	planet,
	belt,
	deposit,
	wreck,
	failure,
	scanAction,
	miningAction,
	salvageAction,
	preview,
	systemRecords,
};

export function CardWidth({
	children,
	width = 380,
}: {
	children: ReactNode;
	width?: number;
}) {
	return (
		<div style={{ width, maxWidth: 'calc(100vw - 32px)' }}>{children}</div>
	);
}

type SystemAction = ShipAction<'survey' | 'mine' | 'salvage'>;
export function Snapshot({
	action,
	remaining = 120,
}: {
	action: SystemAction;
	remaining?: number;
}) {
	const records = systemRecords();
	if (
		action.result &&
		'discoveries' in action.result &&
		action.result.discoveries
	) {
		const byKey = new Map(
			records.discoveries.map((find) => [find.key, find])
		);
		for (const find of action.result.discoveries) {
			byKey.set(find.key, find);
		}
		records.discoveries = [...byKey.values()];
	}
	return (
		<RealActionStory
			renderSystemRecords={(nodeId, onDraft, actionId) => (
				<SystemDiscoveries
					nodeId={nodeId}
					actionId={actionId}
					onDraft={onDraft}
				/>
			)}
			scenario={{
				kind: action.type,
				action: {
					...action,
					deferred_until:
						action.status === 'running' ||
						action.status === 'pending'
							? new Date(
									Date.now() + remaining * 1000
							  ).toISOString()
							: null,
				},
				records,
			}}
		/>
	);
}

function lifecycleSnapshots(
	kind: 'survey' | 'mine' | 'salvage',
	focus: SystemScanFocus
): SystemAction[] {
	if (kind === 'mine') {
		const running = miningAction();
		return [
			miningAction({
				status: 'pending',
				result: {
					...running.result,
					completed_cycles: 0,
					quantity: 0,
					spent_power: 2,
				},
			}),
			running,
			miningAction({
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...running.result,
					quantity: 25,
					remaining_units: 0,
					completed_cycles: 3,
					stop_reason: 'target_exhausted',
				},
			}),
		];
	}
	if (kind === 'salvage') {
		const running = salvageAction();
		return [
			salvageAction({
				status: 'pending',
				result: {
					...running.result,
					completed_cycles: 0,
					items: [],
					spent_power: 3,
				},
			}),
			running,
			salvageAction({
				status: 'fulfilled',
				deferred_until: null,
				result: {
					...running.result,
					spent_power: 6,
					stop_reason: 'target_exhausted',
				},
			}),
		];
	}
	const running = scanAction(focus);
	const structural = focus === 'survey';
	return [
		scanAction(focus, {
			status: 'pending',
			result: {
				...running.result,
				completed_cycles: 0,
				discoveries: [],
				spent_power: 0,
				...(structural ? { survey_discovered: 0 } : {}),
			},
		}),
		running,
		scanAction(focus, {
			status: structural ? 'fulfilled' : 'partial',
			deferred_until: null,
			result: {
				...running.result,
				...(structural
					? { survey_complete: true, survey_discovered: 6 }
					: {}),
				stop_reason: structural ? 'survey_complete' : 'power_depleted',
			},
		}),
	];
}

/**
 * Real selectors, preview hooks, action dispatcher, and production system records.
 */
export function Lifecycle({
	kind = 'survey',
	focus = 'survey',
}: {
	kind?: 'survey' | 'mine' | 'salvage';
	focus?: SystemScanFocus;
}) {
	const snapshots = lifecycleSnapshots(kind, focus).map((action) => ({
		...action,
		deferred_until: action.deferred_until
			? new Date(
					Date.now() +
						(action.result &&
						typeof action.result.cycle_seconds === 'number'
							? action.result.cycle_seconds ?? 300
							: 300) *
							1000
			  ).toISOString()
			: null,
	}));
	const records = systemRecords();
	if (kind !== 'survey') {
		records.discoveries.push(deposit, wreck);
	}
	return (
		<RealActionStory
			renderSystemRecords={(nodeId, onDraft, actionId) => (
				<SystemDiscoveries
					nodeId={nodeId}
					actionId={actionId}
					onDraft={onDraft}
				/>
			)}
			scenario={{
				kind,
				draft: { type: kind, params: snapshots[0].params },
				snapshots,
				records,
				systemApi: { fetchPreview: async () => preview(focus) },
			}}
		/>
	);
}
