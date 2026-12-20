import type { WpRestErrorEntry, WpRestErrorResponse } from './types';

function isRecord(value: unknown): value is Record<string, unknown> {
	return Object.prototype.toString.call(value) === '[object Object]';
}

export function isWpRestErrorEntry(value: unknown): value is WpRestErrorEntry {
	return (
		isRecord(value) &&
		!(value instanceof Error) &&
		typeof value.code === 'string' &&
		typeof value.message === 'string' &&
		(value.data === null ||
			value.data === undefined ||
			(isRecord(value.data) &&
				(value.data.status === undefined ||
					typeof value.data.status === 'number')))
	);
}

export function isWpRestErrorResponse(
	value: unknown
): value is WpRestErrorResponse {
	return (
		isWpRestErrorEntry(value) &&
		(!('additional_errors' in value) ||
			value.additional_errors === undefined ||
			(Array.isArray(value.additional_errors) &&
				value.additional_errors.every(isWpRestErrorEntry)))
	);
}
