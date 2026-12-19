import { __ } from '@wordpress/i18n';
import type { SystemScanFocus } from '@helm/actions';

const operations = {
	survey: {
		kind: 'survey',
		tone: 'lilac',
		title: __('System survey', 'helm'),
	},
	system: {
		kind: 'resources',
		tone: 'gold',
		title: __('System scan', 'helm'),
	},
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
	return operations[focus];
}
