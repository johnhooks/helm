import { __ } from '@wordpress/i18n';
import type { FlightReading } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import type { NavNode, StarNode } from '@helm/types';
import { getActionTitle } from '../utils';

const JUMP_TITLE: Record<string, string> = {
	jump: __('Jump', 'helm'),
};

export function getJumpTitle(type: string, targetName?: string): string {
	return getActionTitle(JUMP_TITLE, __('Jump', 'helm'), type, targetName);
}

export function getFallbackJumpTargetName(nodeId: number): string {
	return `Waypoint #${nodeId}`;
}

export function getJumpTargetName(node: StarNode | NavNode): string {
	if ('title' in node) {
		return node.title;
	}

	if (node.type === 'waypoint') {
		return getFallbackJumpTargetName(node.id);
	}

	return `Node #${node.id}`;
}

/**
 * Core costs are rounded up per leg. Only recorded life changes show
 * actual usage, and the top-level before value covers just the last leg.
 */
export function jumpCoreReadings(action: ShipAction<'jump'>): FlightReading[] {
	const result = action.result;
	const phases = result?.phases;
	const remaining =
		result?.remaining_core_life ?? phases?.at(-1)?.remaining_core_life;
	let used: number | undefined;
	if (phases?.length) {
		used = phases.reduce(
			(total, phase) =>
				total + phase.core_before - phase.remaining_core_life,
			0
		);
	} else if (
		action.params.route.length === 1 &&
		action.status === 'fulfilled' &&
		result?.core_before !== undefined &&
		remaining !== undefined
	) {
		used = result.core_before - remaining;
	}
	const readings: FlightReading[] = [];
	if (used !== undefined && Number.isFinite(used)) {
		readings.push({
			label: __('Core used', 'helm'),
			value: used,
			unit: 'LY',
		});
	}
	if (remaining !== undefined && Number.isFinite(remaining)) {
		readings.push({
			label: __('Core left', 'helm'),
			value: remaining,
			unit: 'LY',
			tone: 'gold',
		});
	}
	return readings;
}
