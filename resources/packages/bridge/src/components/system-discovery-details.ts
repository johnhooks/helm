import { observedUnits } from '@helm/actions';
import { __, sprintf } from '@wordpress/i18n';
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
			const units = observedUnits(find);
			if (units === undefined) {
				return __('Reserves unknown', 'helm');
			}
			const initial = details.initial_units;
			const reading =
				typeof initial === 'number'
					? sprintf(
							// translators: %1$s is the recorded amount and %2$s is the initial size of the deposit.
							__('%1$s / %2$s units', 'helm'),
							units.toLocaleString(),
							initial.toLocaleString()
					  )
					: sprintf(
							// translators: %s is the last recorded amount.
							__('%s units recorded', 'helm'),
							units.toLocaleString()
					  );
			const original = details.remaining_units;
			return typeof original === 'number' && original !== units
				? sprintf(
						// translators: %1$s is the latest reserve reading and %2$s is the quantity first observed.
						__('%1$s · %2$s at discovery', 'helm'),
						reading,
						original.toLocaleString()
				  )
				: reading;
		}
		case 'wreck': {
			let status = __('Unavailable', 'helm');
			if (details.status === 'salvageable') {
				status = __('Salvageable when observed', 'helm');
			} else if (details.status === 'stripped') {
				status = __('Stripped', 'helm');
			}
			return `${details.module ?? __('Equipment', 'helm')} · ${status}`;
		}
	}
}
