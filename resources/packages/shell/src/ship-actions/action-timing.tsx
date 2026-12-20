import { realSeconds } from '@helm/core';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { Countdown, formatCountdown } from '@helm/ui';
import type { LcarsTone } from '@helm/ui';

export function ActionTiming({
	remaining,
	holdAtZero = false,
	tone,
	label = __('Next update', 'helm'),
	children,
}: {
	remaining: number;
	holdAtZero?: boolean;
	tone: LcarsTone;
	label?: string;
	children?: ReactNode;
}) {
	return (
		<div className="helm-flex helm-items-center helm-justify-between helm-gap-x-3">
			{remaining > 0 || holdAtZero ? (
				<Countdown
					label={label}
					remaining={formatCountdown(realSeconds(remaining))}
					tone={tone}
					size="sm"
					active={remaining > 0}
				/>
			) : (
				<span role="status">{__('Awaiting update', 'helm')}</span>
			)}
			{children}
		</div>
	);
}
