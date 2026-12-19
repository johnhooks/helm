import { __ } from '@wordpress/i18n';
import type { SystemDiscovery } from '@helm/actions';

export function recordedTime(at?: string): string {
	if (!at) {
		return '—';
	}
	const timestamp = at.includes('T') ? at : at.replace(' ', 'T') + 'Z';
	return new Date(timestamp).toLocaleString();
}

export function observationSummary(find: SystemDiscovery): string {
	const details = find.details;
	const type = String(details.type ?? '').replaceAll('-', ' ');
	const classification = type ? `${type} · ` : '';
	switch (find.kind) {
		case 'planet':
			return `${classification}${details.orbit_au} AU`;
		case 'belt':
			return `${classification}${details.inner_au}–${details.outer_au} AU`;
		case 'deposit': {
			const observed =
				String(details.remaining_units) + ' ' + __('observed', 'helm');
			const remaining =
				typeof details.current_units === 'number'
					? String(details.current_units) +
					  ' ' +
					  __('units remaining', 'helm')
					: __('Reserves unavailable', 'helm');
			return remaining + ' · ' + observed;
		}
		case 'wreck': {
			let status = __('Unavailable', 'helm');
			if (details.status === 'salvageable') {
				status = __('Salvage available', 'helm');
			} else if (details.status === 'stripped') {
				status = __('Stripped', 'helm');
			}
			return `${details.module ?? __('Equipment', 'helm')} · ${status}`;
		}
	}
}
