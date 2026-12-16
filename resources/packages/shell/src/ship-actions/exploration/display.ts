import { __ } from '@wordpress/i18n';
import type { SystemScanFocus } from '@helm/actions';

// A salvage-focused survey searches for wrecks. Salvage recovers modules.
const operations = {
	survey: {
		kind: 'survey',
		tone: 'lilac',
		title: __('System survey', 'helm'),
	},
	resources: {
		kind: 'resources',
		tone: 'gold',
		title: __('Resource search', 'helm'),
	},
	wrecks: { kind: 'wrecks', tone: 'teal', title: __('Wreck search', 'helm') },
	mine: { kind: 'mine', tone: 'gold', title: __('Mining', 'helm') },
	salvage: { kind: 'salvage', tone: 'teal', title: __('Salvage', 'helm') },
} as const;

export function explorationDisplay(
	type: 'survey' | 'mine' | 'salvage',
	focus: SystemScanFocus = 'survey'
) {
	if (type !== 'survey') {
		return operations[type];
	}
	return operations[focus === 'salvage' ? 'wrecks' : focus];
}
