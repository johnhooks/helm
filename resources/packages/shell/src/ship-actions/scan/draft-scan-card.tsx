import { gameSpeed, realSeconds } from '@helm/core';
import type { HelmError } from '@helm/errors';
import {
	DraftActionControls,
	draftActionError,
} from '../draft-action-controls';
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
	formatTime,
} from '@helm/ui';
import type { RouteItineraryProps } from '@helm/ui';
import {
	formatScanPower,
	type DraftAction,
	type ScanRoutePreview,
} from '@helm/actions';
import { getScanTitle } from './utils';
import './draft-scan-card.css';

interface DraftScanCardProps {
	draft: DraftAction<'scan_route'>;
	targetName: string;
	distanceLy?: number;
	onCancel: () => void;
	onSubmit: () => void;
	isSubmitting: boolean;
	createError?: HelmError | null;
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
	createError,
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
					disabled={previewLoading || !!previewError || !preview}
				/>
			}
		>
			<SystemGrid columns={3} gap="sm">
				<SystemCell>
					<Readout
						label={__('Recharge', 'helm')}
						value={
							preview
								? formatScanPower(preview.recharge_per_hour)
								: '--'
						}
						unit="MJ/HR"
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('DST', 'helm')}
						value={preview?.distance_ly ?? distanceLy}
						unit="LY"
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Initial draw', 'helm')}
						value={
							preview
								? formatScanPower(preview.initial_draw)
								: '--'
						}
						unit="MJ/HR"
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
						formatTime={gameSpeed() > 1 ? forecastTime : undefined}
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
								unit: 'MJ/HR',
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

function forecastTime(hours: number) {
	const seconds = Math.round(hours * 3600);
	return sprintf(
		/* translators: 1: elapsed game duration, 2: approximate real duration. */
		__('%1$s game · %2$s real', 'helm'),
		formatTime(seconds),
		formatTime(realSeconds(seconds))
	);
}
