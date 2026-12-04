import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { ShipCargo } from './ship-cargo';
import { clearEntries, getEntries, HelmError } from '@helm/core';

const mocks = vi.hoisted(() => ({ fetch: vi.fn() }));
vi.mock('@helm/ships', () => ({
	useShip: () => ({ shipId: 42 }),
	fetchShipCargo: mocks.fetch,
}));
vi.mock('@wordpress/data', async (original) => ({
	...(await original<typeof import('@wordpress/data')>()),
	useSelect: () => null,
}));
beforeEach(() => {
	mocks.fetch.mockReset();
	clearEntries();
});
it('loads resources and recovered equipment only when the ship cargo section opens', async () => {
	mocks.fetch.mockResolvedValue([
		{ inventory_id: 1, quantity: 10, label: 'Nickel ore', life: null },
		{ inventory_id: 2, quantity: 1, label: 'ACU Mk I', life: null },
	]);
	render(<ShipCargo />);
	expect(mocks.fetch).not.toHaveBeenCalled();
	fireEvent.click(screen.getByRole('button', { name: 'Cargo' }));
	expect(await screen.findByText('10 × Nickel ore')).toBeVisible();
	expect(screen.getByText('1 × ACU Mk I')).toBeVisible();
	expect(mocks.fetch).toHaveBeenCalledWith(42, expect.any(AbortSignal));
});
it('aborts a cargo read when its section closes', () => {
	mocks.fetch.mockReturnValue(new Promise(() => {}));
	render(<ShipCargo />);
	const toggle = screen.getByRole('button', { name: 'Cargo' });
	fireEvent.click(toggle);
	const signal = mocks.fetch.mock.calls[0][1];
	fireEvent.click(toggle);
	expect(signal.aborted).toBe(true);
});

it('keeps the cargo failure cause in diagnostics while showing a safe message', async () => {
	mocks.fetch.mockRejectedValue({
		code: 'helm.cargo.denied',
		message: 'Backend permission detail',
		data: { status: 403 },
	});
	render(<ShipCargo />);
	fireEvent.click(screen.getByRole('button', { name: 'Cargo' }));
	expect(await screen.findByRole('alert')).toHaveTextContent(
		'Unable to load cargo.'
	);
	expect(screen.queryByText('Backend permission detail')).toBeNull();
	const failure = (
		getEntries().find((entry) => entry.message === 'ships.cargo_failed')
			?.data as { error: HelmError }
	).error;
	expect(failure).toBeInstanceOf(HelmError);
	expect(failure.cause).toMatchObject({
		message: 'helm.cargo.denied',
		data: { status: 403 },
	});
});
