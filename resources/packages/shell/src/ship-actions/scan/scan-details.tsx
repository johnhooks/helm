import { __ } from '@wordpress/i18n';
import { FlightReadings, RouteItinerary } from '@helm/ui';
import type { FlightReading, RouteItineraryProps } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import { durationReading } from '../utils';
import { getScanWaypointCount } from './utils';

export function legWorkReading(action: ShipAction<'scan_route'>) {
	const progress = action.result?.progress;
	if (
		!progress ||
		!Number.isFinite(progress.accumulated_work) ||
		!Number.isFinite(progress.required_work)
	) {
		return undefined;
	}
	return {
		label: __('Work on this leg', 'helm'),
		value: progress.accumulated_work,
		max: progress.required_work,
	};
}

export function scanDetails(
	action: ShipAction<'scan_route'>,
	itinerary?: RouteItineraryProps,
	peak?: number | null
) {
	const rows: FlightReading[] = [];
	const progress = action.result?.progress;
	const distance = action.result?.distance_ly;
	const waypoints = getScanWaypointCount(action);
	if (typeof distance === 'number' && Number.isFinite(distance)) {
		rows.push({
			label: __('Distance', 'helm'),
			value: distance,
			unit: 'LY',
		});
	}
	if (waypoints !== undefined) {
		rows.push({ label: __('Waypoints', 'helm'), value: waypoints });
	}
	const work = legWorkReading(action);
	if (work) {
		rows.push(work);
	}
	if (progress?.missed_sweeps !== undefined) {
		rows.push({
			label: __('Missed sweeps', 'helm'),
			value: progress.missed_sweeps,
		});
	}
	if (typeof peak === 'number' && Number.isFinite(peak)) {
		rows.push({
			label: __('Sweep crest', 'helm'),
			...(peak > 0
				? durationReading(peak)
				: { value: __('At peak', 'helm') }),
		});
	}
	if (!rows.length && !itinerary) {
		return null;
	}
	return (
		<>
			{rows.length > 0 && <FlightReadings readings={rows} />}
			{itinerary && <RouteItinerary {...itinerary} />}
		</>
	);
}
