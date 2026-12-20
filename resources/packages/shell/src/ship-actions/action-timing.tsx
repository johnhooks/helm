import { gameSpeed, realSeconds } from '@helm/core';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { Countdown } from '@helm/ui';
import type { LcarsTone } from '@helm/ui';

export function ActionTiming({
	remaining,
	tone,
	label = __('Next update', 'helm'),
	children,
}: {
	remaining: number;
	tone: LcarsTone;
	label?: string;
	children?: ReactNode;
}) {
	return (
		<div className="helm-flex helm-items-center helm-justify-between helm-gap-x-3">
			{remaining > 0 ? (
				<Countdown
					label={
						gameSpeed() > 1
							? label + ' · ' + __('real time', 'helm')
							: label
					}
					remaining={realSeconds(remaining)}
					tone={tone}
					size="sm"
					active
				/>
			) : (
				<span role="status">{__('Awaiting update', 'helm')}</span>
			)}
			{children}
		</div>
	);
}
