import { __, sprintf } from '@wordpress/i18n';
import { Button, FlightEntry, RouteItinerary } from '@helm/ui';
import type { FlightReading, RouteItineraryProps } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import { isActive } from '@helm/actions';
import { ActionTiming } from '../action-timing';
import { useActionTiming } from '../use-action-timing';
import { flightDate, flightTime } from '../flight';
import { getJumpTitle, jumpCoreReadings } from './utils';

export function ActiveJumpCard({
	action,
	targetName,
	itinerary,
}: {
	action: ShipAction<'jump'>;
	targetName: string;
	itinerary?: RouteItineraryProps;
}) {
	const phases = action.result?.phases;
	const last = phases?.at(-1);
	const start = last?.due_at ?? last?.completed_at ?? action.created_at;
	const duration = action.deferred_until
		? (flightDate(action.deferred_until).getTime() -
				flightDate(start).getTime()) /
		  1000
		: undefined;
	const { remaining, progress } = useActionTiming(
		action.deferred_until,
		isActive(action),
		duration
	);
	if (!isActive(action)) {
		return null;
	}

	const total = action.params.route.length;
	const completed = phases?.length ?? 0;
	const current = itinerary?.nodes.find((node) => node.current);
	const next = itinerary?.nodes[completed + 1];
	const readings: FlightReading[] = [
		{
			label: __('From', 'helm'),
			value:
				current?.label ??
				sprintf(
					/* translators: %d: Current navigation node ID. */
					__('Node #%d', 'helm'),
					action.result?.current_node_id ?? action.params.from_node_id
				),
		},
	];
	if (next) {
		readings.push({ label: __('Next', 'helm'), value: next.label });
	}
	readings.push(...jumpCoreReadings(action));
	const outcome =
		completed < total
			? sprintf(
					/* translators: 1: Current leg number, 2: Total route legs. */
					__('Leg %1$d of %2$d', 'helm'),
					completed + 1,
					total
			  )
			: __('In transit', 'helm');
	return (
		<FlightEntry
			{...flightTime(action)}
			active
			paused={remaining <= 0}
			kind="jump"
			tone="sky"
			action={getJumpTitle(action.type)}
			target={targetName}
			outcome={outcome}
			progress={progress === undefined ? undefined : progress / 100}
			readings={readings}
			timing={
				action.deferred_until && (
					<ActionTiming
						remaining={remaining}
						tone="sky"
						label={
							completed + 1 === total
								? __('Arrival', 'helm')
								: __('Next leg', 'helm')
						}
					>
						<Button size="sm" variant="tertiary" disabled>
							{__('Cancel', 'helm')}
						</Button>
					</ActionTiming>
				)
			}
		>
			{itinerary && <RouteItinerary {...itinerary} />}
		</FlightEntry>
	);
}
