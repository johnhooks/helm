import { gameNow } from '@helm/core';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import {
	actionTimestamp,
	formatScanPower,
	getActionError,
	isActive,
	isFailed,
	isJump,
	type ShipAction,
} from '@helm/actions';
import { formatError, type HelmError } from '@helm/errors';
import { POWER_MODES, normalizePowerMode, remainingAt } from '@helm/formulas';
import { store as ships } from '@helm/ships';
import { ErrorContent, formatTime as duration } from '@helm/ui';
import { formatTime } from './utils';

export function flightDate(value: string) {
	return new Date(actionTimestamp(value));
}

// A late server tick can record a result after the scheduled checkpoint.
// Manual stops clear the deadline. Never use a future deadline for a failure.
export function flightEnd(action: ShipAction) {
	const recorded = flightDate(action.updated_at);
	const phases =
		isJump(action) && action.status === 'fulfilled'
			? action.result?.phases
			: undefined;
	const arrival = Array.isArray(phases) ? phases.at(-1)?.due_at : undefined;
	const scheduled = arrival ?? action.deferred_until;
	if (!scheduled) {
		return recorded;
	}
	const end = flightDate(scheduled);
	return end >= flightDate(action.created_at) && end <= recorded
		? end
		: recorded;
}

export function flightTime(action: ShipAction) {
	const active = isActive(action);
	const end = active ? new Date(gameNow()) : flightEnd(action);
	const elapsed = end.getTime() - flightDate(action.created_at).getTime();
	const stamp = Number.isFinite(end.getTime())
		? formatTime(end.toISOString())
		: '—';
	return {
		time: active ? __('Now', 'helm') : stamp,
		duration:
			elapsed >= 0 ? duration(Math.floor(elapsed / 1000)) : undefined,
	};
}

export function flightPower(value?: number | null) {
	return typeof value === 'number' && Number.isFinite(value)
		? `${formatScanPower(value)} MJ`
		: undefined;
}

// The next check is the only debit we can project with the current loadout.
export function useFlightPower(shipId: number, due: string | null) {
	const at = due ? flightDate(due).getTime() : NaN;
	const upcoming = at > gameNow();
	return useSelect(
		(select) => {
			if (!upcoming) {
				return undefined;
			}
			const source = select(ships);
			const ship = source.getShip(shipId);
			if (ship?.id !== shipId || !source.getSystems(shipId)?.length) {
				return undefined;
			}
			const rate = source.getSystemStats(shipId).engineering.rechargeRate;
			const regen =
				rate * POWER_MODES[normalizePowerMode(ship.power_mode)].regen;
			const power = remainingAt(
				ship.power_max,
				ship.power_full_at,
				regen,
				at
			);
			return Number.isFinite(power) ? power : undefined;
		},
		[shipId, at, upcoming]
	);
}

export function FlightError({
	action,
	stopError,
	omitDetail,
}: {
	action: ShipAction;
	omitDetail?: boolean;
	stopError?: HelmError | null;
}) {
	const recorded = getActionError(action);
	const error = recorded ?? stopError;
	if (!error && !isFailed(action)) {
		return null;
	}
	return (
		<ErrorContent
			code={error?.message || __('Unknown', 'helm')}
			detail={omitDetail ? undefined : error?.detail}
			causes={recorded ? formatError(recorded).causes : undefined}
		/>
	);
}
