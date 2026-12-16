import type { HelmError } from '@helm/errors';
import {
	DraftActionControls,
	draftActionError,
} from '../draft-action-controls';
import { __ } from '@wordpress/i18n';
import type { KnownPathResult } from '@helm/datacore';
import {
	LogCard,
	Readout,
	StatusBadge,
	SystemCell,
	SystemGrid,
	RouteItinerary,
} from '@helm/ui';
import type { RouteItineraryProps } from '@helm/ui';
import type { DraftAction } from '@helm/actions';
import { getJumpTitle } from './utils';

interface DraftJumpCardProps {
	draft: DraftAction<'jump'>;
	targetName: string;
	routePath?: KnownPathResult;
	routeNodeNames?: string[];
	onCancel: () => void;
	onSubmit: () => void;
	isSubmitting: boolean;
	createError?: HelmError | null;
	itinerary?: RouteItineraryProps;
}

export function DraftJumpCard({
	draft,
	targetName,
	routePath,
	routeNodeNames = [],
	onCancel,
	onSubmit,
	isSubmitting,
	createError,
	itinerary,
}: DraftJumpCardProps) {
	const tone = 'sky';
	const title = getJumpTitle(draft.type, targetName);
	const routeDistance = routePath?.totalDistance ?? '--';
	const pathLabel =
		routeNodeNames.length > 0
			? routeNodeNames.join(' → ')
			: draft.params.route.join(' → ');

	return (
		<LogCard
			time={__('draft', 'helm')}
			title={title}
			tone={tone}
			variant="draft"
			error={draftActionError(createError)}
			status={
				<StatusBadge tone="warning" size="sm">
					{__('Pending', 'helm')}
				</StatusBadge>
			}
			action={
				<DraftActionControls
					onCancel={onCancel}
					onSubmit={onSubmit}
					isSubmitting={isSubmitting}
					disabled={false}
				/>
			}
		>
			<SystemGrid columns={3} gap="sm">
				<SystemCell>
					<Readout
						label={__('Distance', 'helm')}
						value={routeDistance}
						unit={routePath ? 'LY' : undefined}
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Duration', 'helm')}
						value="--"
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Power', 'helm')}
						unit="MJ"
						value="--"
						tone="gold"
						size="sm"
					/>
				</SystemCell>
			</SystemGrid>
			{itinerary && (
				<RouteItinerary {...itinerary} className="helm-mt-4" />
			)}
			{!itinerary && (
				<div className={`helm-tone--${tone}`} style={{ marginTop: 8 }}>
					<strong>{__('Path', 'helm')}</strong>: {pathLabel}
				</div>
			)}
		</LogCard>
	);
}
