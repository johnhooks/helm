import { act, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { remainingAt } from '@helm/formulas';
import { ShipSystemsPanel } from './ship-systems-card';
import meta from './ship-systems-card.stories';
afterEach(() => vi.useRealTimers());
it('uses the confirmed power mode and recharges with elapsed time', () => {
	vi.useFakeTimers();
	vi.setSystemTime(new Date('2026-10-11T00:00:00Z'));
	render(
		<ShipSystemsPanel
			{...meta.args}
			ship={{ ...meta.args.ship, power_full_at: '2026-10-11T05:00:00Z' }}
		/>
	);
	const power = screen.getByRole('progressbar', { name: 'Power' });
	expect(power).toHaveAttribute('aria-valuenow', '50');
	expect(screen.getByText('50.0')).toBeVisible();
	expect(screen.getByText('Epoch-S Standard')).toBeVisible();
	expect(screen.getByRole('meter', { name: 'Core life' })).toHaveAttribute(
		'aria-valuenow',
		'60'
	);
	act(() => vi.advanceTimersByTime(3600000));
	expect(power).toHaveAttribute('aria-valuenow', '60');
});
it('bounds empty, full and overdue readings', () => {
	expect(remainingAt(30, null, 5, 0)).toBe(30);
	expect(remainingAt(30, new Date(1).toISOString(), 5, 300)).toBe(30);
	expect(remainingAt(30, new Date(10 * 3600000).toISOString(), 5, 0)).toBe(0);
});

it('compares output against the same fit in Overdrive and preserves fixed readings', () => {
	const panel = (mode: string) => (
		<ShipSystemsPanel
			{...meta.args}
			ship={{ ...meta.args.ship, power_mode: mode }}
		/>
	);
	const page = render(panel('efficiency'));
	const reading = (name: string) =>
		screen.getByRole('meter', { name }).getAttribute('aria-valuenow');
	expect(reading('Drive output')).toBe('70');
	expect(reading('Jump range relative to Overdrive')).toBe('38');
	expect(reading('Scan range relative to Overdrive')).toBe('54');
	expect(reading('Recharge relative to Overdrive')).toBe('38');
	expect(reading('Accuracy')).toBe('70');
	expect(reading('Efficiency')).toBe('50');
	expect(reading('Charge')).toBe('100');
	page.rerender(panel('overdrive'));
	expect(reading('Drive output')).toBe('100');
	expect(reading('Jump range relative to Overdrive')).toBe('100');
	expect(reading('Scan range relative to Overdrive')).toBe('100');
	expect(reading('Accuracy')).toBe('70');
});

it('does not report a full core or zero accuracy when readings are unavailable', () => {
	const { fitted } = meta.args;
	render(
		<ShipSystemsPanel
			{...meta.args}
			fitted={{
				...fitted,
				core: { ...fitted.core, life: null, condition: 1 },
				sensor: { ...fitted.sensor, chance: undefined },
			}}
		/>
	);
	expect(
		screen.getByRole('img', { name: 'Core life unavailable' })
	).toBeVisible();
	expect(
		screen.getByRole('img', { name: 'Accuracy unavailable' })
	).toBeVisible();
});
