import { useActionTiming } from '../use-action-timing';
import { ActionTiming } from '../action-timing';
import { __ } from '@wordpress/i18n';
import {
	Button,
	LogCard,
	Readout,
	SystemCell,
	SystemGrid,
	RouteItinerary,
} from '@helm/ui';
import type { LcarsTone, RouteItineraryProps } from '@helm/ui';
import type { ShipAction } from '@helm/actions';
import { isActive } from '@helm/actions';
import { ActionStatusBadge } from '../action-status';
import { getJumpTitle } from './utils';

export function ActiveJumpCard({
	action,
	targetName,
	itinerary,
}: {
	action: ShipAction<'jump'>;
	targetName: string;
	itinerary?: RouteItineraryProps;
}) {
	const tone = 'sky';

	if (!isActive(action)) {
		return null;
	}

	const result = action.result;
	const completedLegs = result?.phases?.length ?? 0;
	const title = getJumpTitle(action.type, targetName);
	const status = <ActionStatusBadge status={action.status} />;

	return (
		<LogCard
			time={__('now', 'helm')}
			title={title}
			tone={tone}
			variant="active"
			status={status}
		>
			<div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
				<SystemGrid columns={3} gap="sm">
					<SystemCell>
						<Readout
							label={__('Hops', 'helm')}
							value={action.params.route.length}
							tone={tone}
							size="sm"
						/>
					</SystemCell>
					<SystemCell>
						<Readout
							label={__('Completed', 'helm')}
							value={completedLegs}
							tone={tone}
							size="sm"
						/>
					</SystemCell>
					<SystemCell>
						<Readout
							label={__('Current Node', 'helm')}
							value={
								result?.current_node_id ??
								action.params.from_node_id
							}
							tone="gold"
							size="sm"
						/>
					</SystemCell>
				</SystemGrid>
				<ActiveJumpProgress action={action} tone={tone} />
				{itinerary && (
					<RouteItinerary {...itinerary} className="helm-mt-2" />
				)}
			</div>
		</LogCard>
	);
}

function ActiveJumpProgress({
	action,
	tone,
}: {
	action: ShipAction<'jump'> & { status: 'pending' | 'running' };
	tone: LcarsTone;
}) {
	const { remaining } = useActionTiming(action.deferred_until, true);

	if (!action.deferred_until) {
		return null;
	}

	return (
		<>
			<ActionTiming
				remaining={remaining}
				tone={tone}
				label={__('Remaining', 'helm')}
			>
				<div className="helm-flex helm-items-center helm-justify-end helm-gap-x-2">
					<Button size="sm" variant="tertiary">
						{__('Cancel', 'helm')}
					</Button>
				</div>
			</ActionTiming>
		</>
	);
}
