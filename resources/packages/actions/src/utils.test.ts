import { describe, expect, it } from 'vitest';
import type { ShipAction } from './store/types';
import {
	actionTimestamp,
	canMineDeposit,
	getActionError,
	systemFindCounts,
} from './utils';

const baseAction: ShipAction<'jump'> = {
	id: 1,
	ship_post_id: 42,
	type: 'jump',
	status: 'failed',
	params: {
		from_node_id: 1,
		target_node_id: 2,
		route: [101],
	},
	result: null,
	deferred_until: null,
	created_at: '2026-02-16T12:00:00Z',
	updated_at: '2026-02-16T12:00:00Z',
};

describe('getActionError', () => {
	it('returns null when the action has no result error', () => {
		expect(getActionError(baseAction)).toBeNull();
		expect(
			getActionError({
				...baseAction,
				result: {},
			})
		).toBeNull();
	});

	it('extracts a HelmError from a serialized WP REST error', () => {
		const error = getActionError({
			...baseAction,
			result: {
				error: {
					code: 'helm.ship.insufficient_core',
					message: 'Core life too low for this jump',
					data: { status: 422 },
				},
			},
		});

		expect(error?.message).toBe('helm.ship.insufficient_core');
		expect(error?.detail).toBe('Core life too low for this jump');
		expect(error?.status).toBe(422);
	});

	it('can extract errors from partial actions', () => {
		const error = getActionError({
			...baseAction,
			status: 'partial',
			result: {
				remaining_core_life: 12,
				core_before: 20,
				error: {
					code: 'helm.navigation.no_route',
					message: 'Route can no longer continue',
				},
			},
		});

		expect(error?.message).toBe('helm.navigation.no_route');
		expect(error?.detail).toBe('Route can no longer continue');
	});
});

describe('actionTimestamp', () => {
	it('treats WordPress times as UTC and respects ISO offsets', () => {
		expect(actionTimestamp('2026-12-01 12:00:00')).toBe(
			actionTimestamp('2026-12-01T04:00:00-08:00')
		);
	});
	it.each([null, undefined, '', 'invalid'])(
		'rejects missing or invalid times (%s)',
		(value) => {
			expect(actionTimestamp(value)).toBeNaN();
		}
	);
});

describe('system discoveries', () => {
	const ore = {
		key: 'ore',
		kind: 'deposit' as const,
		label: 'Iron',
		details: { remaining_units: 80 },
	};

	it('uses the latest saved reading, including zero, or the original observation', () => {
		expect(canMineDeposit(ore)).toBe(true);
		expect(canMineDeposit({ ...ore, details: {} })).toBe(false);
		expect(
			canMineDeposit({
				...ore,
				details: { ...ore.details, last_observed_units: 0 },
			})
		).toBe(false);
		expect(
			canMineDeposit({
				...ore,
				details: { ...ore.details, last_observed_units: 1 },
			})
		).toBe(true);
	});

	it('counts only deposits and wrecks in this attempt', () => {
		expect(systemFindCounts([])).toEqual({ deposits: 0, wrecks: 0 });
		expect(
			systemFindCounts([
				ore,
				{ ...ore, key: 'second' },
				{ ...ore, kind: 'planet' },
				{ ...ore, kind: 'wreck' },
			])
		).toEqual({ deposits: 2, wrecks: 1 });
	});
});
