import { gameSpeed } from '@helm/core';
import { useEffect, useState } from 'react';
import { getProgressPercentage, getRemainingSeconds } from './utils';

/**
 * Countdown expiry waits for an authoritative action update.
 */
export function useActionTiming(
	deferredUntil: string | null,
	active: boolean,
	cycleSeconds?: number | null
) {
	const [remaining, setRemaining] = useState(() =>
		getRemainingSeconds(deferredUntil)
	);
	useEffect(() => {
		setRemaining(getRemainingSeconds(deferredUntil));
		if (!active || !deferredUntil) {
			return;
		}
		const timer = setInterval(
			() => setRemaining(getRemainingSeconds(deferredUntil)),
			gameSpeed() > 1 ? 250 : 1000
		);
		return () => clearInterval(timer);
	}, [active, deferredUntil]);
	return {
		remaining,
		progress: deferredUntil
			? getProgressPercentage(cycleSeconds, remaining)
			: undefined,
	};
}
