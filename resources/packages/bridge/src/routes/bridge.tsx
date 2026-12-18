/**
 * Bridge — astrometric viewport showing the real star map.
 *
 * Star data comes from the nav store, which handles datacore init,
 * sync, and queries behind its resolver. The bridge suspends until
 * the star map is ready, then renders.
 */
import {
	lazy,
	Suspense,
	useCallback,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { log } from '@helm/logger';
import { HelmError } from '@helm/errors';
import { useDispatch, useSelect, useSuspenseSelect } from '@wordpress/data';
import { store as navStore } from '@helm/nav';

import { Link } from '@tanstack/react-router';
import { useMapSession, useShipActivity } from './game';
import { FlightLink } from '../components/flight-link';
import { Button, Panel } from '@helm/ui';
import { calculateSystemReadouts, normalizePowerMode } from '@helm/formulas';
import { useShip, store as shipsStore } from '@helm/ships';
import { isJump, isScanRoute } from '@helm/actions';
import { useNavigationEdges } from '@helm/astrometric/navigation';
import type {
	NavigationTargetSelectEvent,
	Position3D,
	Route,
	WaypointNode,
} from '@helm/astrometric';
import { ViewportConfig } from '../components/viewport-config';
import {
	AstrometricMenu,
	systemViewLabel,
} from '../components/astrometric-menu';
import { useSystemRecords } from '@helm/shell';
import { useBridgeViewportPreferences } from '../hooks/use-bridge-viewport-preferences';

import { activity } from '../components/activity';
import { ShipLinks } from '../components/ship-systems-card';
import { DriveHistory } from '../components/drive-history';
import './bridge.css';

const Sky = lazy(() =>
	import('@helm/astrometric/sky').then((m) => ({ default: m.Sky }))
);
const STAR_SIZE_MULTIPLIER: Record<string, number> = {
	sm: 0.5,
	md: 1,
	lg: 1.5,
};

function distance3D(
	a: { x: number; y: number; z: number },
	b: { x: number; y: number; z: number }
): number {
	const dx = a.x - b.x;
	const dy = a.y - b.y;
	const dz = a.z - b.z;
	return Math.sqrt(dx * dx + dy * dy + dz * dz);
}

export function BridgePage() {
	const { shipId, ship } = useShip();
	const { action, draft, active, now } = useShipActivity();
	const currentNodeId =
		action && isJump(action)
			? action.result?.current_node_id ?? ship.node_id
			: ship.node_id;
	const session = useMapSession();
	const samePosition = session.nodeId === currentNodeId;
	const records = useSystemRecords();
	const stats = useSelect(
		(select) => select(shipsStore).getSystemStats(shipId),
		[shipId]
	);
	const jumpRange = calculateSystemReadouts(
		stats,
		normalizePowerMode(ship.power_mode)
	).driveRange;

	const allStars = useSuspenseSelect(
		(select) => select(navStore).getStarNodes(),
		[]
	);

	const [targetSelectEvent, setTargetSelectEvent] =
		useState<NavigationTargetSelectEvent | null>(
			samePosition ? session.selection ?? null : null
		);
	useEffect(() => {
		session.selection = targetSelectEvent;
	}, [targetSelectEvent, session]);
	const {
		preferences: viewportPreferences,
		setDisplay,
		setStarSize,
		setJumpRangeOnly,
		setShowRoutes,
		setShowLabels,
	} = useBridgeViewportPreferences();
	const { starSize, jumpRangeOnly, showRoutes, showLabels } =
		viewportPreferences;

	const selectedTarget = targetSelectEvent?.target ?? null;

	const {
		routes: navigationRoutes,
		overlays: navigationRouteOverlays,
		nodes: navigationRouteNodes,
	} = useNavigationEdges(shipId);

	const routeNodePositions = useMemo(() => {
		const positions = new Map<number, Position3D>();
		for (const star of allStars) {
			positions.set(star.node_id, { x: star.x, y: star.y, z: star.z });
		}
		for (const node of navigationRouteNodes) {
			positions.set(node.id, { x: node.x, y: node.y, z: node.z });
		}
		return positions;
	}, [allStars, navigationRouteNodes]);

	const { ensureRouteNodes } = useDispatch(navStore);
	useEffect(() => {
		const ids = currentNodeId === null ? [] : [currentNodeId];
		if (active && action && isScanRoute(action)) {
			ids.push(
				action.params.source_node_id,
				action.params.target_node_id,
				...(action.result?.path ?? [])
			);
		}
		const missing = ids.filter((id) => !routeNodePositions.has(id));
		if (missing.length) {
			ensureRouteNodes(missing).catch((cause) => {
				log.error('nav.route_nodes_failed', {
					error: HelmError.from(cause),
				});
			});
		}
	}, [currentNodeId, active, action, routeNodePositions, ensureRouteNodes]);

	const handleTargetSelect = useCallback(
		(event: NavigationTargetSelectEvent | null) => {
			setTargetSelectEvent(event);
		},
		[]
	);

	const stars = useMemo(() => {
		if (!jumpRangeOnly || currentNodeId === null) {
			return allStars;
		}
		const origin = routeNodePositions.get(currentNodeId);
		if (!origin) {
			return allStars;
		}
		const endpoints = new Set(
			navigationRouteOverlays.flatMap((edge) => [edge.from, edge.to])
		);
		return allStars.filter(
			(star) =>
				endpoints.has(star.node_id) ||
				distance3D(star, origin) <= jumpRange
		);
	}, [
		allStars,
		currentNodeId,
		jumpRangeOnly,
		jumpRange,
		routeNodePositions,
		navigationRouteOverlays,
	]);
	const byNode = useMemo(
		() => new Map(allStars.map((star) => [star.node_id, star])),
		[allStars]
	);
	const here = currentNodeId !== null ? byNode.get(currentNodeId) : undefined;
	const name = (id: number) => byNode.get(id)?.title ?? 'Waypoint #' + id;
	const readout = activity(action, draft, navigationRouteOverlays, name, now);
	const local = !!here && records?.systemNodeId === here.node_id;
	const setSystem = useCallback(
		(open: boolean) => {
			if (open && here) {
				records?.openSystem(here.node_id, here.title);
			} else {
				records?.closeSystem();
			}
		},
		[records, here]
	);
	useEffect(() => {
		if (
			session.nodeId === currentNodeId &&
			session.actionId === action?.id
		) {
			return;
		}
		session.nodeId = currentNodeId;
		session.actionId = action?.id;
		session.selection = null;
		session.camera = undefined;
		setTargetSelectEvent(null);
	}, [action?.id, currentNodeId, session]);
	const target = readout.target ? byNode.get(readout.target) : null;
	const routes: Route[] = useMemo(
		() => (showRoutes ? navigationRoutes : []),
		[navigationRoutes, showRoutes]
	);

	const waypointNodes: WaypointNode[] = useMemo(() => {
		const knownNodeIds = new Set<number>(
			navigationRouteOverlays.flatMap((edge) => [edge.from, edge.to])
		);
		if (currentNodeId !== null) {
			knownNodeIds.add(currentNodeId);
		}
		for (const route of routes) {
			knownNodeIds.add(route.from);
			knownNodeIds.add(route.to);
		}

		return navigationRouteNodes
			.filter(
				(node) => node.type === 'waypoint' && knownNodeIds.has(node.id)
			)
			.map((node) => ({
				nodeId: node.id,
				label: `Waypoint #${node.id}`,
				x: node.x,
				y: node.y,
				z: node.z,
			}));
	}, [navigationRouteNodes, routes, currentNodeId, navigationRouteOverlays]);

	const selectedDistance = useMemo(() => {
		if (!selectedTarget) {
			return null;
		}

		if (currentNodeId === null) {
			return null;
		}

		const currentPosition =
			routeNodePositions.get(currentNodeId) ??
			allStars.find((s) => s.node_id === currentNodeId) ??
			null;

		if (!currentPosition) {
			return null;
		}

		return distance3D(currentPosition, selectedTarget);
	}, [allStars, currentNodeId, routeNodePositions, selectedTarget]);

	const sizeMultiplier = STAR_SIZE_MULTIPLIER[starSize] ?? 1;
	const handleAstrometricMenuClose = useCallback(() => {
		setTargetSelectEvent(null);
	}, []);

	return (
		<Panel variant="inset" padding="none" className="helm-bridge__viewport">
			<ViewportConfig
				display={viewportPreferences.display}
				onDisplayChange={setDisplay}
				starSize={starSize}
				onStarSizeChange={setStarSize}
				jumpRangeOnly={jumpRangeOnly}
				onJumpRangeOnlyChange={setJumpRangeOnly}
				showRoutes={showRoutes}
				onShowRoutesChange={setShowRoutes}
				showLabels={showLabels}
				onShowLabelsChange={setShowLabels}
			/>
			<Suspense fallback={null}>
				<Sky
					session={session}
					display={viewportPreferences.display}
					instrument={readout.instrument}
					paused={readout.paused}
					key={shipId}
					local={local}
					systemLabel={systemViewLabel}
					onLocal={setSystem}
					liveJump={action && isJump(action) ? action.id : undefined}
					progress={readout.progress}
					stars={stars}
					waypoints={waypointNodes}
					routes={routes}
					routeOverlays={navigationRouteOverlays}
					currentNodeId={currentNodeId}
					selectedTargetNodeId={selectedTarget?.nodeId ?? null}
					onTargetSelect={handleTargetSelect}
					starScale={sizeMultiplier}
					showLabels={showLabels}
					selectedTargetOverlay={
						targetSelectEvent && currentNodeId !== null ? (
							<AstrometricMenu
								shipId={shipId}
								target={targetSelectEvent.target}
								currentNodeId={currentNodeId}
								selectedDistance={
									selectedDistance ??
									targetSelectEvent.distance
								}
								hasActiveAction={active || !!draft}
								onClose={handleAstrometricMenuClose}
							/>
						) : undefined
					}
				>
					<div className="helm-sky-heading">
						<small>
							{local ? systemViewLabel : 'Astrometrics · LY'}
						</small>
						<strong>
							{currentNodeId === null
								? 'No fix'
								: name(currentNodeId)}
						</strong>
						<span>
							{active && action?.type === 'jump'
								? 'Holding position'
								: 'Ship location'}
							{here?.spectral_class
								? ' · ' + here.spectral_class
								: ''}
						</span>
					</div>
					<DriveHistory
						session={session}
						key={shipId}
						shipId={shipId}
						name={name}
						now={now}
					/>
					<ShipLinks />
					{action || draft || !local ? (
						<div className="helm-sky-action">
							<FlightLink
								action={action}
								draft={draft}
								summary={readout}
							/>
							{!draft && target && !active && !local && (
								<Button
									size="sm"
									onClick={() =>
										handleTargetSelect({
											target: {
												...target,
												label: target.title,
												nodeId: target.node_id,
												kind: 'star',
												star: target,
											},
											distance: 0,
											screenPosition: {
												x: 0,
												y: 0,
											},
										})
									}
								>
									Target
								</Button>
							)}
							{!draft && !target && here && !active && !local && (
								<Button
									size="sm"
									onClick={() => setSystem(true)}
								>
									Inspect
								</Button>
							)}
						</div>
					) : (
						<Link
							className="helm-sky-action"
							to="/timeline"
							search={true}
						>
							Timeline ↗
						</Link>
					)}
				</Sky>
			</Suspense>
		</Panel>
	);
}
