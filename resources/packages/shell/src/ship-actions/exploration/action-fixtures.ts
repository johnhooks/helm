import type {
	ShipAction,
	SystemDiscovery,
	SystemScanFocus,
	SystemScanPreview,
	SystemExploration,
} from '@helm/actions';

// Illustrative public API snapshots. No server calls, private runtime state, or hidden totals.
export const planet: SystemDiscovery = {
	key: 'v1:planet:1',
	kind: 'planet',
	label: 'Planet 1',
	details: { type: 'terrestrial', orbit_au: 0.73 },
};
export const belt: SystemDiscovery = {
	key: 'v1:belt:1',
	kind: 'belt',
	label: 'Asteroid belt 1',
	details: { inner_au: 2.4, outer_au: 3.1 },
};
export const deposit: SystemDiscovery = {
	key: 'v1:deposit:1',
	kind: 'deposit',
	label: 'Nickel ore pocket',
	details: { resource: 'nickel_ore', initial_units: 50, remaining_units: 45 },
};
export const wreck: SystemDiscovery = {
	key: 'v1:wreck:1',
	kind: 'wreck',
	label: 'Abandoned survey ship',
	details: { module: 'ACU Mk I', status: 'salvageable', ship_id: 310 },
};
const base = {
	id: 201,
	ship_post_id: 42,
	created_at: '2026-12-02T12:00:00Z',
	updated_at: '2026-12-02T13:00:00Z',
	deferred_until: '2026-12-02T13:05:00Z',
	status: 'running' as const,
};
export const failure = {
	code: 'helm.action.failed',
	message: 'Ship operation failed.',
	data: { status: 500 },
};

export function scanAction(
	focus: SystemScanFocus = 'survey',
	extra: Partial<ShipAction<'survey'>> = {}
): ShipAction<'survey'> {
	return {
		...base,
		...(focus === 'system'
			? {
					created_at: new Date(Date.now() - 7200000).toISOString(),
					updated_at: new Date().toISOString(),
					deferred_until: new Date(Date.now() + 300000).toISOString(),
			  }
			: {}),
		type: 'survey',
		params: { node_id: 1, focus },
		result: {
			continuous: focus !== 'survey',
			...(focus === 'survey'
				? { survey_discovered: 2, survey_total: 6 }
				: {
						resource_rate: 0.7,
						salvage_rate: 3.5,
						endurance_seconds: 33000,
						resource_work: 7.7,
						salvage_work: 38.5,
				  }),
			cycle_seconds: 300,
			work_per_hour: focus === 'system' ? 1 : 1.3,
			power_per_hour: focus === 'system' ? 16.95 : 12.4,
			survey_work: focus === 'system' ? 11 : 2.6,
			spent_power: 23.6,
			completed_cycles: 24,
			discoveries: {
				survey: [planet, belt],
				system: [
					{ ...deposit, elapsed_seconds: 2100 },
					{ ...wreck, elapsed_seconds: 6000 },
				],
			}[focus],
		},
		...extra,
	};
}
export function miningAction(
	extra: Partial<ShipAction<'mine'>> = {}
): ShipAction<'mine'> {
	return {
		...base,
		type: 'mine',
		params: { node_id: 1, discovery_key: deposit.key, quantity: 10 },
		result: {
			continuous: true,
			cycle_seconds: 60,
			power_cost: 2,
			max_quantity: 10,
			completed_cycles: 2,
			spent_power: 6,
			resource: 'nickel_ore',
			quantity: 20,
			remaining_units: 25,
		},
		...extra,
	};
}
export function salvageAction(
	extra: Partial<ShipAction<'salvage'>> = {}
): ShipAction<'salvage'> {
	return {
		...base,
		type: 'salvage',
		params: { node_id: 1, discovery_key: wreck.key },
		result: {
			continuous: true,
			cycle_seconds: 60,
			power_cost: 3,
			completed_cycles: 2,
			spent_power: 9,
			wreck_ship_id: 310,
			items: [
				{ inventory_id: 911, product_id: 38, label: 'ACU Mk I' },
				{ inventory_id: 912, product_id: 5, label: 'Warp drive Mk I' },
			],
		},
		...extra,
	};
}
export function preview(focus: SystemScanFocus = 'survey'): SystemScanPreview {
	return {
		node_id: 1,
		focus,
		continuous: focus !== 'survey',
		survey_complete: false,
		retained_work: 0.8,
		cycle_seconds: 300,
		work_per_hour: focus === 'system' ? 1 : 1.3,
		...(focus === 'system'
			? {
					resource_rate: 0.7,
					salvage_rate: 3.5,
					endurance_seconds: 28800,
			  }
			: {}),
		power_per_hour: focus === 'system' ? 16.5 : 10.2,
		initial_power: 64,
		maximum_power: 100,
		recharge_per_hour: 10,
	};
}
/**
 * Accumulated records are separate from the discoveries made by one action.
 */
export function systemRecords(): SystemExploration {
	return {
		node_id: 1,
		current_node_id: 1,
		survey_complete: false,
		discoveries: [
			planet,
			belt,
			...Array.from({ length: 4 }, (_, i) => ({
				...planet,
				key: `planet:${i + 2}`,
				label: `Planet ${i + 2}`,
			})),
		],
		scans: {
			survey: preview(),
			system: preview('system'),
		},
		operations: {
			mine: { cycle_seconds: 60, power_cost: 2, max_quantity: 10 },
			salvage: { cycle_seconds: 60, power_cost: 3 },
		},
		systems: [{ node_id: 1, label: 'Sol' }],
	};
}
