import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	LogCard,
	Readout,
	StatusBadge,
	SystemCell,
	SystemGrid,
	RouteItinerary,
	ForecastChart,
} from '@helm/ui';
import type { RouteItineraryProps } from '@helm/ui';
import type { DraftAction, ScanRoutePreview } from '@helm/actions';
import { getScanTitle } from './utils';
import './draft-scan-card.css';

interface DraftScanCardProps {
	draft: DraftAction<'scan_route'>;
	targetName: string;
	distanceLy?: number;
	onCancel: () => void;
	onSubmit: () => void;
	isSubmitting: boolean;
	itinerary?: RouteItineraryProps;
	preview?: ScanRoutePreview;
	previewLoading?: boolean;
	previewError?: string;
	onRetryPreview?: () => void;
}

export function DraftScanCard({
	draft,
	targetName,
	distanceLy,
	onCancel,
	onSubmit,
	isSubmitting,
	itinerary,
	preview,
	previewLoading,
	previewError,
	onRetryPreview,
}: DraftScanCardProps) {
	const tone = 'lilac';
	const title = getScanTitle(draft.type, targetName);

	return (
		<LogCard
			time={__('draft', 'helm')}
			title={title}
			tone={tone}
			variant="draft"
			status={
				<StatusBadge tone="warning" size="sm">
					{__('Pending', 'helm')}
				</StatusBadge>
			}
			action={
				<div
					className={`helm-tone--${tone} helm-flex helm-items-center helm-justify-end helm-gap-x-2`}
				>
					<Button
						size="sm"
						variant="tertiary"
						onClick={onCancel}
						disabled={isSubmitting}
					>
						{__('Cancel', 'helm')}
					</Button>
					<Button
						size="sm"
						variant="primary"
						onClick={onSubmit}
						disabled={
							isSubmitting || previewLoading || !!previewError
						}
					>
						{__('Confirm', 'helm')}
					</Button>
				</div>
			}
		>
			<SystemGrid columns={3} gap="sm">
				<SystemCell>
					<Readout
						label={__('Recharge', 'helm')}
						value={preview?.recharge_per_hour ?? '--'}
						unit="MJ/h"
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('DST', 'helm')}
						value={preview?.distance_ly ?? distanceLy}
						unit="ly"
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Initial draw', 'helm')}
						value={preview?.initial_draw ?? '--'}
						unit="MJ/h"
						tone="gold"
						size="sm"
					/>
				</SystemCell>
			</SystemGrid>
			{previewLoading && (
				<p role="status">{__('Calculating scan forecast…', 'helm')}</p>
			)}
			{previewError && (
				<div role="alert">
					<p>{previewError}</p>
					<Button
						size="sm"
						variant="tertiary"
						onClick={onRetryPreview}
					>
						{__('Retry forecast', 'helm')}
					</Button>
				</div>
			)}
			{preview && (
				<div className="helm-scan-preview helm-mt-4">
					<ForecastChart
						points={preview.points}
						label={__(
							'Estimated energy remaining, scan power draw, and cumulative discovery chance',
							'helm'
						)}
						series={[
							{
								key: 'power',
								label: __('Energy remaining', 'helm'),
								unit: 'MJ',
								maximum: preview.maximum_power,
								tone: 'gold',
							},
							{
								key: 'draw',
								label: __('Scan draw', 'helm'),
								unit: 'MJ/h',
								tone: 'violet',
								axis: 'left',
							},
							{
								key: 'chance',
								label: __('Discovery by then', 'helm'),
								unit: '%',
								tone: 'lilac',
								maximum: 1,
								dashed: true,
								formatValue: (value) =>
									value >= 0.999
										? '>99.9%'
										: `${(value * 100).toFixed(1)}%`,
							},
						]}
					/>
					<p>
						{preview.stop_after_seconds === null
							? __(
									'Power is sufficient throughout this forecast.',
									'helm'
							  )
							: sprintf(
									/* translators: %s: Estimated hours until stored energy is depleted. */
									__(
										'Estimated depletion after ~%s h.',
										'helm'
									),
									(preview.stop_after_seconds / 3600).toFixed(
										1
									)
							  )}
					</p>
					<p>
						{__(
							'Energy includes core recharge and rising sensor draw. Discovery chance is for the next connection, assuming scanning continues.',
							'helm'
						)}
					</p>
				</div>
			)}
			{itinerary && (
				<RouteItinerary {...itinerary} className="helm-mt-4" />
			)}
		</LogCard>
	);
}
