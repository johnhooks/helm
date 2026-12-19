import { explorationDisplay } from './display';
import type { ReactNode } from 'react';
import type { StopActionProps } from '../use-stop-action';
import { __ } from '@wordpress/i18n';
import {
	formatScanPower,
	getActionError,
	isActive,
	isFailed,
} from '@helm/actions';
import type { ShipAction } from '@helm/actions';
import { Button, FlightEntry, type FlightReading } from '@helm/ui';
import { FlightError, flightPower, flightTime } from '../flight';
import { getProgressPercentage } from '../utils';
import { ActionTiming } from '../action-timing';
import './exploration-cards.css';

export interface ExplorationCardProps<T extends 'survey' | 'mine' | 'salvage'>
	extends StopActionProps {
	action: ShipAction<T>;
	systemName: string;
	remaining: number;
	powerAtCheck?: number;
	onViewDiscoveries?: () => void;
}

type Operation = ShipAction<'survey' | 'mine' | 'salvage'>;

function outcome(action: Operation) {
	if (action.status === 'pending') {
		return __('Pending', 'helm');
	}
	if (isActive(action)) {
		if (
			action.result &&
			'sustained' in action.result &&
			action.result.sustained
		) {
			return __('Sustained scan', 'helm');
		}
		return action.type === 'survey'
			? __('Scanning', 'helm')
			: __('Recovering', 'helm');
	}
	if (isFailed(action)) {
		return __('Failed', 'helm');
	}
	const reason = action.result?.stop_reason;
	const messages = {
		player_stopped: __('Stopped', 'helm'),
		power_depleted: __('Power depleted', 'helm'),
		cargo_full: __('Cargo full', 'helm'),
		target_unavailable: __('Target unavailable', 'helm'),
		target_exhausted:
			action.type === 'mine'
				? __('Deposit exhausted', 'helm')
				: __('Wreck stripped', 'helm'),
		survey_complete: __('Survey complete', 'helm'),
	};
	const message = reason ? messages[reason] : null;

	return (
		message ??
		(action.status === 'partial'
			? __('Partial', 'helm')
			: __('Complete', 'helm'))
	);
}

export function ActionFrame({
	action,
	systemName,
	remaining,
	powerAtCheck,
	onStop,
	onViewDiscoveries,
	stopping,
	stopError,
	readings,
	readingInstrument,
	detailsLabel,
	children,
}: ExplorationCardProps<'survey' | 'mine' | 'salvage'> & {
	readings: FlightReading[];
	readingInstrument?: ReactNode;
	detailsLabel?: string;
	children?: ReactNode;
}) {
	const { kind, title, tone } = explorationDisplay(
		action.type,
		'focus' in action.params ? action.params.focus : undefined
	);
	const active = isActive(action);
	const reason = action.result?.stop_reason;
	const recorded = getActionError(action);
	const metrics = [...readings];
	let risk = false;
	// Recovery has already paid for this cycle. Check the next prepayment.
	if (active && (kind === 'mine' || kind === 'salvage')) {
		const cost = (action as ShipAction<'mine' | 'salvage'>).result
			?.power_cost;
		if (typeof cost === 'number') {
			metrics.push({
				label: __('Per cycle', 'helm'),
				value: formatScanPower(cost),
				unit: 'MJ',
				tone: 'gold',
			});
			if (remaining > 0 && powerAtCheck !== undefined) {
				risk = powerAtCheck < cost;
				metrics.push({
					label: __('At recovery', 'helm'),
					value: formatScanPower(powerAtCheck),
					unit: 'MJ',
					tone: risk ? 'danger' : 'gold',
				});
			}
		}
	}
	const warning =
		risk ||
		isFailed(action) ||
		reason === 'power_depleted' ||
		reason === 'cargo_full' ||
		reason === 'target_unavailable';
	const progress = getProgressPercentage(
		action.result?.cycle_seconds,
		remaining
	);
	const records = action.type === 'survey' && onViewDiscoveries;
	const stopLabel =
		action.type === 'survey'
			? __('Stop scanning', 'helm')
			: __('Stop recovery', 'helm');
	return (
		<FlightEntry
			{...flightTime(action)}
			active={active}
			kind={kind}
			tone={tone}
			action={title}
			target={systemName}
			outcome={outcome(action)}
			paused={remaining <= 0}
			progress={
				active && !!action.deferred_until && progress !== undefined
					? progress / 100
					: undefined
			}
			warning={warning}
			power={flightPower(action.result?.spent_power)}
			readings={metrics}
			readingInstrument={readingInstrument}
			timing={
				active && (
					<ActionTiming
						remaining={remaining}
						tone={tone}
						label={
							action.type === 'survey'
								? __('Next check', 'helm')
								: __('Next recovery', 'helm')
						}
					/>
				)
			}
			alert={
				(active && stopError && (
					<FlightError action={action} stopError={stopError} />
				)) ||
				(isFailed(action) &&
					(recorded?.detail || __('Unknown', 'helm'))) ||
				(risk &&
					__(
						'Insufficient power expected for another cycle.',
						'helm'
					))
			}
			controls={
				(active || records) && (
					<>
						{records && (
							<Button
								size="sm"
								variant="ghost"
								onClick={records}
								aria-label={__(
									'View system discoveries',
									'helm'
								)}
								aria-haspopup="dialog"
							>
								{__('System records', 'helm')}
							</Button>
						)}
						{active && (
							<Button
								size="sm"
								variant="tertiary"
								onClick={onStop}
								aria-label={stopLabel}
								disabled={stopping || !onStop}
							>
								{stopping
									? __('Stopping…', 'helm')
									: __('Stop', 'helm')}
							</Button>
						)}
					</>
				)
			}
			detailsLabel={detailsLabel}
		>
			{recorded ? (
				<>
					<FlightError action={action} omitDetail />
					{children}
				</>
			) : (
				children
			)}
		</FlightEntry>
	);
}
