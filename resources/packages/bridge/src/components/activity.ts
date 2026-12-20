import { gameSpeed, realSeconds } from '@helm/core';
import { explorationDisplay } from '@helm/shell';
import { formatTime, type LcarsTone, type ShipRing } from '@helm/ui';
import {
	actionTimestamp as time,
	formatChance,
	getScanRoute,
	getScanSweep,
	surveyCoverage,
	systemFindCounts,
	isActive,
	isJump,
	isScanRoute,
	type DraftAction,
	type ShipAction,
} from '@helm/actions';
import type { RouteOverlay } from '@helm/astrometric';

export function age(when: string, now: number) {
	const minutes = Math.max(0, Math.floor((now - time(when)) / 60000));
	if (!Number.isFinite(minutes)) {
		return '';
	}
	if (!minutes) {
		return 'Just now';
	}
	if (minutes < 60) {
		return minutes + ' min ago';
	}
	if (minutes < 1440) {
		return Math.floor(minutes / 60) + ' h ago';
	}
	return Math.floor(minutes / 1440) + ' d ago';
}

function wait(seconds: number) {
	return gameSpeed() > 1
		? formatTime(realSeconds(seconds)) + ' real'
		: formatTime(seconds);
}

const fraction = (value: number) => Math.min(1, Math.max(0, value));

export function instrumentKind(
	action: ShipAction | null,
	draft: DraftAction | null
): ShipRing | undefined {
	if (!action || draft || !isActive(action)) {
		return undefined;
	}
	return actionKind(action);
}

export function actionKind(
	action: ShipAction | DraftAction | null
): ShipRing | undefined {
	switch (action?.type) {
		case 'jump':
		case 'mine':
		case 'salvage':
			return action.type;
		case 'scan_route':
			return 'transmit';
		case 'survey': {
			const focus = (action as ShipAction<'survey'>).params.focus;
			return explorationDisplay('survey', focus).kind;
		}
	}
}

