import { stoppedScan } from '../scan/scan-fixtures';
import { ScanPreviewContext } from '../scan/use-scan-preview';
import scanPreview from '../scan/scan-preview-fixture.json';
import { useState } from 'react';
import { createRegistry, RegistryProvider, useSelect } from '@wordpress/data';
import type { ContextType, ReactNode } from 'react';
import { Button } from '@helm/ui';
import { SystemExplorationApiContext } from '../../hooks/system-exploration-api';
import { ShipLog } from '../../components/ship-log';
import { ShipActionCard } from '../ship-action-card';
import { SystemRecordsProvider } from '../../components/system-records-provider';
import type { DraftAction, ShipAction, SystemExploration } from '@helm/actions';
import {
	isActive,
	isScanRoute,
	store as actionsStore,
	STORE_NAME as actionsStoreName,
} from '@helm/actions';
import {
	reducer as actionsReducer,
	initializeDefaultState as initialActionsState,
} from '@helm/actions/store/reducer';
import * as actionSelectors from '@helm/actions/store/selectors';
import { createIndexQueryId } from '@helm/actions/store/utils';
import type { HelmError } from '@helm/errors';
import type { createAction } from '@helm/actions/store/actions';
import type { Action as ActionsAction } from '@helm/actions/store/types';
import { STORE_NAME as navStoreName } from '@helm/nav';
import {
	reducer as navReducer,
	initializeDefaultState as initialNavState,
} from '@helm/nav/store/reducer';
import * as navSelectors from '@helm/nav/store/selectors';
import { STORE_NAME as shipsStoreName, ShipProvider } from '@helm/ships';
import {
	reducer as shipsReducer,
	initializeDefaultState as initialShipsState,
} from '@helm/ships/store/reducer';
import * as shipsSelectors from '@helm/ships/store/selectors';
import type { StarNode } from '@helm/types';
import { createGraphReadKey } from '@helm/nav/store/utils';

type ActionKind = 'scan_route' | 'jump' | 'survey' | 'mine' | 'salvage';

export interface ActionStoryScenario {
	kind: ActionKind;
	draft?: DraftAction;
	createError?: HelmError;
	action?: ShipAction;
	snapshots?: ShipAction[];
	requestStop?: (id: number) => Promise<void>;
	history?: ShipAction[];
	records?: SystemExploration;
	systemApi?: Partial<ContextType<typeof SystemExplorationApiContext>>;
}

const sol: StarNode = {
	id: 1,
	node_id: 1,
	title: 'Sol',
	catalog_id: 'Sol',
	spectral_class: 'G',
	x: 0,
	y: 0,
	z: 0,
	mass: 1,
	radius: 1,
	node_type: 'star',
};
const tau: StarNode = {
	id: 7,
	node_id: 7,
	title: 'Tau Ceti',
	catalog_id: 'Tau Ceti',
	spectral_class: 'G',
	x: 8,
	y: 0,
	z: 0,
	mass: 1,
	radius: 1,
	node_type: 'star',
};

export function makeRegistry(
	{
		draft,
		createError,
		action,
		snapshots,
		requestStop,
		history = [],
	}: ActionStoryScenario,
	submit?: typeof createAction
) {
	const navState = initialNavState();
	navState.stars.byId = { 1: sol, 7: tau };
	navState.graph.edgeNodes = {
		2: { id: 2, type: 'waypoint', x: 4, y: 0, z: 0, created_at: null },
	};
	navState.graph.userEdges = [
		{
			id: 101,
			node_a_id: 1,
			node_b_id: 2,
			distance: 4,
			discovered_at: '2026-10-03T12:00:00Z',
		},
		{
			id: 102,
			node_a_id: 2,
			node_b_id: 7,
			distance: 4,
			discovered_at: '2026-10-03T12:00:00Z',
		},
	];
	navState.graph.paths[createGraphReadKey(1, 7)] = {
		reachable: true,
		direct: false,
		nodeIds: [1, 2, 7],
		edgeIds: [101, 102],
		totalDistance: 8,
		nextNodeId: 2,
	};

	const actionsState = initialActionsState();
	const entries = action ? [action, ...history] : history;
	actionsState.actions.queries[createIndexQueryId(42)] = entries.map(
		(entry) => entry.id
	);
	for (const entry of entries) {
		actionsState.actions.byId[entry.id] = entry;
	}
	if (draft) {
		actionsState.create.action = draft;
		actionsState.create.error = createError ?? null;
		actionsState.create.isDraft = true;
	}

	const shipsState = initialShipsState();
	shipsState.shipState = {
		id: 42,
		power_mode: 'normal',
		power_full_at: null,
		power_max: 1000,
		shields_full_at: null,
		shields_max: 1000,
		hull_integrity: 100,
		hull_max: 100,
		node_id: 1,
		current_action_id: null,
		created_at: '2026-10-03T12:00:00Z',
		updated_at: '2026-10-03T12:00:00Z',
	};
	shipsState.systems.systems = [];
	const registry: ReturnType<typeof createRegistry> = createRegistry({
		[navStoreName]: {
			reducer: navReducer,
			selectors: navSelectors,
			initialState: navState,
		},
		[actionsStoreName]: {
			reducer: actionsReducer,
			selectors: actionSelectors,
			actions: {
				receiveSnapshot: (snapshot: ShipAction): ActionsAction => ({
					type: 'RECEIVE_ACTION',
					action: snapshot,
				}),
				cancelAction: (id: number) => async () => {
					if (requestStop) {
						await requestStop(id);
					}
					const current = registry.select(actionsStore).getAction(id);
					if (!current || !isActive(current)) {
						return;
					}
					const stopped: ShipAction = isScanRoute(current)
						? stoppedScan(current)
						: {
								...current,
								status: 'partial',
								deferred_until: null,
								result: {
									...current.result,
									stop_reason: 'player_stopped',
								},
						  };
					registry
						.dispatch(actionsStoreName)
						.receiveSnapshot(stopped);
				},
				clearDraft: (): ActionsAction => ({ type: 'CLEAR_DRAFT' }),
				createAction:
					submit ??
					((
						shipId: number,
						type: ActionKind,
						params: DraftAction['params']
					): ActionsAction => ({
						type: 'CREATE_ACTION_FINISHED',
						action: snapshots?.[0] ?? {
							id: 900,
							ship_post_id: shipId,
							type,
							params,
							status: 'pending',
							result: null,
							deferred_until: new Date(
								Date.now() + 300_000
							).toISOString(),
							created_at: new Date().toISOString(),
							updated_at: new Date().toISOString(),
						},
					})),
			},
			initialState: actionsState,
		},
		[shipsStoreName]: {
			reducer: shipsReducer,
			selectors: shipsSelectors,
			initialState: shipsState,
		},
	});
	return registry;
}

