import { useState } from 'react';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, log } from '@helm/core';
import { store as actionsStore } from '@helm/actions';

export interface StopActionProps {
	onStop?: () => void;
	stopping?: boolean;
	stopError?: HelmError | null;
}

export function useStopAction(actionId: number) {
	const { cancelAction } = useDispatch(actionsStore);
	const [stopping, setStopping] = useState(false);
	const [stopError, setStopError] = useState<HelmError | null>(null);
	async function stop() {
		if (stopping) {
			return;
		}
		setStopping(true);
		setStopError(null);
		try {
			await cancelAction(actionId);
		} catch (error) {
			const failure = HelmError.safe(
				ErrorCode.ActionsInvalidResponse,
				__(
					'Unable to stop the operation. Retry after the next update.',
					'helm'
				),
				await HelmError.asyncFrom(error)
			);
			log.error('actions.stop_failed', {
				action_id: actionId,
				error: failure,
			});
			setStopError(failure);
		} finally {
			setStopping(false);
		}
	}
	return { onStop: () => void stop(), stopping, stopError };
}
