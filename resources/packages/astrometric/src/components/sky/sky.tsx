import { useCallback, useLayoutEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import type { NavigationTarget, StarFieldProps } from '../../types';
import { ActionRing, type ShipRing } from '@helm/ui';
import { Quaternion } from 'three/src/math/Quaternion.js';
import { alignment, createMeridian, routeBearing } from './rings';
import { activeTarget } from './routes';
import { renderer } from './render';
import { starTarget } from './catalog';
import type { SkyScene } from './render';
import {
	clamp,
	frame,
	sight,
	home,
	interpolate,
	nearby,
	orbit,
	perspective,
} from './perspective';
import { observeCanvas, wheelFactor } from './canvas';
import type { Hit, Point, View } from './perspective';
import './sky.css';

export interface SkyCamera {
	nodeId: number | null;
	view: View;
	last?: View;
	manual: boolean;
	detached: boolean;
	framedDestination?: number;
}

interface SkyProps
	extends Pick<
		StarFieldProps,
		| 'stars'
		| 'waypoints'
		| 'currentNodeId'
		| 'selectedTargetNodeId'
		| 'routes'
		| 'routeOverlays'
		| 'showLabels'
		| 'starScale'
		| 'onTargetSelect'
		| 'selectedTargetOverlay'
	> {
	display: string;
	session?: { camera?: SkyCamera };

	progress: number;
	instrument?: ShipRing;
	paused?: boolean;
	local: boolean;
	systemLabel?: string;
	onLocal: (local: boolean) => void;
	liveJump?: number;
	children?: ReactNode;
}
interface Flight {
	start: View;
	end: View;
	at: number;
	from?: number;
}

export function Sky({
	session,
	display,

	stars,
	waypoints = [],
	currentNodeId: current = null,

	selectedTargetNodeId,
	routes = [],
	routeOverlays: overlays = [],
	showLabels = false,
	starScale = 1,
	instrument,
	paused,
	progress,
	local,
	systemLabel,
	onLocal,
	liveJump,
	children,
	onTargetSelect,
	selectedTargetOverlay,
}: SkyProps) {
	const lcars = display === 'lcars';
	const shipDial = useRef<HTMLDivElement>(null);
	const targetDial = useRef<HTMLDivElement>(null);
	const menu = useRef<HTMLDivElement>(null);
	const canvas = useRef<HTMLCanvasElement>(null);
	const nodes = useMemo<NavigationTarget[]>(
		() => [
			...stars.map(starTarget),
			...waypoints.map((p) => ({ ...p, kind: 'waypoint' as const })),
		],
		[stars, waypoints]
	);
	const index = useMemo(
		() => new Map(nodes.map((n) => [n.nodeId, n])),
		[nodes]
	);
	const ship = current === null ? undefined : index.get(current);
	const selected = selectedTargetNodeId ?? null;
	// Only phase lock changes the painted line. Keep the precise clock
	// in the SVG and redraw the catalog at whole-percent crossings.
	const lineProgress =
		instrument === 'jump' ? Math.floor(progress * 100) / 100 : 0;
	const scene = useMemo<SkyScene>(
		() => ({
			lcars,
			classic: display === 'classic',
			nodes,
			selected,
			current,
			routes,
			overlays,
			instrument,
			target: activeTarget(instrument, overlays),
			progress: lineProgress,
			local,
			labels: showLabels,
			size: starScale,
		}),
		[
			display,
			lcars,
			nodes,
			selected,
			current,
			routes,
			overlays,
			instrument,
			lineProgress,
			local,
			showLabels,
			starScale,
		]
	);
	// The ship can advance to another leg while a different route is open.
	const camera =
		session?.camera?.nodeId === current ? session.camera : undefined;
	const view = useRef(camera?.view ?? home(ship ?? { x: 0, y: 0, z: 0 }));
	const redraw = useRef(() => {});
	const tilt = useRef(new Quaternion());
	const [framedDestination, setFramedDestination] = useState<
		number | undefined
	>(camera?.framedDestination);
	const destination = overlays.at(-1)?.to;
	const fix =
		selected ??
		(framedDestination === destination
			? routeBearing(overlays, current)
			: undefined);
	const aligned = useMemo(
		() => alignment(ship, fix === undefined ? undefined : index.get(fix)),
		[ship, fix, index]
	);
	const rotation = useRef<{
		start: Quaternion;
		end: Quaternion;
		at: number;
	}>();
	useLayoutEffect(() => {
		if (
			tilt.current.angleTo(aligned) < 0.00001 ||
			document.hidden ||
			window.matchMedia('(prefers-reduced-motion: reduce)').matches
		) {
			tilt.current.copy(aligned);
			rotation.current = undefined;
		} else {
			rotation.current = {
				start: tilt.current.clone(),
				end: aligned,
				at: performance.now(),
			};
		}
		redraw.current();
	}, [aligned]);
	const latest = useRef(scene);
	const last = useRef<View | undefined>(camera?.last);
	const flight = useRef<Flight>();
	// Only an explicit route overview or pan releases the ship pivot.
	const detached = useRef(camera?.detached ?? false);
	const manual = useRef(camera?.manual ?? false);
	useLayoutEffect(
		() => () => {
			if (session) {
				session.camera = {
					nodeId: latest.current.current,
					view: flight.current?.end ?? view.current,
					last: last.current,
					manual: manual.current,
					detached: detached.current,
					framedDestination,
				};
			}
		},
		[session, framedDestination]
	);
	const hits = useRef<Hit[]>([]);

	const [choices, setChoices] = useState<NavigationTarget[]>([]);
	const [query, setQuery] = useState<string | null>(null);
	const [hover, setHover] = useState<Hit>();
	const search = useRef<HTMLInputElement>(null);
	const pointers = useRef(new Map<number, Point>());
	const click = useRef<Point>();
	const previous = useRef({
		current,
		local,
		liveJump,
		ship,
		targetId: undefined as number | undefined,
	});
	const path = useMemo(() => {
		const ids = new Set(overlays.flatMap((o) => [o.from, o.to]));
		return Array.from(ids)
			.map((id) => index.get(id))
			.filter((p): p is NavigationTarget => !!p);
	}, [overlays, index]);

	function fly(end: View, from?: number) {
		if (
			document.hidden ||
			window.matchMedia('(prefers-reduced-motion: reduce)').matches
		) {
			flight.current = undefined;
			view.current = end;
		} else {
			flight.current = {
				start: { ...view.current },
				end,
				at: performance.now(),
				from,
			};
		}
		redraw.current();
	}
	function frameRoute() {
		const el = canvas.current;
		if (!el || !path.length) {
			return;
		}
		close();
		setFramedDestination(destination);
		manual.current = true;
		detached.current = true;
		const end = frame(path, el.clientWidth / el.clientHeight);
		if (local) {
			last.current = end;
			onLocal(false);
		} else {
			fly(end);
		}
	}
	function returnHome() {
		close();
		manual.current = true;
		detached.current = false;
		if (ship) {
			if (local) {
				last.current = home(ship);
				onLocal(false);
			} else {
				fly(home(ship));
			}
		}
	}
	const takeControl = useCallback(() => {
		manual.current = true;
		if (!detached.current && flight.current) {
			const { x, y, z } = flight.current.end;
			Object.assign(view.current, { x, y, z });
		}
		flight.current = undefined;
	}, []);
	const zoom = useCallback(
		(factor: number) => {
			// Trackpad events can outpace animation frames. Accumulate every
			// delta immediately and let requestAnimationFrame coalesce paints.
			setHover(undefined);
			const v = view.current;
			const distance = clamp(v.distance * factor, 0.24, 128);
			if (distance === v.distance) {
				return;
			}
			takeControl();
			v.distance = distance;
			redraw.current();
		},
		[takeControl]
	);
	useLayoutEffect(() => {
		const el = canvas.current!;
		const ctx = el.getContext('2d')!;
		const draw = renderer(ctx);
		const meridian = createMeridian();
		const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
		let raf = 0;
		const request = () => {
			if (!raf && !document.hidden) {
				raf = requestAnimationFrame(paint);
			}
		};
		function paint(now: number) {
			raf = 0;
			if (document.hidden) {
				return;
			}
			const animation = flight.current;
			let fold;
			if (animation) {
				const t = clamp((now - animation.at) / 850, 0, 1);
				view.current = interpolate(animation.start, animation.end, t);
				if (animation.from !== undefined) {
					fold = { from: animation.from, t };
				}
				if (t < 1) {
					request();
				} else {
					flight.current = undefined;
				}
			}
			const turn = rotation.current;
			if (turn) {
				const t = clamp((now - turn.at) / 560, 0, 1);
				tilt.current.slerpQuaternions(
					turn.start,
					turn.end,
					t * t * (3 - 2 * t)
				);
				if (t < 1) {
					request();
				} else {
					rotation.current = undefined;
				}
			}
			const meridians = meridian(
				view.current.distance,
				el.clientWidth / Math.max(1, el.clientHeight),
				now,
				reduced.matches || latest.current.local
			);
			if (meridians.length > 1) {
				request();
			}
			const chart = draw(
				latest.current,
				view.current,
				tilt.current,
				meridians,
				fold
			);
			hits.current = chart.visible;
			const { ship: at, target, showInstruments } = chart;
			const angle =
				at && target ? Math.atan2(target.y - at.y, target.x - at.x) : 0;
			function place(
				dial: HTMLDivElement | null,
				hit?: Hit | null,
				orientation = 0
			) {
				if (!dial) {
					return;
				}
				dial.hidden =
					!showInstruments || !hit || !chart.visible.includes(hit);
				if (dial.hidden || !hit) {
					return;
				}
				const size =
					dial === targetDial.current
						? Math.max(34, (hit.radius + 7) * 2.8)
						: Math.round((hit.radius + 17) * 2);
				dial.style.width = size + 'px';
				dial.style.transform = `translate(${hit.x - size / 2}px,${
					hit.y - size / 2
				}px) rotate(${orientation}rad)`;
			}
			place(shipDial.current, at, angle);
			place(targetDial.current, target);
			const anchor = menu.current;
			if (anchor) {
				const point = hits.current.find(
					(hit) => hit.node.nodeId === latest.current.selected
				);
				const width = el.clientWidth,
					height = el.clientHeight;
				const mw = anchor.offsetWidth,
					mh = anchor.offsetHeight;
				if (!point) {
					anchor.style.visibility = 'hidden';
					return;
				}
				anchor.style.visibility = 'visible';
				const { x, y } = point;
				const offset = 28 + point.radius;
				const right = x + offset + mw < width - 10;
				const left = x - offset - mw > 10;
				const above = y + mh + 20 > height - 105;
				const horizontal = right || left;
				let px = x - mw / 2;
				if (horizontal) {
					px = right ? x + offset : x - offset - mw;
				}
				const dy = horizontal ? 12 : offset + 10;
				let py = above ? y - dy - mh : y + dy;
				const origin = hits.current.find(
					(hit) => hit.node.nodeId === latest.current.current
				);
				if (origin && origin.x > px - 65 && origin.x < px + mw + 65) {
					const gap = origin.radius + 56;
					if (py < origin.y + gap && py + mh > origin.y - gap) {
						py = above ? origin.y - gap - mh : origin.y + gap;
					}
				}
				anchor.style.transform =
					'translate(' +
					Math.round(clamp(px, 8, width - mw - 8)) +
					'px,' +
					Math.round(clamp(py, 58, height - mh - 12)) +
					'px)';
			}
		}
		redraw.current = request;
		const resize = observeCanvas(ctx, el, request);
		function visibility() {
			el.parentElement?.toggleAttribute(
				'data-suspended',
				document.hidden
			);
			if (document.hidden) {
				if (raf) {
					cancelAnimationFrame(raf);
				}
				raf = 0;
				if (rotation.current) {
					tilt.current.copy(rotation.current.end);
					rotation.current = undefined;
				}
				if (flight.current) {
					view.current = flight.current.end;
				}
				flight.current = undefined;
			} else {
				request();
			}
		}
		function wheel(e: WheelEvent) {
			e.preventDefault();
			if (latest.current.local) {
				return;
			}
			zoom(wheelFactor(e));
		}
		// The pointer handler can open a list under the finger. Suppress
		// the follow-up compatibility click so it cannot choose a second star.
		const touchEnd = (event: TouchEvent) => {
			if (event.cancelable) {
				event.preventDefault();
			}
		};
		el.addEventListener('touchend', touchEnd, { passive: false });
		el.addEventListener('wheel', wheel, { passive: false });
		document.addEventListener('visibilitychange', visibility);
		visibility();
		return () => {
			resize.disconnect();
			cancelAnimationFrame(raf);
			document.removeEventListener('visibilitychange', visibility);
			el.removeEventListener('wheel', wheel);
			el.removeEventListener('touchend', touchEnd);
		};
	}, [zoom]);
	useLayoutEffect(() => {
		latest.current = scene;
		const old = previous.current;
		const targetId = scene.target?.nodeId;
		const target = targetId === undefined ? undefined : index.get(targetId);
		previous.current = {
			current,
			local,
			liveJump,
			ship,
			targetId: target?.nodeId,
		};
		// Keep the active leg in view as the route bends. A pilot's manual
		// orbit, pan, zoom or route overview always takes priority.
		const el = canvas.current!;
		const moved = current !== old.current;
		const automatic =
			ship &&
			target &&
			!manual.current &&
			!local &&
			(moved || !old.ship || old.targetId !== targetId)
				? sight(ship, target, el.clientWidth / el.clientHeight)
				: undefined;
		if (local && ship && !old.local) {
			last.current = flight.current?.end ?? view.current;
			fly({
				...home(ship),
				distance: 1.1,
				yaw: view.current.yaw,
				pitch: view.current.pitch,
			});
		} else if (!local && old.local && !moved && last.current) {
			fly(last.current);
		} else if (ship && (!old.ship || moved)) {
			// A reconnect can skip multiple legs. Never fold across the gap.
			const confirmed =
				liveJump !== undefined &&
				old.liveJump === liveJump &&
				old.targetId === current &&
				moved;
			const base =
				old.local && last.current ? last.current : view.current;
			const end =
				automatic ??
				(detached.current
					? { ...base }
					: { ...base, x: ship.x, y: ship.y, z: ship.z });
			if (confirmed) {
				fly(end, old.current ?? undefined);
			} else {
				flight.current = undefined;
				view.current = end;
			}
		} else if (automatic) {
			flight.current = undefined;
			view.current = automatic;
		}
		redraw.current();
	}, [scene, current, local, liveJump, ship, index]);

	function move(dx: number, dy: number, pan: boolean) {
		takeControl();
		const v = view.current,
			el = canvas.current!;
		if (pan) {
			detached.current = true;
			perspective(v, el.clientWidth, el.clientHeight).pan(dx, dy);
		} else {
			orbit(v, dx, dy);
		}
		redraw.current();
	}
	function close() {
		setFramedDestination(undefined);
		setQuery(null);
		setChoices([]);
		setHover(undefined);
		onTargetSelect?.(null);
	}
	function select(target: NavigationTarget, focus = false) {
		setQuery(null);
		setChoices([]);
		setHover(undefined);
		const distance = ship
			? Math.hypot(
					ship.x - target.x,
					ship.y - target.y,
					ship.z - target.z
			  )
			: 0;
		onTargetSelect?.({ target, distance, screenPosition: { x: 0, y: 0 } });
		if (focus && ship) {
			search.current?.blur();
			manual.current = true;
			const el = canvas.current!;
			detached.current = false;
			fly(sight(ship, target, el.clientWidth / el.clientHeight));
		}
	}
	useLayoutEffect(() => {
		// A target opened from the readout can be outside the current view.
		if (
			selected !== null &&
			ship &&
			!local &&
			!flight.current &&
			!hits.current.some((h) => h.node.nodeId === selected)
		) {
			const target = index.get(selected);
			const el = canvas.current!;
			if (target) {
				detached.current = false;
				fly(sight(ship, target, el.clientWidth / el.clientHeight));
			}
		}
		const anchor = menu.current;
		if (!anchor) {
			return;
		}
		const observer = new ResizeObserver(() => redraw.current());
		observer.observe(anchor);
		return () => observer.disconnect();
	}, [selected, local, index, ship]);
	const matches =
		query === null
			? choices
			: nodes.filter(
					(n) =>
						n.label
							.toLowerCase()
							.includes(query.trim().toLowerCase()) ||
						n.star?.catalog_id
							?.toLowerCase()
							.includes(query.trim().toLowerCase())
			  );
	const controls = (
		<>
			<button onClick={returnHome} title="Return to ship (Home)">
				Ship
			</button>
			{!!path.length && (
				<button onClick={frameRoute} title="Frame route (R)">
					Route
				</button>
			)}
			{ship?.star && (
				<button
					aria-haspopup={systemLabel ? 'dialog' : undefined}
					aria-expanded={local}
					onClick={() => {
						close();
						onLocal(!local);
					}}
				>
					{systemLabel ?? (local ? 'Back · LY' : 'System · AU')}
				</button>
			)}
			{!local && (
				<input
					type="search"
					aria-label="Find star or waypoint"
					ref={search}
					placeholder="Find star"
					value={query ?? ''}
					onFocus={() => {
						close();
						setQuery('');
					}}
					onChange={(e) => setQuery(e.target.value)}
					onKeyDown={(e) => {
						if (e.key === 'Escape') {
							close();
							canvas.current?.focus();
						}
						if (e.key === 'Enter' && matches[0]) {
							select(matches[0], true);
						}
					}}
				/>
			)}
		</>
	);
	return (
		<div className={lcars ? 'helm-sky is-lcars' : 'helm-sky'}>
			<canvas
				ref={canvas}
				tabIndex={0}
				aria-label="Starmap. Arrows orbit, Shift and arrows pan, plus and minus zoom, Home returns to ship, R frames route, slash finds a star."
				onContextMenu={(e) => e.preventDefault()}
				onKeyDown={(e) => {
					const delta: Record<string, number[]> = {
						ArrowLeft: [-24, 0],
						ArrowRight: [24, 0],
						ArrowUp: [0, -24],
						ArrowDown: [0, 24],
					};
					if (e.key === 'Escape') {
						close();
						onLocal(false);
					} else if (e.key === 'Home') {
						returnHome();
					} else if (!local && delta[e.key]) {
						move(delta[e.key][0], delta[e.key][1], e.shiftKey);
					} else if (!local && ['+', '=', '-'].includes(e.key)) {
						zoom(e.key === '-' ? 1.22 : 0.82);
					} else if (e.key === 'r') {
						frameRoute();
					} else if (e.key === '/') {
						search.current?.focus();
					} else {
						return;
					}
					e.preventDefault();
				}}
				onPointerDown={(e) => {
					e.currentTarget.setPointerCapture(e.pointerId);
					const p = { x: e.clientX, y: e.clientY };
					pointers.current.set(e.pointerId, p);
					click.current = pointers.current.size === 1 ? p : undefined;
					setHover(undefined);
				}}
				onPointerMove={(e) => {
					if (local) {
						return;
					}
					const map = pointers.current;
					const p = { x: e.clientX, y: e.clientY };
					const a = map.get(e.pointerId);
					if (!a) {
						const box = e.currentTarget.getBoundingClientRect();
						if (e.pointerType === 'mouse') {
							setHover(
								nearby(hits.current, {
									x: p.x - box.left,
									y: p.y - box.top,
								})[0]
							);
						}
						return;
					}
					const start = click.current;
					if (start && Math.hypot(start.x - p.x, start.y - p.y) < 5) {
						return;
					}
					click.current = undefined;
					const other = [...map].find(
						([id]) => id !== e.pointerId
					)?.[1];
					if (other) {
						const before = Math.hypot(other.x - a.x, other.y - a.y);
						zoom(
							clamp(
								before /
									Math.max(
										1,
										Math.hypot(other.x - p.x, other.y - p.y)
									),
								0.6,
								1.6
							)
						);
						move((p.x - a.x) / 2, (p.y - a.y) / 2, true);
					} else {
						move(
							p.x - a.x,
							p.y - a.y,
							e.shiftKey || e.buttons === 2
						);
					}
					map.set(e.pointerId, p);
				}}
				onPointerLeave={() => setHover(undefined)}
				onPointerCancel={(e) => {
					pointers.current.delete(e.pointerId);
					click.current = undefined;
				}}
				onPointerUp={(e) => {
					pointers.current.delete(e.pointerId);
					if (!click.current || local) {
						return;
					}
					click.current = undefined;
					const box = e.currentTarget.getBoundingClientRect();
					const group = nearby(
						hits.current,
						{ x: e.clientX - box.left, y: e.clientY - box.top },
						e.pointerType === 'touch'
					);
					close();
					if (
						group.length === 1 &&
						group[0].node.nodeId !== selected
					) {
						select(group[0].node);
					}
					if (group.length > 1) {
						setChoices(group.map((hit) => hit.node));
					}
				}}
			/>
			{!local && instrument && (
				<div className="helm-sky-instrument" ref={shipDial}>
					<ActionRing
						kind={instrument}
						paused={paused}
						progress={progress}
					/>
				</div>
			)}
			{!local && scene.target && (
				<div className="helm-sky-instrument" ref={targetDial}>
					<ActionRing
						kind={scene.target.kind}
						paused={paused}
						progress={progress}
					/>
				</div>
			)}
			<div className="helm-sky-tools">{controls}</div>
			{(query !== null || choices.length > 0) && (
				<div className="helm-sky-list">
					<button onClick={close}>
						{query === null ? 'Close group' : 'Close search'} ×
					</button>
					{!matches.length && <span>No matches</span>}
					{matches
						.slice(0, query === null ? matches.length : 50)
						.map((n) => (
							<button
								key={n.nodeId}
								onClick={() => select(n, query !== null)}
							>
								{n.label}
								<small>
									{ship
										? Math.hypot(
												n.x - ship.x,
												n.y - ship.y,
												n.z - ship.z
										  ).toFixed(2) + ' LY'
										: ''}
								</small>
							</button>
						))}
				</div>
			)}
			{hover &&
				!local &&
				!selectedTargetOverlay &&
				!choices.length &&
				query === null && (
					<span
						className="helm-sky-hover"
						style={{
							left: Math.min(
								hover.x + 12,
								(canvas.current?.clientWidth ?? 0) - 160
							),
							top: Math.max(2, hover.y - 28),
						}}
					>
						{hover.node.label}
					</span>
				)}
			{!local && selectedTargetOverlay && (
				<div ref={menu} className="helm-sky-menu">
					{selectedTargetOverlay}
				</div>
			)}
			{children}
		</div>
	);
}
