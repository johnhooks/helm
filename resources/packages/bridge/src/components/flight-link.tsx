import { useState, useEffect, useCallback, useRef } from 'react';
import { Link } from '@tanstack/react-router';
import { isActive, type ShipAction, type DraftAction } from '@helm/actions';
import { ActivityNotice, ActivitySummary, FlightSummary } from '@helm/ui';
import { actionKind, type activity } from './activity';

// Only announce an observed transition. Hydration, repeated socket deliveries
// and returning from the timeline must never replay a result.
export function FlightLink({
	action,
	draft,
	summary,
	noticeOnly = false,
}: {
	action: ShipAction | null;
	draft?: DraftAction | null;
	summary: ReturnType<typeof activity>;
	noticeOnly?: boolean;
}) {
	const prior = useRef<number>();
	const [finished, setFinished] = useState<number>();
	const dismiss = useCallback(() => setFinished(undefined), []);
	const active = !!action && isActive(action);
	const id = action?.id;
	useEffect(() => {
		if (active || !id || draft) {
			dismiss();
		} else if (prior.current === id) {
			setFinished(id);
		}
		prior.current = active && !draft ? id : undefined;
	}, [active, id, draft, dismiss]);
	const notify = !!id && finished === id && !active && !draft;
	if (noticeOnly && !notify) {
		return null;
	}
	const kind = actionKind(draft ?? action);
	const progress = kind === 'transmit' ? summary.check : summary.progress;
	const label = draft ? 'Review' : 'Timeline ↗';
	const stamp = notify
		? label
		: [label, summary.stamp].filter(Boolean).join(' · ');
	const link = (
		<Link to="/timeline" search={true} title="Open Timeline">
			{kind ? (
				<FlightSummary
					kind={kind === 'transmit' ? 'scan' : kind}
					title={summary.title}
					detail={summary.detail}
					stamp={stamp}
					tone={summary.tone}
					active={active && !draft}
					paused={summary.paused}
					progress={active && !draft ? progress : undefined}
					sweep={summary.sweep}
					warning={
						!draft &&
						(action?.status === 'failed' ||
							action?.status === 'partial')
					}
				/>
			) : (
				<ActivitySummary
					tone={summary.tone}
					stamp={stamp}
					title={summary.title}
					detail={summary.detail}
				/>
			)}
		</Link>
	);
	return notify ? (
		<ActivityNotice onDismiss={dismiss}>{link}</ActivityNotice>
	) : (
		link
	);
}