export function activity(
	action: ShipAction | null,
	draft: DraftAction | null,
	overlays: RouteOverlay[],
	name: (node: number) => string,
	now: number
) {
	let title = 'Ready to explore';
	let detail = 'Choose a star to chart a route';
	let tone: LcarsTone = 'gold';
	let progress = 0;
	let check: number | undefined;
	let sweep: number | undefined;
	let target: number | undefined;
	let stamp = '';
	if (draft) {
		title = draft.type;
		if (
			draft.type === 'survey' ||
			draft.type === 'mine' ||
			draft.type === 'salvage'
		) {
			({ title, tone } = explorationDisplay(
				draft.type,
				(draft as DraftAction<'survey'>).params.focus
			));
		}
		if (isJump(draft) || isScanRoute(draft)) {
			const label = isJump(draft) ? 'Jump' : 'Route scan';
			title = label + ' · ' + name(draft.params.target_node_id);
			if (isJump(draft)) {
				tone = 'sky';
				const legs = draft.params.route.length;
				detail = legs + (legs === 1 ? ' leg' : ' legs');
			} else {
				tone = 'lilac';
				detail = (draft.params.intensity ?? 'normal') + ' intensity';
			}
		} else if (
			'node_id' in draft.params &&
			typeof draft.params.node_id === 'number'
		) {
			detail = name(draft.params.node_id);
		}
		return {
			title,
			detail,
			tone,
			stamp: 'Draft',
			progress,
			target,
		};
	}
	if (!action) {
		return { title, detail, tone, stamp, progress, target };
	}
	const active = isActive(action);
	const failed = action.status === 'failed';
	const due = action.deferred_until ? time(action.deferred_until) : 0;
	const remaining = Math.ceil((due - now) / 1000);
	stamp = age(action.updated_at, now);
	if (active) {
		stamp =
			remaining > 0
				? 'Next update · ' + wait(remaining)
				: 'Awaiting update';
	}
	if (isJump(action)) {
		tone = 'sky';
		const phases = action.result?.phases ?? [];
		const next = overlays[phases.length]?.to;
		const start = time(
			phases.at(-1)?.due_at ??
				phases.at(-1)?.completed_at ??
				action.created_at
		);
		progress = due > start ? fraction((now - start) / (due - start)) : 0;
		const count = action.params.route.length;
		if (active) {
			title = 'Phase lock · Leg ' + (phases.length + 1) + ' / ' + count;
			detail =
				next === undefined
					? 'Waiting for route data'
					: 'Aligning with ' + name(next);
		} else {
			if (action.status === 'partial') {
				title = 'Jump interrupted';
			} else if (failed) {
				title = 'Jump failed · Leg ' + (phases.length + 1);
			} else {
				title =
					'Arrived at ' +
					name(
						action.result?.current_node_id ??
							action.params.target_node_id
					);
			}
			detail = phases.length + ' / ' + count + ' legs complete';
			if (failed || action.status === 'partial') {
				target = action.params.target_node_id;
			} else {
				detail += ' · Inspect the system';
			}
		}
	} else if (isScanRoute(action)) {
		tone = 'lilac';
		const scan = action.result?.progress;
		const { legs: count, confirmed: reached } = getScanRoute(action);
		target = action.params.target_node_id;
		let heading = reached ? 'Route confirmed' : 'No route found';
		if (active) {
			heading = 'Route scan';
		}
		if (failed) {
			heading = 'Scan failed';
		}
		if (
			action.status === 'partial' ||
			(!active && !failed && !reached && count > 0)
		) {
			heading = 'Partial route';
		}
		if (!active && scan?.stop_reason === 'player_stopped') {
			heading = 'Scan stopped';
		}
		title = heading + ' · ' + name(target);
		detail = count + ' confirmed ' + (count === 1 ? 'leg' : 'legs');
		if (scan?.missed_sweeps) {
			detail +=
				' · ' +
				scan.missed_sweeps +
				(scan.missed_sweeps === 1 ? ' sweep missed' : ' sweeps missed');
		}
		if (active && scan) {
			if (remaining > 0) {
				stamp = 'Next check · ' + wait(remaining);
			}
			sweep = getScanSweep(action, now).fraction;
			if (due && scan.cycle_seconds) {
				check = fraction(1 - remaining / scan.cycle_seconds);
			}
			progress = sweep ?? 0;
			if (sweep !== undefined) {
				detail += ' · Sweep ' + Math.floor(sweep * 100) + '%';
			}
			if (typeof scan.discovery_chance === 'number') {
				detail +=
					' · ' + formatChance(scan.discovery_chance) + '% chance';
			}
			if (progress >= 1) {
				detail += ' · May miss';
			}
		} else if (reached) {
			detail += ' · Plot a jump';
		} else if (scan?.stop_reason === 'resource_exhausted') {
			detail = 'Insufficient power · ' + detail;
		} else if (
			!active &&
			!failed &&
			scan?.stop_reason !== 'player_stopped'
		) {
			detail +=
				' · ' +
				(scan?.stop_message ?? 'Scan again to find a connection');
		}
		if (!active && typeof scan?.spent?.power === 'number') {
			detail += ' · ' + scan.spent.power.toFixed(1) + ' MJ used';
		}
	} else if (action.type === 'survey') {
		const { params, result } = action as ShipAction<'survey'>;
		const focus = params.focus ?? 'survey';
		({ tone, title } = explorationDisplay('survey', focus));
		if (!active) {
			let outcome = action.status === 'partial' ? 'Partial' : 'Complete';
			if (result?.stop_reason === 'player_stopped') {
				outcome = 'Stopped';
			}
			if (result?.stop_reason === 'power_depleted') {
				outcome = 'Power depleted';
			}
			if (result?.survey_complete) {
				outcome = 'Charted';
			}
			if (failed) {
				outcome = 'Failed';
			}
			title += ' · ' + outcome;
		}
		const cycle = result?.cycle_seconds;
		progress = cycle ? fraction(1 - remaining / cycle) : 0;
		const stats: string[] = [];
		const coverage = surveyCoverage(result);
		if (focus === 'survey' && coverage !== undefined) {
			stats.push(coverage + '% charted');
		}
		if (focus === 'system' && result?.discoveries) {
			const { deposits, wrecks } = systemFindCounts(result.discoveries);
			stats.push(
				deposits + (deposits === 1 ? ' deposit' : ' deposits'),
				wrecks + (wrecks === 1 ? ' wreck' : ' wrecks')
			);
		} else if (result?.discoveries) {
			stats.push(result.discoveries.length + ' new');
		}
		if (!active && typeof result?.spent_power === 'number') {
			stats.push(result.spent_power.toFixed(1) + ' MJ used');
		}
		detail = stats.join(' · ') || name(params.node_id);
		if (focus === 'survey' && typeof result?.survey_work === 'number') {
			detail += ' · ' + result.survey_work.toFixed(2) + ' study h';
		}
		if (active && typeof result?.power_per_hour === 'number') {
			detail += ' · ' + result.power_per_hour.toFixed(1) + ' MJ/h';
		}
	} else if (action.type === 'mine' || action.type === 'salvage') {
		({ tone, title } = explorationDisplay(action.type));
		const result = (action as ShipAction<'mine' | 'salvage'>).result;
		const reason = result?.stop_reason;
		const outcome =
			reason &&
			{
				player_stopped: 'Stopped',
				power_depleted: 'Power depleted',
				cargo_full: 'Cargo full',
				target_exhausted: 'Exhausted',
				target_unavailable: 'Unavailable',
			}[reason];
		const fallback = action.status === 'partial' ? 'Partial' : 'Complete';
		const finalStatus = failed ? 'Failed' : outcome ?? fallback;
		const mining = action.type === 'mine';
		title = title + ' · ' + (active ? 'Recovering' : finalStatus);
		const amount = mining
			? (action as ShipAction<'mine'>).result?.quantity
			: (action as ShipAction<'salvage'>).result?.items?.length;
		const stats: string[] = [];
		if (typeof amount === 'number') {
			stats.push(
				amount +
					(mining ? ' unit' : ' module') +
					(amount === 1 ? '' : 's') +
					' recovered'
			);
		}
		if (typeof result?.spent_power === 'number') {
			stats.push(result.spent_power.toFixed(1) + ' MJ used');
		}
		detail =
			stats.join(' · ') ||
			name((action as ShipAction<'mine' | 'salvage'>).params.node_id);
		if (active && typeof result?.power_cost === 'number') {
			detail += ' · ' + result.power_cost.toFixed(1) + ' MJ/cycle';
		}
	}
	if (failed) {
		tone = 'danger';
		const error = action.result?.error;
		if (
			error &&
			typeof error === 'object' &&
			'message' in error &&
			!(isScanRoute(action) && action.result?.progress?.stop_reason)
		) {
			detail += ' · ' + error.message;
		}
	}
	return {
		title,
		detail,
		tone,
		progress,
		stamp,
		target,
		check,
		sweep,
		instrument: instrumentKind(action, draft),
		paused: remaining <= 0,
	};
}
