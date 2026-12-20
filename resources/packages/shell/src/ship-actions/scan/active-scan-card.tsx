import { gameNow } from '@helm/core';
import { __, sprintf } from '@wordpress/i18n';
import { FlightEntry } from '@helm/ui';
import type { FlightReading, RouteItineraryProps } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import {
	formatChance,
	formatScanPower,
	getScanSweep,
	isActive,
} from '@helm/actions';
import { useActionTiming } from '../use-action-timing';
import { ActionTiming } from '../action-timing';
import type { StopActionProps } from '../use-stop-action';
import { FlightError, flightPower, flightTime } from '../flight';
import { scanDetails } from './scan-details';
import { StopScan } from './stop-scan';
import { getScanTitle } from './utils';

export function ActiveScanCard({
	action,
	targetName,
	itinerary,
	powerAtCheck,
	onStop,
	stopping,
	stopError,
}: StopActionProps & {
	action: ShipAction<'scan_route'>;
	targetName: string;
	itinerary?: RouteItineraryProps;
	powerAtCheck?: number;
}) {
	const scan = action.result?.progress;
	const { remaining, progress } = useActionTiming(
		action.deferred_until,
		isActive(action),
		scan?.cycle_seconds
	);
	if (!isActive(action)) {
		return null;
	}

	const sweep = getScanSweep(action, gameNow());
	const readings: FlightReading[] = [];
	const chance = scan?.discovery_chance;
	if (typeof chance === 'number' && Number.isFinite(chance)) {
		readings.push({
			label: __('Chance', 'helm'),
			value: formatChance(chance),
			unit: '%',
			tone: 'lilac',
		});
	}
	if (scan && Number.isFinite(scan.work_progress)) {
		readings.push({
			label: __('Work', 'helm'),
			value: (scan.work_progress * 100).toFixed(1),
			unit: '%',
		});
	}
	const cost = remaining > 0 ? scan?.next_cycle_cost?.power : undefined;
	const projected = remaining > 0 ? powerAtCheck : undefined;
	const warning =
		powerAtCheck !== undefined && cost !== undefined && powerAtCheck < cost;
	if (cost !== undefined) {
		readings.push({
			label: __('Check cost', 'helm'),
			value: formatScanPower(cost),
			unit: 'MJ',
			tone: 'gold',
		});
	}
	if (projected !== undefined && Number.isFinite(projected)) {
		readings.push({
			label: __('At check', 'helm'),
			value: formatScanPower(projected),
			unit: 'MJ',
			tone: warning ? 'danger' : 'gold',
		});
	}

	const state =
		action.status === 'pending'
			? __('Pending', 'helm')
			: __('Scanning', 'helm');
	const outcome = scan
		? sprintf(
				/* translators: %d: Number of the upcoming scan cycle. */
				__('Cycle %d', 'helm'),
				scan.cycle_number
		  )
		: state;

	return (
		<FlightEntry
			{...flightTime(action)}
			active
			paused={remaining <= 0}
			kind="scan"
			tone="lilac"
			action={getScanTitle(action.type)}
			target={targetName}
			outcome={outcome}
			progress={progress === undefined ? undefined : progress / 100}
			sweep={sweep.fraction}
			power={flightPower(scan?.spent?.power)}
			readings={readings}
			warning={warning}
			alert={
				stopError ? (
					<FlightError action={action} stopError={stopError} />
				) : (
					warning &&
					__('Insufficient power expected at the next check.', 'helm')
				)
			}
			timing={
				<ActionTiming
					remaining={remaining}
					tone="lilac"
					label={
						scan
							? __('Next check', 'helm')
							: __('Next update', 'helm')
					}
				>
					<StopScan
						key={action.id}
						action={action}
						targetName={targetName}
						onStop={onStop}
						stopping={stopping}
					/>
				</ActionTiming>
			}
		>
			{scanDetails(action, itinerary, sweep.peak)}
		</FlightEntry>
	);
}
