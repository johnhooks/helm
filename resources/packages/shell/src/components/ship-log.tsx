import { gameNow, gameSpeed } from '@helm/core';
/**
 * Ship Log — reverse-chronological feed of ship actions.
 *
 * Reads the actions store and renders each action through ShipActionCard,
 * which dispatches to a per-type renderer via its internal switch.
 * Supports cursor-based pagination via the "Load more" button.
 */
import { Fragment, useEffect, useState } from 'react';
import { flightEnd } from '../ship-actions/flight';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { isActive, store as actionsStore } from '@helm/actions';
import type { DraftAction, ShipAction } from '@helm/actions';
import { Button, TitleBar } from '@helm/ui';
import { ReportableErrorBoundary } from './reportable-error-boundary';
import { ShipActionCard } from '../ship-actions/ship-action-card';
import { ShipActionErrorFallback } from '../ship-actions/ship-action-error-fallback';
import './ship-log.css';

interface ShipLogProps {
	shipId: number;
}

function DraftLogCard({ draft }: { draft: DraftAction }) {
	return (
		<ReportableErrorBoundary FallbackComponent={ShipActionErrorFallback}>
			<ShipActionCard type={draft.type} draft={draft} />
		</ReportableErrorBoundary>
	);
}

function ShipLogCard({ action }: { action: ShipAction }) {
	return (
		<ReportableErrorBoundary FallbackComponent={ShipActionErrorFallback}>
			<ShipActionCard type={action.type} action={action} />
		</ReportableErrorBoundary>
	);
}

function logDay(action: ShipAction, today: Date) {
	if (isActive(action)) {
		return '';
	}
	const date = flightEnd(action);
	if (!Number.isFinite(date.getTime())) {
		return __('Earlier', 'helm');
	}

	if (date.toDateString() === today.toDateString()) {
		return __('Today', 'helm');
	}
	const yesterday = new Date(today);
	yesterday.setDate(today.getDate() - 1);
	if (date.toDateString() === yesterday.toDateString()) {
		return __('Yesterday', 'helm');
	}
	return date.toLocaleDateString(undefined, {
		weekday: 'short',
		month: 'short',
		day: 'numeric',
		year: 'numeric',
	});
}

export function ShipLog({ shipId }: ShipLogProps) {
	const { actions, canLoadMore, isLoading, draft, error } = useSelect(
		(select) => ({
			actions: select(actionsStore).getActions(shipId),
			canLoadMore: select(actionsStore).canLoadMore(shipId),
			isLoading: select(actionsStore).isLoading(shipId),
			draft: select(actionsStore).getDraft(),
			error: select(actionsStore).getQueryMeta(shipId)?.error,
		}),
		[shipId]
	);

	const [today, setToday] = useState(() => new Date(gameNow()));
	useEffect(() => {
		const midnight = new Date(today);
		midnight.setHours(24, 0, 0, 0);
		const timer = setTimeout(
			() => setToday(new Date(gameNow())),
			Math.max(1, (midnight.getTime() - gameNow()) / gameSpeed())
		);
		return () => clearTimeout(timer);
	}, [today]);
	const days = actions.map((action) => logDay(action, today));
	const { loadMore, refreshLog } = useDispatch(actionsStore);

	return (
		<div className="helm-ship-log">
			<TitleBar variant="page" title={__('Timeline', 'helm')} />
			<div className="helm-ship-log__list">
				{error && (
					<div role="alert">
						{error.detail}
						<Button
							size="sm"
							variant="ghost"
							onClick={() => refreshLog(shipId)}
						>
							Retry
						</Button>
					</div>
				)}
				{!error && !draft && !actions.length && (
					<p role="status">
						{isLoading
							? __('Loading ship log…', 'helm')
							: __(
									'No entries yet. Choose a star on the map to plan your first action.',
									'helm'
							  )}
					</p>
				)}
				{draft && <DraftLogCard draft={draft} />}
				{actions.map((action, index) => (
					<Fragment key={action.id}>
						{days[index] && days[index] !== days[index - 1] && (
							<h2 className="helm-ship-log__date">
								{days[index]}
							</h2>
						)}
						<ShipLogCard action={action} />
					</Fragment>
				))}
				{canLoadMore && (
					<div className="helm-ship-log__load-more">
						<Button
							variant="tertiary"
							size="sm"
							onClick={() => loadMore(shipId)}
							disabled={isLoading}
						>
							{isLoading
								? __('Loading\u2026', 'helm')
								: __('Load more', 'helm')}
						</Button>
					</div>
				)}
			</div>
		</div>
	);
}