function ActionFromStore({ kind }: { kind: ActionKind }) {
	const { draft, action } = useSelect(
		(select) => ({
			draft: select(actionsStore).getDraft(kind),
			action: select(actionsStore).getLatestAction(kind),
		}),
		[kind]
	);
	if (!draft && !action) {
		return <p role="status">Draft canceled.</p>;
	}
	return (
		<ShipActionCard
			type={kind}
			draft={draft ?? undefined}
			action={action ?? undefined}
		/>
	);
}

function AdvanceSnapshot({
	kind,
	onAdvance,
}: {
	kind: ActionKind;
	onAdvance: () => void;
}) {
	const canAdvance = useSelect(
		(select) => {
			const actions = select(actionsStore);
			const action = actions.getLatestAction(kind);
			return (
				!actions.getDraft(kind) &&
				(action?.status === 'pending' || action?.status === 'running')
			);
		},
		[kind]
	);
	return canAdvance ? (
		<Button size="sm" onClick={onAdvance}>
			Receive action update
		</Button>
	) : null;
}

export function RealActionStory({
	scenario,
	renderSystemRecords,
}: {
	scenario: ActionStoryScenario;
	renderSystemRecords?: (
		nodeId: number,
		onDraft: () => void,
		actionId?: number
	) => ReactNode;
}) {
	const [registry] = useState(() => makeRegistry(scenario));
	const [next, setNext] = useState(1);
	const [api] = useState(() => ({
		fetchPreview: async () => {
			throw new Error('No preview fixture supplied.');
		},
		fetchRecords: async () => {
			if (!scenario.records) {
				throw new Error('No records fixture supplied.');
			}
			const current = registry
				.select(actionsStore)
				.getLatestAction(scenario.kind);
			if (
				current?.type === 'survey' &&
				'survey_discovered' in (current.result ?? {})
			) {
				const result = current.result as NonNullable<
					ShipAction<'survey'>['result']
				>;
				return {
					...scenario.records,
					survey_complete: result.survey_complete ?? false,
					discoveries: scenario.records.discoveries
						.filter(
							(find) =>
								find.kind === 'planet' || find.kind === 'belt'
						)
						.slice(0, result.survey_discovered),
				};
			}
			if (
				current?.type === 'survey' &&
				'discoveries' in (current.result ?? {})
			) {
				const scan = current as ShipAction<'survey'>;
				const records = new Map(
					scenario.records.discoveries.map((find) => [find.key, find])
				);
				for (const find of scan.result?.discoveries ?? []) {
					if (records.has(find.key)) {
						continue;
					}
					records.set(find.key, {
						...find,
						last_observed_at: scan.updated_at,
					});
				}
				return {
					...scenario.records,
					discoveries: [...records.values()],
				};
			}
			return scenario.records;
		},
		...scenario.systemApi,
	}));
	return (
		<ScanPreviewContext.Provider value={scanPreview}>
			<SystemExplorationApiContext.Provider value={api}>
				<RegistryProvider value={registry}>
					<ShipProvider shipId={42}>
						<SystemRecordsProvider
							renderRecords={renderSystemRecords}
						>
							<div
								style={{
									width: '100%',
									maxWidth: scenario.history ? 960 : 380,
								}}
							>
								{scenario.history ? (
									<ShipLog shipId={42} />
								) : (
									<ActionFromStore kind={scenario.kind} />
								)}
								{scenario.snapshots &&
									next < scenario.snapshots.length && (
										<AdvanceSnapshot
											kind={scenario.kind}
											onAdvance={() => {
												registry
													.dispatch(actionsStoreName)
													.receiveSnapshot(
														scenario.snapshots![
															next
														]
													);
												setNext(next + 1);
											}}
										/>
									)}
							</div>
						</SystemRecordsProvider>
					</ShipProvider>
				</RegistryProvider>
			</SystemExplorationApiContext.Provider>
		</ScanPreviewContext.Provider>
	);
}
