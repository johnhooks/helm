import type { ReactNode } from 'react';
import type { HelmError } from '@helm/errors';
import { __ } from '@wordpress/i18n';
import { getActionError, isActive } from '@helm/actions';
import type { ShipAction } from '@helm/actions';
import { Button, LogCard, ProgressBar } from '@helm/ui';
import type { LcarsTone } from '@helm/ui';
import { ActionStatusBadge } from '../action-status';
import { formatTime, getProgressPercentage } from '../utils';
import { ActionTiming } from '../action-timing';
import './exploration-cards.css';

export interface ExplorationCardProps<T extends 'survey' | 'mine' | 'salvage'> {
	action: ShipAction<T>;
	systemName: string;
	remaining: number;
	onStop?: () => void;
	onViewDiscoveries?: () => void;
	stopping?: boolean;
	stopError?: HelmError | null;
}

/**
 * A checkpoint indicator represents the next commit, never overall discovery progress.
 */
export function ActionFrame({
	action,
	systemName,
	remaining,
	onStop,
	stopping,
	stopError,
	title,
	tone,
	showCheckpoint = true,
	children,
}: ExplorationCardProps<'survey' | 'mine' | 'salvage'> & {
	title: string;
	showCheckpoint?: boolean;
	tone: LcarsTone;
	children: ReactNode;
}) {
	const active = isActive(action);
	const error = getActionError(action) ?? stopError;
	const stopLabel =
		action.type === 'survey'
			? __('Stop scanning', 'helm')
			: __('Stop recovery', 'helm');
	const cycle = action.result?.cycle_seconds;
	const cycleProgress = getProgressPercentage(cycle, remaining);
	return (
		<LogCard
			title={`${title} · ${systemName}`}
			time={active ? __('now', 'helm') : formatTime(action.created_at)}
			tone={tone}
			variant={active ? 'active' : 'default'}
			status={<ActionStatusBadge status={action.status} />}
			error={
				error
					? { code: error.message, detail: error.detail }
					: undefined
			}
			className="helm-exploration-card"
			action={
				active ? (
					<ActionTiming remaining={remaining} tone={tone}>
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
					</ActionTiming>
				) : undefined
			}
		>
			<div className="helm-exploration-card__stack">
				{children}
				{showCheckpoint && active && cycleProgress !== undefined && (
					<ProgressBar
						value={cycleProgress}
						size="sm"
						label={__('Current checkpoint', 'helm')}
						tone={tone}
						active={remaining > 0}
					/>
				)}
			</div>
		</LogCard>
	);
}

export function StopSummary({
	action,
}: {
	action: ShipAction<'survey' | 'mine' | 'salvage'>;
}) {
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
		survey_complete: null,
	};
	const message = reason ? messages[reason] : null;
	return message ? (
		<p className="helm-exploration-card__outcome">{message}</p>
	) : null;
}
