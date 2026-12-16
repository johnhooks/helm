import { HelmError, isWpRestErrorResponse } from '@helm/errors';
import type { ShipAction } from './store/types';

export function getActionError(action: ShipAction): HelmError | null {
	const result = action.result;

	if (!result || typeof result !== 'object' || !('error' in result)) {
		return null;
	}

	return isWpRestErrorResponse(result.error)
		? HelmError.from(result.error)
		: null;
}

// Discoveries are local to the attempt. Coverage is system-wide.
export function surveyCoverage(result: ShipAction<'survey'>['result']) {
	if (result?.survey_complete) {
		return 100;
	}
	const total = result?.survey_total;
	const known = result?.survey_discovered;
	if (!total || typeof known !== 'number') {
		return undefined;
	}
	return Math.min(100, Math.max(0, Math.floor((100 * known) / total)));
}

// Legacy WordPress date strings are UTC. ISO timestamps carry their own offset.
export function actionTimestamp(value: unknown) {
	if (typeof value !== 'string' || !value.trim()) {
		return NaN;
	}
	return Date.parse(
		value.includes('T') ? value : value.replace(' ', 'T') + 'Z'
	);
}
