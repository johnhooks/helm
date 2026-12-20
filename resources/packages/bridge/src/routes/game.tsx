import { gameNow, gameSpeed } from '@helm/core';
import { __ } from '@wordpress/i18n';
import {
	createContext,
	useContext,
	useRef,
	useState,
	useEffect,
	Suspense,
} from 'react';
import { Link, Outlet, useRouterState } from '@tanstack/react-router';
import { useSelect, useSuspenseSelect } from '@wordpress/data';
import { store as actionsStore, isActive } from '@helm/actions';
import { store as navStore } from '@helm/nav';
import { useShip } from '@helm/ships';
import { GameShell, ActivitySummary, Readout } from '@helm/ui';
import { ShipLog, SystemRecordsProvider } from '@helm/shell';
import type { NavigationTargetSelectEvent, SkyCamera } from '@helm/astrometric';
import { SystemDiscoveries } from '../components/system-discoveries';
import { FlightLink } from '../components/flight-link';
import { activity } from '../components/activity';
import { LiveLoadout } from '../components/ship-loadout/live-loadout';
import { useBridgeCommands } from './commands';
import { ShipLinks } from '../components/ship-systems-card';

type MapSession = {
	nodeId?: number | null;
	actionId?: number;
	selection?: NavigationTargetSelectEvent | null;
	camera?: SkyCamera;
};
const MapContext = createContext<MapSession | null>(null);
export function useMapSession() {
	const fallback = useRef<MapSession>({});
	return useContext(MapContext) ?? fallback.current;
}

export function useShipActivity() {
	const { shipId } = useShip();
	const { action, draft } = useSelect(
		(select) => ({
			action: select(actionsStore).getActions(shipId)[0] ?? null,
			draft: select(actionsStore).getDraft(),
		}),
		[shipId]
	);
	const [now, setNow] = useState(gameNow);
	const running = !!action && isActive(action);
	useEffect(() => {
		const update = () => {
			if (!document.hidden) {
				setNow(gameNow());
			}
		};
		update();
		const cadence = gameSpeed() > 1 ? 250 : 1000;
		const timer = setInterval(update, running ? cadence : 30000);
		document.addEventListener('visibilitychange', update);
		return () => {
			clearInterval(timer);
			document.removeEventListener('visibilitychange', update);
		};
	}, [running, action?.id, action?.deferred_until]);
	return { action, draft, active: running, now };
}

function CurrentWork() {
	const { action, draft, active, now } = useShipActivity();
	const summary = useSelect(
		(select) => {
			if (!draft && !active) {
				return null;
			}
			const nav = select(navStore);
			nav.getStarNodes();
			return activity(
				action,
				draft,
				[],
				(id) => {
					const node = nav.getNode(id);
					return node && 'title' in node ? node.title : 'Node ' + id;
				},
				now
			);
		},
		[draft, active, action, now]
	);
	if (!summary) {
		return (
			<Link to="/timeline" search={true}>
				Timeline ↗
			</Link>
		);
	}
	return (
		<Link to="/timeline" search={true}>
			<ActivitySummary
				title={summary.title}
				stamp={summary.stamp}
				tone={summary.tone}
			/>
		</Link>
	);
}

export function WorkFinished() {
	const { shipId } = useShip();
	const action = useSelect(
		(select) => select(actionsStore).getActions(shipId)[0] ?? null,
		[shipId]
	);
	const { getNode } = useSelect(navStore);
	const summary = activity(
		action,
		null,
		[],
		(id) => {
			const node = getNode(id);
			return node && 'title' in node ? node.title : 'Node ' + id;
		},
		gameNow()
	);
	return <FlightLink action={action} summary={summary} noticeOnly />;
}

function MapSystemRecords({
	nodeId,
	onDraft,
}: {
	nodeId: number;
	onDraft: () => void;
}) {
	const { ship } = useShip();
	const { action, draft, now } = useShipActivity();
	const local = ship.node_id === nodeId;
	const readout = local
		? activity(action, draft, [], String, now)
		: undefined;
	return (
		<SystemDiscoveries
			nodeId={nodeId}
			onDraft={onDraft}
			actionId={local ? action?.id : undefined}
			allowScans={local}
			instrument={readout?.instrument}
			progress={readout?.progress}
			paused={readout?.paused}
		/>
	);
}

export function Game() {
	useBridgeCommands();
	const path = useRouterState({ select: (state) => state.location.pathname });
	const session = useRef<MapSession>({});
	return (
		<MapContext.Provider value={session.current}>
			<SystemRecordsProvider
				renderRecords={(nodeId, onDraft, actionId) =>
					path === '/' ? (
						<MapSystemRecords nodeId={nodeId} onDraft={onDraft} />
					) : (
						<SystemDiscoveries
							nodeId={nodeId}
							actionId={actionId}
							onDraft={onDraft}
						/>
					)
				}
			>
				<GameShell
					controls={
						path !== '/' && (
							<>
								<Link to="/" search={true}>
									‹ Star map
								</Link>
								{gameSpeed() > 1 && (
									<Readout
										label={__('Game speed', 'helm')}
										value={gameSpeed()}
										unit="×"
										size="sm"
										tone="gold"
									/>
								)}
								<ShipLinks />
							</>
						)
					}
					notice={path !== '/timeline' && <CurrentWork />}
					notification={
						path !== '/' && path !== '/timeline' && <WorkFinished />
					}
				>
					<Suspense fallback={<p role="status">Loading…</p>}>
						<Outlet />
					</Suspense>
				</GameShell>
			</SystemRecordsProvider>
		</MapContext.Provider>
	);
}

export function Timeline() {
	const { shipId } = useShip();
	// Deep links skip the map. Star sync resets the edge graph, so resolve
	// stars first, then waypoints, before cards look up their target nodes.
	useSuspenseSelect((select) => select(navStore).getStarNodes(), []);
	useSuspenseSelect((select) => select(navStore).getUserEdges(), []);
	return (
		<div className="helm-timeline">
			<ShipLog shipId={shipId} />
		</div>
	);
}
export function Loadout() {
	const { shipId } = useShip();
	const busy = useSelect(
		(select) => {
			const latest = select(actionsStore).getActions(shipId)[0];
			return !!latest && isActive(latest);
		},
		[shipId]
	);
	return <LiveLoadout busy={busy} />;
}
