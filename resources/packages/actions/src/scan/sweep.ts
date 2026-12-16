import type { ShipAction } from '../store/types';

import { actionTimestamp } from '../utils';

/**
 * The sweep can span several checks. Freeze it at the next check until
 * the server resolves it, retaining recorded readings on older actions.
 */
export function getScanSweep(action: ShipAction<'scan_route'>, nowMs: number) {
	const scan = action.result?.progress;
	if (scan?.sweep_started_at && scan.sweep_seconds && action.deferred_until) {
		const start = actionTimestamp(scan.sweep_started_at);
		const due = actionTimestamp(action.deferred_until);
		const elapsed = Math.max(0, (Math.min(nowMs, due) - start) / 1000);
		if (Number.isFinite(elapsed)) {
			return {
				fraction: Math.min(1, elapsed / scan.sweep_seconds),
				peak: Math.max(0, scan.sweep_seconds - elapsed),
			};
		}
	}
	return {
		fraction: scan?.sweep_progress,
		peak: scan?.estimated_peak_seconds,
	};
}
