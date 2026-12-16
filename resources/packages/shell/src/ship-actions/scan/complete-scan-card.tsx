import { __ } from '@wordpress/i18n';
import { FlightEntry } from '@helm/ui';
import type { FlightReading, RouteItineraryProps } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import {
	getActionError,
	getScanRoute,
	isActive,
	isFailed,
} from '@helm/actions';
import { FlightError, flightPower, flightTime } from '../flight';
import { scanDetails } from './scan-details';
import { getScanTitle } from './utils';

function scanOutcome(action: ShipAction<'scan_route'>) {
	const result = action.result;
	switch (result?.progress?.stop_reason) {
		case 'resource_exhausted':
			return __('Insufficient power', 'helm');
		case 'player_stopped':
			return __('Stopped by player', 'helm');
		case 'revisited_node':
			return __('Route doubled back', 'helm');
		case 'cycle_limit_reached':
			return __('Cycle limit reached', 'helm');
		case 'low_discovery_chance':
			return __('Low discovery chance', 'helm');
	}
	if (isFailed(action)) {
		return __('Scan failed', 'helm');
	}
	if (action.status === 'partial') {
		return __('Partial route', 'helm');
	}
	return getScanRoute(action).confirmed
		? __('Route charted', 'helm')
		: __('Scan ended', 'helm');
}

export function CompleteScanCard({
	action,
	targetName,
	itinerary,
}: {
	action: ShipAction<'scan_route'>;
	targetName: string;
	itinerary?: RouteItineraryProps;
}) {
	if (isActive(action)) {
		return null;
	}
	const progress = action.result?.progress;
	const readings: FlightReading[] = [];
	if (progress) {
		readings.push({
			label: __('Cycles', 'helm'),
			value: progress.completed_cycles,
		});
		// The server clears next-check chance on completion. Work measures
		// progress on this leg and is never a discovery probability.
		if (
			progress.stop_reason === 'resource_exhausted' &&
			Number.isFinite(progress.work_progress)
		) {
			readings.push({
				label: __('Leg work', 'helm'),
				value: (progress.work_progress * 100).toFixed(1),
				unit: '%',
				tone: 'lilac',
			});
		}
	}
	const error = getActionError(action);
	const stop = progress?.stop_message;
	const details = scanDetails(action, itinerary);
	const showFailure = isFailed(action) && !progress?.stop_reason;
	const reason = stop || error?.detail || __('Unknown', 'helm');
	return (
		<FlightEntry
			{...flightTime(action)}
			kind="scan"
			tone="lilac"
			action={getScanTitle(action.type)}
			target={targetName}
			outcome={scanOutcome(action)}
			power={flightPower(progress?.spent?.power)}
			readings={readings}
			warning={
				isFailed(action) ||
				action.status === 'partial' ||
				progress?.stop_reason === 'resource_exhausted'
			}
			alert={showFailure && reason}
		>
			{stop || error ? (
				<>
					{error && (
						<FlightError
							action={action}
							omitDetail={showFailure && reason === error.detail}
						/>
					)}
					{stop && !showFailure && error?.detail !== stop && (
						<p>{stop}</p>
					)}
					{details}
				</>
			) : (
				details
			)}
		</FlightEntry>
	);
}
