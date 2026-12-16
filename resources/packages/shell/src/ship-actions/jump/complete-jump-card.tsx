import { __, sprintf } from '@wordpress/i18n';
import { FlightEntry, RouteItinerary } from '@helm/ui';
import type { RouteItineraryProps } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import { getActionError, isActive, isFailed } from '@helm/actions';
import { FlightError, flightTime } from '../flight';
import { getJumpTitle, jumpCoreReadings } from './utils';

export function CompleteJumpCard({
	action,
	targetName,
	itinerary,
}: {
	action: ShipAction<'jump'>;
	targetName: string;
	itinerary?: RouteItineraryProps;
}) {
	if (isActive(action)) {
		return null;
	}
	const error = getActionError(action);
	const route = itinerary && (
		<RouteItinerary
			{...itinerary}
			className={error ? 'helm-mt-2' : undefined}
		/>
	);
	const total = action.params.route.length;
	const completed = action.result?.phases?.length;
	let outcome =
		action.status === 'fulfilled'
			? __('Arrived', 'helm')
			: __('Jump interrupted', 'helm');
	if (total > 1 && completed !== undefined) {
		outcome = sprintf(
			/* translators: 1: Jump outcome, 2: Legs completed, 3: Total route legs. */
			__('%1$s · %2$d/%3$d legs', 'helm'),
			outcome,
			completed,
			total
		);
	}
	return (
		<FlightEntry
			{...flightTime(action)}
			kind="jump"
			tone="sky"
			action={getJumpTitle(action.type)}
			target={targetName}
			outcome={outcome}
			readings={jumpCoreReadings(action)}
			warning={action.status !== 'fulfilled'}
			alert={isFailed(action) && (error?.detail || __('Unknown', 'helm'))}
		>
			{error ? (
				<>
					<FlightError
						action={action}
						omitDetail={isFailed(action)}
					/>
					{route}
				</>
			) : (
				route
			)}
		</FlightEntry>
	);
}
