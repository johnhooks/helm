import { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { ShipAction } from '@helm/actions';
import { Button, LcarsModal, Readout } from '@helm/ui';
import type { StopActionProps } from '../use-stop-action';
import { legWorkReading } from './scan-details';

export function StopScan({
	action,
	targetName,
	onStop,
	stopping,
}: StopActionProps & {
	action: ShipAction<'scan_route'>;
	targetName: string;
}) {
	const [confirming, setConfirming] = useState(false);
	const close = () => setConfirming(false);
	const work = legWorkReading(action);
	return (
		<>
			<Button
				size="sm"
				variant="tertiary"
				aria-haspopup="dialog"
				onClick={() => setConfirming(true)}
				disabled={stopping || !onStop}
			>
				{stopping ? __('Stopping…', 'helm') : __('Stop scan', 'helm')}
			</Button>
			{confirming && onStop && !stopping && (
				<LcarsModal
					variant="compact"
					size="small"
					title={sprintf(
						/* translators: %s: destination star. */
						__('Stop route scan to %s?', 'helm'),
						targetName
					)}
					onRequestClose={close}
					footer={
						<>
							<Button variant="secondary" onClick={close}>
								{__('Keep scanning', 'helm')}
							</Button>
							<Button
								variant="danger"
								onClick={() => {
									close();
									onStop();
								}}
							>
								{__('Stop scan', 'helm')}
							</Button>
						</>
					}
				>
					<p>
						{__(
							'You’ll keep the connections you’ve discovered. Stopping clears accumulated work on the current leg.',
							'helm'
						)}
					</p>
					{work && <Readout {...work} tone="lilac" />}
				</LcarsModal>
			)}
		</>
	);
}
