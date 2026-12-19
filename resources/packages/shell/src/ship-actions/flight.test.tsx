import { createRegistry, RegistryProvider } from '@wordpress/data';
import { STORE_NAME as ships } from '@helm/ships';
import { getRemainingSeconds } from './utils';
import { expect, it, afterEach, vi } from 'vitest';
import { render, screen, act, renderHook } from '@testing-library/react';
import { flightTime, flightPower, useFlightPower } from './flight';
import { scanAction } from './exploration/action-fixtures';
import { RealActionStory } from './story-fixtures/action-store';

afterEach(() => vi.useRealTimers());
it('ends a charted survey at the checkpoint even if the worker is two hours late', () => {
	const action = scanAction('survey', {
		status: 'fulfilled',
		created_at: '2026-12-02T12:00:00Z',
		deferred_until: '2026-12-02T12:05:00Z',
		updated_at: '2026-12-02T14:05:00Z',
		result: { stop_reason: 'survey_complete', survey_complete: true },
	});
	expect(flightTime(action).duration).toBe('5m');
});
it('uses recorded depletion time when a server tick runs late', () => {
	const action = scanAction('survey', {
		status: 'partial',
		created_at: '2026-12-02 12:20:00',
		deferred_until: '2026-12-02T12:45:00Z',
		updated_at: '2026-12-02T13:00:00Z',
		result: { stop_reason: 'power_depleted' },
	});
	expect(flightTime(action).duration).toBe('25m');
	expect(
		flightTime({ ...action, deferred_until: '2026-12-02T13:20:00Z' })
			.duration
	).toBe('40m');
	expect(
		flightTime({ ...action, updated_at: 'invalid' }).duration
	).toBeUndefined();
	expect(flightPower(0)).toBe('0.0 MJ');
	expect(flightPower(undefined)).toBeUndefined();
});
it('groups completed actions by local day and rolls over at midnight', () => {
	vi.useFakeTimers();
	const now = new Date(2026, 11, 1, 23, 59, 59);
	vi.setSystemTime(now);
	const snapshot = scanAction('system', {
		status: 'fulfilled',
		updated_at: now.toISOString(),
		deferred_until: null,
	});
	render(
		<RealActionStory
			scenario={{
				kind: 'survey',
				action: snapshot,
				history: [{ ...snapshot, id: 199 }],
			}}
		/>
	);
	expect(screen.getByRole('heading', { name: 'Today' })).toBeVisible();
	expect(screen.getAllByRole('article')).toHaveLength(2);
	act(() => vi.advanceTimersByTime(1200));
	expect(screen.getByRole('heading', { name: 'Yesterday' })).toBeVisible();
});

it('projects recharge through the next check and waits for the actual boundary', () => {
	vi.useFakeTimers();
	vi.setSystemTime(new Date('2026-12-02T11:59:59.501Z'));
	const due = '2026-12-02 12:00:00';
	const ship = {
		id: 42,
		power_mode: 'efficiency',
		power_max: 100,
		power_full_at: '2026-12-02T13:00:00Z',
	};
	const registry = createRegistry({
		[ships]: {
			reducer: (state = ship) => state,
			selectors: {
				getShip: () => ship,
				getSystems: () => [{}],
				getSystemStats: () => ({ engineering: { rechargeRate: 10 } }),
			},
		},
	});
	const { result, rerender } = renderHook(
		(id: number) => useFlightPower(id, due),
		{
			initialProps: 42,
			wrapper: ({ children }) => (
				<RegistryProvider value={registry}>{children}</RegistryProvider>
			),
		}
	);
	expect(result.current).toBe(95);
	expect(getRemainingSeconds(due)).toBe(1);
	rerender(12);
	expect(result.current).toBeUndefined();
	vi.advanceTimersByTime(499);
	rerender(42);
	expect(getRemainingSeconds(due)).toBe(0);
	expect(result.current).toBeUndefined();
});

it('keeps other entries visible when an older result has no timestamp', () => {
	const snapshot = scanAction('survey', {
		status: 'fulfilled',
		updated_at: new Date().toISOString(),
		deferred_until: null,
	});
	const older = {
		...snapshot,
		id: 199,
		// Simulate a malformed historical response.
		updated_at: null,
	};
	render(
		<RealActionStory
			scenario={{
				kind: 'survey',
				action: snapshot,
				// @ts-expect-error The API contract requires a timestamp.
				history: [older],
			}}
		/>
	);
	expect(screen.getByRole('heading', { name: 'Today' })).toBeVisible();
	expect(screen.getByRole('heading', { name: 'Earlier' })).toBeVisible();
	expect(screen.getAllByRole('article')).toHaveLength(2);
});
